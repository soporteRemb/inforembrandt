<?php

namespace App\Services\Estudiantes;

use App\Models\Course;
use App\Models\Jornada;
use App\Models\PeriodoLectivo;
use App\Models\Student;
use App\Models\Guardian;
use App\Models\DocumentoEstudiante;
use App\Models\Matricula;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;


class PromocionEstudiantesService
{
    /*
    |--------------------------------------------------------------------------
    | Periodos lectivos disponibles
    |--------------------------------------------------------------------------
    */

    public function obtenerPeriodos(int $sedeId): Collection
    {
        return PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->orderByDesc('nombre')
            ->limit(4)
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Validar periodos de promoción
    |--------------------------------------------------------------------------
    */

    public function validarPeriodos(
        int $sedeId,
        int $periodoOrigenId,
        int $periodoDestinoId
    ): array {
        $origen = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->find($periodoOrigenId);

        $destino = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->find($periodoDestinoId);

        if (!$origen || !$destino) {
            throw ValidationException::withMessages([
                'promocion' =>
                    'Los periodos deben pertenecer a la sede seleccionada.',
            ]);
        }

        if (
            $origen->id === $destino->id
            || (int) $destino->nombre <= (int) $origen->nombre
        ) {
            throw ValidationException::withMessages([
                'promocion' =>
                    'El periodo destino debe ser posterior al periodo origen.',
            ]);
        }

        return [$origen, $destino];
    }

    /*
    |--------------------------------------------------------------------------
    | Jornadas disponibles
    |--------------------------------------------------------------------------
    */

    public function obtenerJornadas(
        int $sedeId,
        int $periodoId
    ): array {
        $jornadas = Jornada::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->pluck('nombre', 'nombre')
            ->toArray();

        $sinJornada = Course::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoId)
            ->where('estado', 'activo')
            ->where(function ($query) {
                $query->whereNull('jornada')
                    ->orWhere('jornada', '');
            })
            ->exists();

        if ($sinJornada) {
            $jornadas['__sin_jornada__'] = 'Sin jornada asignada';
        }

        return $jornadas;
    }

    /*
    |--------------------------------------------------------------------------
    | Cursos disponibles
    |--------------------------------------------------------------------------
    */

    public function obtenerCursos(
        int $sedeId,
        int $periodoId,
        ?string $jornada = null
    ): Collection {
        $query = Course::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoId)
            ->where('estado', 'activo');

        if ($jornada === '__sin_jornada__') {
            $query->where(function ($query) {
                $query->whereNull('jornada')
                    ->orWhere('jornada', '');
            });
        } elseif ($jornada !== null && $jornada !== '') {
            $query->where('jornada', $jornada);
        }

        return $query->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Grados disponibles
    |--------------------------------------------------------------------------
    */

    public function obtenerGrados(
        int $sedeId,
        int $periodoId,
        ?string $jornada = null
    ): array {
        return $this->obtenerCursos(
            $sedeId,
            $periodoId,
            $jornada
        )
            ->groupBy('grado')
            ->mapWithKeys(function ($cursos, $grado) {
                $descripcion = trim(
                    (string) $cursos->first()->descripcion
                );

                return [
                    $grado => $grado . ' — ' . $descripcion,
                ];
            })
            ->sortKeys(SORT_NATURAL)
            ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | Sugerir equivalencia dinámica
    |--------------------------------------------------------------------------
    */

    public function sugerirGradoDestino(
        string $gradoOrigen,
        array $gradosDestino
    ): ?string {
        if (!preg_match('/^(.*?)(\d+)$/u', $gradoOrigen, $partes)) {
            return null;
        }

        $prefijo = $partes[1];
        $numero = $partes[2];

        $siguiente = $prefijo . str_pad(
            (string) ((int) $numero + 1),
            strlen($numero),
            '0',
            STR_PAD_LEFT
        );

        if (array_key_exists($siguiente, $gradosDestino)) {
            return $siguiente;
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Preparar equivalencias de promoción
    |--------------------------------------------------------------------------
    */

    public function prepararEquivalencias(
        int $sedeId,
        int $periodoOrigenId,
        int $periodoDestinoId,
        ?string $jornadaOrigen = null,
        ?string $jornadaDestino = null
    ): array {
        $this->validarPeriodos(
            $sedeId,
            $periodoOrigenId,
            $periodoDestinoId
        );

        $gradosOrigen = $this->obtenerGrados(
            $sedeId,
            $periodoOrigenId,
            $jornadaOrigen
        );

        $gradosDestino = $this->obtenerGrados(
            $sedeId,
            $periodoDestinoId,
            $jornadaDestino
        );

        $equivalencias = [];

        foreach ($gradosOrigen as $grado => $descripcion) {
            $equivalencias[] = [
                'grado_origen' => (string) $grado,
                'descripcion_origen' => $descripcion,
                'grado_destino' => $this->sugerirGradoDestino(
                    (string) $grado,
                    $gradosDestino
                ),
            ];
        }

        return $equivalencias;
    }

    /*
    |--------------------------------------------------------------------------
    | Identificar sección del curso
    |--------------------------------------------------------------------------
    */

    private function obtenerSeccionCurso(Course $curso): ?string
    {
        $grado = trim((string) $curso->grado);
        $codigo = trim((string) $curso->curso);

        if ($grado === '' || !str_starts_with($codigo, $grado)) {
            return null;
        }

        $seccion = substr($codigo, strlen($grado));

        return $seccion !== '' ? $seccion : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Preparar y validar promoción
    |--------------------------------------------------------------------------
    */

    public function prepararPromocion(
        int $sedeId,
        int $periodoOrigenId,
        int $periodoDestinoId,
        array $equivalencias,
        ?string $jornadaOrigen = null,
        ?string $jornadaDestino = null
    ): array {
        [$origen, $destino] = $this->validarPeriodos(
            $sedeId,
            $periodoOrigenId,
            $periodoDestinoId
        );

        $cursosOrigen = $this->obtenerCursos(
            $sedeId,
            $periodoOrigenId,
            $jornadaOrigen
        );

        $cursosDestino = $this->obtenerCursos(
            $sedeId,
            $periodoDestinoId,
            $jornadaDestino
        );

        $gradosOrigen = $cursosOrigen->pluck('grado')
            ->map(fn ($grado) => (string) $grado)
            ->unique();

        $gradosDestino = $cursosDestino->pluck('grado')
            ->map(fn ($grado) => (string) $grado)
            ->unique();

        $mapa = [];

        foreach ($equivalencias as $equivalencia) {
            $gradoOrigen = (string) (
                $equivalencia['grado_origen'] ?? ''
            );

            $gradoDestino = (string) (
                $equivalencia['grado_destino'] ?? ''
            );

            if (!$gradosOrigen->containsStrict($gradoOrigen)) {
                throw ValidationException::withMessages([
                    'promocion' => 'Existe un grado origen inválido.',
                ]);
            }

            if (array_key_exists($gradoOrigen, $mapa)) {
                throw ValidationException::withMessages([
                    'promocion' => 'Existe un grado origen repetido.',
                ]);
            }

            if ($gradoDestino === '__no_promocionar__') {
                $mapa[$gradoOrigen] = null;
                continue;
            }

            if (
                $gradoDestino === ''
                || !$gradosDestino->containsStrict($gradoDestino)
            ) {
                throw ValidationException::withMessages([
                    'promocion' =>
                        "Seleccione un destino válido para el grado {$gradoOrigen}.",
                ]);
            }

            $mapa[$gradoOrigen] = $gradoDestino;
        }

        $resultado = [
            'periodo_origen' => $origen->nombre,
            'periodo_destino' => $destino->nombre,
            'total_estudiantes' => 0,
            'nuevos' => 0,
            'existentes' => 0,
            'ya_promocionados' => 0,
            'excluidos' => 0,
            'inconsistencias' => [],
            'detalle' => [],
        ];

        $estudiantesDestino = Student::query()
            ->where('periodo_lectivo_id', $periodoDestinoId)
            ->get()
            ->keyBy('documento');

        foreach ($cursosOrigen as $cursoOrigen) {
            $gradoOrigen = (string) $cursoOrigen->grado;

            if (!array_key_exists($gradoOrigen, $mapa)) {
                continue;
            }

            $estudiantes = Student::query()
                ->where('sede_id', $sedeId)
                ->where('periodo_lectivo_id', $periodoOrigenId)
                ->where('course_id', $cursoOrigen->id)
                ->where('estado', 'activo')
                ->get();

            $resultado['total_estudiantes'] += $estudiantes->count();

            if ($mapa[$gradoOrigen] === null) {
                $resultado['excluidos'] += $estudiantes->count();
                continue;
            }

            if ($estudiantes->isEmpty()) {
                continue;
            }

            $gradoDestino = $mapa[$gradoOrigen];

            $seccion = $this->obtenerSeccionCurso(
                $cursoOrigen
            );

            if ($seccion === null) {
                $resultado['inconsistencias'][] =
                    "No se pudo identificar la sección del curso {$cursoOrigen->curso}.";

                continue;
            }

            $codigoCursoDestino = $gradoDestino . $seccion;

            $coincidencias = $cursosDestino->filter(
                fn ($curso) =>
                    (string) $curso->grado === $gradoDestino
                    && (string) $curso->curso === $codigoCursoDestino
            );

            if ($coincidencias->count() !== 1) {
                $resultado['inconsistencias'][] =
                    "El curso destino {$codigoCursoDestino} no existe o está duplicado.";

                continue;
            }

            $cursoDestino = $coincidencias->first();

            foreach ($estudiantes as $student) {
                $existente = $estudiantesDestino->get(
                    $student->documento
                );

                if (blank($student->codigo)) {
                    $resultado['inconsistencias'][] =
                        "El estudiante ID {$student->id} no tiene código institucional.";

                    continue;
                }

                if (
                    $existente
                    && (int) $existente->sede_id !== $sedeId
                ) {
                    $resultado['inconsistencias'][] =
                        "El estudiante {$student->codigo} ya existe en otra sede del periodo destino.";

                    continue;
                }

                if (
                    $existente
                    && filled($existente->codigo)
                    && (string) $existente->codigo !== (string) $student->codigo
                ) {
                    $resultado['inconsistencias'][] =
                        "El estudiante {$student->codigo} tiene un código institucional diferente en el periodo destino.";

                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Proteger estudiantes previamente promocionados
                |--------------------------------------------------------------------------
                */

                if ($existente && filled($existente->promocionado_desde_student_id)) {
                    if (
                        (int) $existente->promocionado_desde_student_id
                        !== (int) $student->id
                    ) {
                        $resultado['inconsistencias'][] =
                            "El estudiante {$student->codigo} registra una promoción desde otro estudiante de origen.";

                        continue;
                    }

                    $resultado['ya_promocionados']++;

                    continue;
                }
                $resultado['detalle'][] = [
                    'student_origen_id' => $student->id,
                    'student_destino_id' => $existente?->id,
                    'curso_origen_id' => $cursoOrigen->id,
                    'curso_destino_id' => $cursoDestino->id,
                    'grado_origen' => $gradoOrigen,
                    'grado_destino' => $gradoDestino,
                    'curso_origen' => $cursoOrigen->curso,
                    'curso_destino' => $cursoDestino->curso,
                ];

                if ($existente) {
                    $resultado['existentes']++;
                } else {
                    $resultado['nuevos']++;
                }
            }
        }

        return $resultado;
    }

    /*
    |--------------------------------------------------------------------------
    | Copiar archivo de forma independiente
    |--------------------------------------------------------------------------
    */

    private function copiarArchivo(
        string $disco,
        string $rutaOrigen,
        string $directorioDestino,
        array &$archivosCreados
    ): string {
        $storage = Storage::disk($disco);

        if (!$storage->exists($rutaOrigen)) {
            throw ValidationException::withMessages([
                'promocion' =>
                    "No existe el archivo original: {$rutaOrigen}",
            ]);
        }

        $extension = strtolower(
            pathinfo($rutaOrigen, PATHINFO_EXTENSION)
        );

        $rutaDestino = $directorioDestino
            . '/'
            . Str::uuid()
            . ($extension !== '' ? '.' . $extension : '');

        $archivosCreados[] = [
            'disco' => $disco,
            'ruta' => $rutaDestino,
        ];

        if (!$storage->copy($rutaOrigen, $rutaDestino)) {
            throw ValidationException::withMessages([
                'promocion' =>
                    "No fue posible copiar el archivo: {$rutaOrigen}",
            ]);
        }

        return $rutaDestino;
    }

    /*
    |--------------------------------------------------------------------------
    | Copiar documentos físicos del estudiante
    |--------------------------------------------------------------------------
    */

    private function copiarDocumentos(
        Student $origen,
        Student $destino,
        array &$archivosCreados
    ): int {
        $documentos = $origen->archivosDocumentos()
            ->whereNotIn('tipo_documento', [
                'matricula_electronica',
                'hoja_matricula',
                'pre_matricula',
                'complemento_matricula_manual',
            ])
            ->where('origen', '!=', 'firma_electronica')
            ->get();

        $copiados = 0;

        foreach ($documentos as $documento) {
            $rutaDestino = $this->copiarArchivo(
                'local',
                (string) $documento->ruta_archivo,
                "estudiantes/{$destino->id}/documentos",
                $archivosCreados
            );

            DocumentoEstudiante::create([
                'student_id' => $destino->id,
                'tipo_documento' => $documento->tipo_documento,
                'nombre_original' => $documento->nombre_original,
                'ruta_archivo' => $rutaDestino,
                'mime_type' => $documento->mime_type,
                'tamano' => $documento->tamano,
                'origen' => 'administrativo',
                'subido_por' => auth()->id(),
                'pre_matricula_documento_id' => null,
            ]);

            $copiados++;
        }

        return $copiados;
    }

    /*
    |--------------------------------------------------------------------------
    | Copiar acudientes de forma independiente
    |--------------------------------------------------------------------------
    */

    private function copiarAcudientes(
        Student $origen,
        Student $destino
    ): int {
        $servicio = app(
            IndependenciaAcudientesService::class
        );

        $tipos = [
            'padre',
            'madre',
            'acudiente',
            'deudor_economico',
        ];

        $copiados = 0;

        foreach ($tipos as $tipo) {
            $relaciones = $origen->guardians()
                ->wherePivot('tipo', $tipo)
                ->wherePivot('estado', 'activo')
                ->where('guardians.estado', 'activo')
                ->get();

            if ($relaciones->count() > 1) {
                throw ValidationException::withMessages([
                    'promocion' =>
                        "El estudiante {$origen->codigo} tiene más de un acudiente activo del tipo {$tipo}.",
                ]);
            }

            $guardian = $relaciones->first();

            if (!$guardian) {
                $historicos = Guardian::query()
                    ->where('student_id', $origen->id)
                    ->where('tipo', $tipo)
                    ->where(function ($query) {
                        $query->where('estado', 'activo')
                            ->orWhereNull('estado');
                    })
                    ->whereDoesntHave('students')
                    ->get();

                if ($historicos->count() > 1) {
                    throw ValidationException::withMessages([
                        'promocion' =>
                            "Existen acudientes históricos duplicados para {$origen->codigo}, tipo {$tipo}.",
                    ]);
                }

                $guardian = $historicos->first();
            }

            if (!$guardian) {
                continue;
            }

            $copia = $servicio->crearCopiaIndependiente(
                $guardian,
                $destino,
                $tipo
            );

            $destino->guardians()->attach(
                $copia->id,
                [
                    'tipo' => $tipo,
                    'estado' => 'activo',
                ]
            );

            $copiados++;
        }

        return $copiados;
    }

    /*
    |--------------------------------------------------------------------------
    | Ejecutar promoción de estudiantes
    |--------------------------------------------------------------------------
    */

    public function ejecutar(
        int $sedeId,
        int $periodoOrigenId,
        int $periodoDestinoId,
        array $equivalencias,
        ?string $jornadaOrigen = null,
        ?string $jornadaDestino = null
    ): array {
        $archivosCreados = [];

        try {
            return DB::transaction(function () use (
                $sedeId,
                $periodoOrigenId,
                $periodoDestinoId,
                $equivalencias,
                $jornadaOrigen,
                $jornadaDestino,
                &$archivosCreados
            ) {
                /*
                |--------------------------------------------------------------------------
                | Bloquear periodo destino
                |--------------------------------------------------------------------------
                */

                $periodoDestino = PeriodoLectivo::query()
                    ->where('sede_id', $sedeId)
                    ->whereKey($periodoDestinoId)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                |--------------------------------------------------------------------------
                | Validar nuevamente antes de ejecutar
                |--------------------------------------------------------------------------
                */

                $plan = $this->prepararPromocion(
                    $sedeId,
                    $periodoOrigenId,
                    $periodoDestinoId,
                    $equivalencias,
                    $jornadaOrigen,
                    $jornadaDestino
                );

                if (!empty($plan['inconsistencias'])) {
                    throw ValidationException::withMessages([
                        'promocion' => $plan['inconsistencias'],
                    ]);
                }

                if (
                    empty($plan['detalle'])
                    && $plan['ya_promocionados'] === 0
                ) {
                    throw ValidationException::withMessages([
                        'promocion' =>
                            'No existen estudiantes para promocionar.',
                    ]);
                }

                $resultado = [
                    'periodo_origen' => $plan['periodo_origen'],
                    'periodo_destino' => $plan['periodo_destino'],
                    'creados' => 0,
                    'actualizados' => 0,
                    'sin_cambios' => 0,
                    'ya_promocionados' => $plan['ya_promocionados'],
                    'excluidos' => $plan['excluidos'],
                    'acudientes_copiados' => 0,
                    'documentos_copiados' => 0,
                    'fotografias_copiadas' => 0,
                ];

                foreach ($plan['detalle'] as $detalle) {
                    /*
                    |--------------------------------------------------------------------------
                    | Recuperar estudiante origen
                    |--------------------------------------------------------------------------
                    */

                    $origen = Student::query()
                        ->where('sede_id', $sedeId)
                        ->where('periodo_lectivo_id', $periodoOrigenId)
                        ->where('course_id', $detalle['curso_origen_id'])
                        ->where('estado', 'activo')
                        ->whereKey($detalle['student_origen_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    /*
                    |--------------------------------------------------------------------------
                    | Buscar estudiante en periodo destino
                    |--------------------------------------------------------------------------
                    */

                    $destino = Student::query()
                        ->where('periodo_lectivo_id', $periodoDestinoId)
                        ->where('documento', $origen->documento)
                        ->lockForUpdate()
                        ->first();

                    $cursoOrigen = Course::query()
                        ->where('sede_id', $sedeId)
                        ->where('periodo_lectivo_id', $periodoOrigenId)
                        ->whereKey($detalle['curso_origen_id'])
                        ->firstOrFail();

                    $ultimoGrado = $this->formatearUltimoGrado(
                        $cursoOrigen
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Estudiante previamente registrado
                    |--------------------------------------------------------------------------
                    */

                    if ($destino) {
                        if (
                            (int) $destino->sede_id !== $sedeId
                            || (
                                filled($destino->codigo)
                                && (string) $destino->codigo !==
                                    (string) $origen->codigo
                            )
                        ) {
                            throw ValidationException::withMessages([
                                'promocion' =>
                                    "Existe una inconsistencia con el estudiante {$origen->codigo}.",
                            ]);
                        }

                        if (filled($destino->promocionado_desde_student_id)) {
                            if (
                                (int) $destino->promocionado_desde_student_id
                                !== (int) $origen->id
                            ) {
                                throw ValidationException::withMessages([
                                    'promocion' =>
                                        "El estudiante {$origen->codigo} tiene una promoción de origen diferente.",
                                ]);
                            }

                            $resultado['ya_promocionados']++;

                            continue;
                        }

                        $destino->fill([
                            'codigo' => $origen->codigo,
                            'promocionado_desde_student_id' => $origen->id,
                            'course_id' => $detalle['curso_destino_id'],
                            'ultimo_grado' => $ultimoGrado,
                            'anio_ultimo_grado' => $plan['periodo_origen'],
                        ]);

                        /*
                        |--------------------------------------------------------------------------
                        | Mantener coherencia con matrícula existente
                        |--------------------------------------------------------------------------
                        */

                        $matriculas = Matricula::query()
                            ->where('student_id', $destino->id)
                            ->where('periodo_lectivo_id', $periodoDestinoId)
                            ->lockForUpdate()
                            ->get();

                        if ($matriculas->count() > 1) {
                            throw ValidationException::withMessages([
                                'promocion' =>
                                    "El estudiante {$origen->codigo} tiene más de una matrícula en el periodo destino.",
                            ]);
                        }

                        $matricula = $matriculas->first();

                        if ($matricula) {
                            if (
                                (int) $matricula->sede_id !== $sedeId
                                || $matricula->estado !== 'activa'
                            ) {
                                throw ValidationException::withMessages([
                                    'promocion' =>
                                        "La matrícula existente del estudiante {$origen->codigo} requiere revisión.",
                                ]);
                            }

                            $matricula->course_id = $detalle['curso_destino_id'];

                            if ($matricula->isDirty()) {
                                $matricula->save();
                            }
                        }
                        if ($destino->isDirty()) {
                            $destino->save();

                            $resultado['actualizados']++;
                        } else {
                            $resultado['sin_cambios']++;
                        }

                        continue;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Crear estudiante independiente
                    |--------------------------------------------------------------------------
                    */

                    $destino = new Student();

                    $destino->fill($origen->only([
                        'codigo',
                        'primer_apellido',
                        'segundo_apellido',
                        'primer_nombre',
                        'segundo_nombre',
                        'tipo_documento',
                        'documento',
                        'ciudad_expedicion',
                        'sexo',
                        'fecha_nacimiento',
                        'edad',
                        'ciudad_nacimiento',
                        'numero_hermanos',
                        'correo',
                        'correo_familiar',
                        'telefono_emergencia',
                        'eps',
                        'rh',
                        'referido',
                        'parentesco_matricula',
                        'observaciones',
                    ]));

                    $destino->fill([
                        'sede_id' => $sedeId,
                        'periodo_lectivo_id' => $periodoDestinoId,
                        'promocionado_desde_student_id' => $origen->id,
                        'course_id' => $detalle['curso_destino_id'],
                        'estado' => 'activo',
                        'control' => 'Estudiante antiguo',
                        'folio' => null,
                        'foto' => null,
                        'fecha_matricula' => null,
                        'documentos_fisicos' => null,
                        'ultimo_grado' => $ultimoGrado,
                        'anio_ultimo_grado' => $plan['periodo_origen'],
                        'institucion_anterior' => null,
                    ]);

                    $destino->save();

                    /*
                    |--------------------------------------------------------------------------
                    | Copiar fotografía
                    |--------------------------------------------------------------------------
                    */

                    if (filled($origen->foto)) {
                        $destino->foto = $this->copiarArchivo(
                            'public',
                            $origen->foto,
                            'students',
                            $archivosCreados
                        );

                        $destino->save();

                        $resultado['fotografias_copiadas']++;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Copiar acudientes y documentos
                    |--------------------------------------------------------------------------
                    */

                    $resultado['acudientes_copiados'] +=
                        $this->copiarAcudientes(
                            $origen,
                            $destino
                        );

                    $resultado['documentos_copiados'] +=
                        $this->copiarDocumentos(
                            $origen,
                            $destino,
                            $archivosCreados
                        );

                    $resultado['creados']++;
                }

                return $resultado;
            });
        } catch (\Throwable $e) {
            /*
            |--------------------------------------------------------------------------
            | Eliminar únicamente archivos nuevos
            |--------------------------------------------------------------------------
            */

            foreach (array_reverse($archivosCreados) as $archivo) {
                try {
                    $storage = Storage::disk($archivo['disco']);

                    if ($storage->exists($archivo['ruta'])) {
                        if (!$storage->delete($archivo['ruta'])) {
                            throw new \RuntimeException(
                                'No fue posible eliminar la copia.'
                            );
                        }
                    }
                } catch (\Throwable $errorLimpieza) {
                    report($errorLimpieza);
                }
            }

            throw $e;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Formatear último grado cursado
    |--------------------------------------------------------------------------
    */

    private function formatearUltimoGrado(
        Course $curso
    ): string {
        $grado = trim((string) $curso->grado);

        if (ctype_digit($grado)) {
            return $grado . '°';
        }

        return trim((string) $curso->descripcion)
            ?: $grado;
    }
}