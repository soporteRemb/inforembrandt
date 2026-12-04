<?php

namespace App\Services\Importacion\Acudientes;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\Estudiantes\IndependenciaAcudientesService;
use App\Services\Importacion\BaseImportService;
use App\Services\Importacion\Contracts\ImportadorInterface;
use App\Services\Importacion\DTO\ResultadoImportacion;
use App\Services\Estudiantes\ProteccionCamposService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AcudientesImportService extends BaseImportService implements ImportadorInterface
{
    public function importar(
        string $path,
        array $opciones = []
    ): ResultadoImportacion {
        $resultado = $this->nuevoResultado();

        $independencia = app(IndependenciaAcudientesService::class);

        $sedeId = (int) ($opciones['sede_id'] ?? 0);
        $periodoLectivoId = (int) (
            $opciones['periodo_lectivo_id'] ?? 0
        );

        if (! $sedeId || ! $periodoLectivoId) {
            $resultado->agregarError(
                'Debe seleccionar sede y periodo lectivo.'
            );

            return $resultado;
        }

        $sheet = $this->abrirHojaActiva($path);
        $ultimaFila = $sheet->getHighestDataRow();

        /*
        |--------------------------------------------------------------------------
        | Detectar plantilla ampliada
        |--------------------------------------------------------------------------
        |
        | El formato histórico termina en U.
        | La plantilla generada desde Pre-matrículas agrega información desde V.
        |
        */

        $encabezadoTipoDocumentoAcudiente = mb_strtoupper(
            trim((string) $sheet->getCell('V1')->getValue()),
            'UTF-8'
        );

        $esArchivoPreMatricula =
            $encabezadoTipoDocumentoAcudiente
            === 'TIPO_DOCUMENTO_ACUDIENTE';

        /*
        |--------------------------------------------------------------------------
        | Compatibilidad con la estructura de guardians
        |--------------------------------------------------------------------------
        |
        | Solo se enviarán estos datos si las columnas existen realmente.
        |
        */

        $tieneLugarTrabajo = Schema::hasColumn(
            'guardians',
            'lugar_trabajo'
        );

        $tieneParentesco = Schema::hasColumn(
            'guardians',
            'parentesco'
        );

        DB::beginTransaction();

        try {
            for ($fila = 2; $fila <= $ultimaFila; $fila++) {
                /*
                |--------------------------------------------------------------------------
                | Documento del estudiante
                |--------------------------------------------------------------------------
                */

                $documentoEstudiante = $this->normalizarTexto(
                    $this->valor($sheet, "A{$fila}")
                );

                if ($documentoEstudiante === '') {
                    continue;
                }

                $resultado->filasLeidas++;

                $student = Student::query()
                    ->where('sede_id', $sedeId)
                    ->where(
                        'periodo_lectivo_id',
                        $periodoLectivoId
                    )
                    ->where(
                        'documento',
                        $documentoEstudiante
                    )
                    ->first();

                if (! $student) {
                    $this->agregarError(
                        $fila,
                        "No existe estudiante con documento {$documentoEstudiante}."
                    );

                    $resultado->omitidos++;

                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Bloques históricos A-U
                |--------------------------------------------------------------------------
                |
                | Cada bloque contiene:
                | nombre, documento, teléfono, correo y dirección.
                |
                */

                $bloques = [
                    'acudiente' => [
                        'columnas' => ['B', 'C', 'D', 'E', 'F'],
                        'tipo_documento' => 'V',
                        'lugar_trabajo' => 'W',
                        'parentesco' => 'X',
                    ],

                    'padre' => [
                        'columnas' => ['G', 'H', 'I', 'J', 'K'],
                        'tipo_documento' => 'Y',
                        'lugar_trabajo' => 'Z',
                        'parentesco' => null,
                    ],

                    'madre' => [
                        'columnas' => ['L', 'M', 'N', 'O', 'P'],
                        'tipo_documento' => 'AA',
                        'lugar_trabajo' => 'AB',
                        'parentesco' => null,
                    ],

                    'deudor_economico' => [
                        'columnas' => ['Q', 'R', 'S', 'T', 'U'],
                        'tipo_documento' => null,
                        'lugar_trabajo' => null,
                        'parentesco' => null,
                    ],
                ];

                $acudienteImportado = null;

                foreach ($bloques as $tipo => $configuracion) {
                    [
                        $colNombre,
                        $colDocumento,
                        $colTelefono,
                        $colCorreo,
                        $colDireccion,
                    ] = $configuracion['columnas'];

                    /*
                    |--------------------------------------------------------------------------
                    | Datos del formato histórico
                    |--------------------------------------------------------------------------
                    */

                    $nombre = $this->normalizarTexto(
                        $this->valor(
                            $sheet,
                            "{$colNombre}{$fila}"
                        )
                    );

                    $documento = $this->normalizarTexto(
                        $this->valor(
                            $sheet,
                            "{$colDocumento}{$fila}"
                        )
                    );

                    $telefono = $this->normalizarTexto(
                        $this->valor(
                            $sheet,
                            "{$colTelefono}{$fila}"
                        )
                    );

                    $correo = $this->normalizarTexto(
                        $this->valor(
                            $sheet,
                            "{$colCorreo}{$fila}"
                        )
                    );

                    $direccion = $this->normalizarTexto(
                        $this->valor(
                            $sheet,
                            "{$colDireccion}{$fila}"
                        )
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Datos adicionales de la plantilla ampliada
                    |--------------------------------------------------------------------------
                    */

                    $tipoDocumentoExcel = '';

                    if (
                        $esArchivoPreMatricula
                        && filled(
                            $configuracion['tipo_documento']
                        )
                    ) {
                        $tipoDocumentoExcel =
                            $this->normalizarTexto(
                                $this->valor(
                                    $sheet,
                                    $configuracion['tipo_documento']
                                    . $fila
                                )
                            );
                    }

                    $lugarTrabajo = '';

                    if (
                        $esArchivoPreMatricula
                        && filled(
                            $configuracion['lugar_trabajo']
                        )
                    ) {
                        $lugarTrabajo =
                            $this->normalizarTexto(
                                $this->valor(
                                    $sheet,
                                    $configuracion['lugar_trabajo']
                                    . $fila
                                )
                            );
                    }

                    $parentesco = '';

                    if (
                        $esArchivoPreMatricula
                        && filled(
                            $configuracion['parentesco']
                        )
                    ) {
                        $parentesco =
                            $this->normalizarTexto(
                                $this->valor(
                                    $sheet,
                                    $configuracion['parentesco']
                                    . $fila
                                )
                            );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Ignorar bloques completamente vacíos
                    |--------------------------------------------------------------------------
                    */

                    $deudorDesdeAcudiente = false;

                    if (
                        $nombre === ''
                        && $documento === ''
                        && $telefono === ''
                        && $correo === ''
                        && $direccion === ''
                    ) {
                        if (
                            $tipo === 'deudor_economico'
                            && $acudienteImportado !== null
                        ) {
                            $deudorDesdeAcudiente = true;

                            $nombre = (string) $acudienteImportado->nombre;
                            $documento = (string) $acudienteImportado->documento;
                            $telefono = (string) $acudienteImportado->telefono;
                            $correo = (string) $acudienteImportado->correo;
                            $direccion = (string) $acudienteImportado->direccion;
                            $tipoDocumentoExcel = (string) $acudienteImportado->tipo_documento;
                            $lugarTrabajo = (string) $acudienteImportado->lugar_trabajo;
                        } else {
                            continue;
                        }
                    }

                    if ($nombre === '') {
                        $tipoVisible = $this->tipoVisible(
                            $tipo
                        );

                        $this->agregarError(
                            $fila,
                            "El {$tipoVisible} del estudiante {$documentoEstudiante} no tiene nombre."
                        );

                        $resultado->omitidos++;

                        continue;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Documento temporal
                    |--------------------------------------------------------------------------
                    |
                    | Se conserva el comportamiento actual para responsables sin
                    | número de documento.
                    |
                    */

                    if ($documento === '') {
                        $documento =
                            $this->documentoTemporal(
                                $student->documento,
                                $tipo,
                                $nombre
                            );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Buscar el registro correspondiente al estudiante y tipo
                    |--------------------------------------------------------------------------
                    */

                    $relaciones = DB::table('guardian_student')
                        ->where('student_id', $student->id)
                        ->where('tipo', $tipo)
                        ->where('estado', 'activo')
                        ->lockForUpdate()
                        ->get();

                    if ($relaciones->count() > 1) {
                        $resultado->omitidos++;

                        $resultado->agregarAdvertencia(
                            "Fila {$fila}: estudiante {$documentoEstudiante}. "
                            . "Existen múltiples relaciones activas para {$tipo}."
                        );

                        continue;
                    }

                    $relacionActual = $relaciones->first();

                    $guardianExistente = $relacionActual
                        ? Guardian::query()
                            ->lockForUpdate()
                            ->findOrFail($relacionActual->guardian_id)
                        : null;

                    /*
                    |--------------------------------------------------------------------------
                    | Compatibilidad con registros antiguos
                    |--------------------------------------------------------------------------
                    */

                    if (!$guardianExistente) {
                        $guardianExistente = Guardian::query()
                            ->where('student_id', $student->id)
                            ->where('tipo', $tipo)
                            ->whereDoesntHave('students', function ($query) use ($tipo) {
                                $query->where('guardian_student.tipo', $tipo)
                                    ->where('guardian_student.estado', 'inactivo');
                            })
                            ->where(function ($query) {
                                $query
                                    ->whereNull('estado')
                                    ->orWhere('estado', 'activo');
                            })
                            ->lockForUpdate()
                            ->first();
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Conservar el deudor económico existente
                    |--------------------------------------------------------------------------
                    */

                    $permiteActualizarDeudor =
                        $esArchivoPreMatricula
                        && filled($student->promocionado_desde_student_id)
                        && ! $deudorDesdeAcudiente
                        && filled($documento)
                        && ! str_starts_with(strtoupper($documento), 'TEMP-');

                    if (
                        $tipo === 'deudor_economico'
                        && $guardianExistente
                        && ! $permiteActualizarDeudor
                    ) {
                        $documentoActual = trim(
                            (string) $guardianExistente->documento
                        );

                        $documentoNuevo = trim((string) $documento);

                        if (
                            $documentoActual !== $documentoNuevo
                            || $documentoActual === ''
                            || $documentoNuevo === ''
                            || str_starts_with(strtoupper($documentoActual), 'TEMP-')
                            || str_starts_with(strtoupper($documentoNuevo), 'TEMP-')
                        ) {
                            $resultado->omitidos++;

                            $resultado->agregarAdvertencia(
                                "Fila {$fila}: estudiante {$documentoEstudiante}. "
                                . "Se conserva el deudor económico existente "
                                . "({$guardianExistente->nombre}, documento {$documentoActual}), "
                                . "porque el documento de origen ({$documentoNuevo}) "
                                . "es diferente o no permite confirmar su identidad."
                            );

                            continue;
                        }
                    }

                    $cambioIdentidad =
                        $guardianExistente
                        && trim((string) $guardianExistente->documento)
                            !== trim((string) $documento);

                    $reemplazoDesdePreMatricula =
                        $esArchivoPreMatricula && $cambioIdentidad;

                    $tipoDocumento =
                        $tipoDocumentoExcel !== ''
                            ? $this->normalizarTipoDocumento(
                                $tipoDocumentoExcel
                            )
                            : (
                                ($reemplazoDesdePreMatricula
                                    ? null
                                    : $guardianExistente?->tipo_documento)
                                ?: 'CC'
                            );

                    /*
                    |--------------------------------------------------------------------------
                    | Datos para crear o actualizar Guardian
                    |--------------------------------------------------------------------------
                    */

                    $datosGuardian = [
                        /*
                        | Compatibilidad temporal con la estructura anterior.
                        */
                        'student_id' => $student->id,
                        'tipo' => $tipo,

                        'nombre' => $nombre,
                        'tipo_documento' => $tipoDocumento,
                        'telefono' => $telefono ?: null,
                        'correo' => $correo ?: null,
                        'direccion' => $direccion ?: null,
                        'estado' => 'activo',
                    ];

                    /*
                    |--------------------------------------------------------------------------
                    | Lugar de trabajo
                    |--------------------------------------------------------------------------
                    |
                    | El formato antiguo no trae este dato. Si se actualiza un
                    | acudiente existente con un archivo antiguo, conservamos el
                    | valor almacenado.
                    |
                    */

                    if ($tieneLugarTrabajo) {
                        $datosGuardian['lugar_trabajo'] =
                            $lugarTrabajo !== ''
                                ? $lugarTrabajo
                                : (
                                    $reemplazoDesdePreMatricula
                                        ? null
                                        : ($guardianExistente?->lugar_trabajo ?: null)
                                );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Parentesco
                    |--------------------------------------------------------------------------
                    |
                    | Solo la sección principal de acudiente trae parentesco en X.
                    |
                    */

                    if ($tieneParentesco) {
                        $datosGuardian['parentesco'] =
                            $parentesco !== ''
                                ? $parentesco
                                : (
                                    ($reemplazoDesdePreMatricula
                                        ? null
                                        : $guardianExistente?->parentesco)
                                    ?: $this->parentescoPredeterminado($tipo)
                                );
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Crear o actualizar un registro independiente
                    |--------------------------------------------------------------------------
                    */

                    $guardian = $guardianExistente;

                    if (
                        $guardian
                        && $independencia->requiereCopiaIndependiente(
                            $guardian,
                            $student,
                            $tipo
                        )
                    ) {
                        $guardian = $independencia->crearCopiaIndependiente(
                            $guardian,
                            $student,
                            $tipo
                        );
                    }

                    if (!$guardian) {
                        $guardian = new Guardian();
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Conservar la cuenta de acceso
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $guardianExistente
                        && trim((string) $guardianExistente->documento) === $documento
                    ) {
                        $datosGuardian['user_id'] = $guardianExistente->user_id;
                    } else {
                        $datosGuardian['user_id'] = null;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Recuperar una cuenta existente de la misma persona
                    |--------------------------------------------------------------------------
                    */

                    if (
                        (!$guardianExistente || $reemplazoDesdePreMatricula)
                        && !$datosGuardian['user_id']
                        && $documento !== ''
                        && !str_starts_with(strtoupper($documento), 'TEMP-')
                    ) {
                        $usuariosAsociados = Guardian::query()
                            ->where('documento', $documento)
                            ->whereNotNull('user_id')
                            ->pluck('user_id')
                            ->unique()
                            ->values();

                        if ($usuariosAsociados->count() === 1) {
                            $datosGuardian['user_id'] = $usuariosAsociados->first();
                        } elseif ($usuariosAsociados->count() > 1) {
                            $resultado->agregarAdvertencia(
                                "Fila {$fila}: estudiante {$documentoEstudiante}. "
                                . "El documento {$documento} tiene varias cuentas "
                                . "de acceso asociadas. No se asignó automáticamente "
                                . "una cuenta al registro de {$tipo}."
                            );
                        }
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Guardar los datos del acudiente
                    |--------------------------------------------------------------------------
                    */

                    $datosGuardar = array_merge($datosGuardian, [
                        'student_id' => $student->id,
                        'tipo' => $tipo,
                        'documento' => $documento,
                        'estado' => 'activo',
                    ]);

                    if ($guardian->exists) {
                        if ($cambioIdentidad) {
                            $guardian->campos_protegidos = null;
                        } else {
                            $datosGuardar = app(ProteccionCamposService::class)
                                ->filtrarDatosImportacion(
                                    $guardian,
                                    $datosGuardar
                                );
                        }
                    }

                    $guardian->fill($datosGuardar);

                    $guardian->save();

                    if ($tipo === 'acudiente') {
                        $acudienteImportado = $guardian;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Mantener la relación independiente por estudiante y tipo
                    |--------------------------------------------------------------------------
                    */

                    if ($relacionActual) {
                        if (
                            (int) $relacionActual->guardian_id
                            !== (int) $guardian->id
                        ) {
                            DB::table('guardian_student')
                                ->where('id', $relacionActual->id)
                                ->update([
                                    'guardian_id' => $guardian->id,
                                    'updated_at' => now(),
                                ]);
                        }

                        $resultado->actualizados++;
                    } else {
                        DB::table('guardian_student')->updateOrInsert(
                            [
                                'guardian_id' => $guardian->id,
                                'student_id' => $student->id,
                                'tipo' => $tipo,
                            ],
                            [
                                'estado' => 'activo',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]
                        );

                        $resultado->creados++;
                    }
                }
            }

            DB::commit();

            return $resultado;
        } catch (\Throwable $e) {
            DB::rollBack();

            $resultado->agregarError(
                'Error general durante la importación: '
                . $e->getMessage()
            );

            return $resultado;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Documento temporal
    |--------------------------------------------------------------------------
    */

    private function documentoTemporal(
        string $documentoEstudiante,
        string $tipo,
        string $nombre
    ): string {
        return 'TEMP-'
            . strtoupper($tipo)
            . '-'
            . $documentoEstudiante
            . '-'
            . substr(md5($nombre), 0, 8);
    }

    /*
    |--------------------------------------------------------------------------
    | Normalizar tipo de documento
    |--------------------------------------------------------------------------
    */

    private function normalizarTipoDocumento(
        string $tipoDocumento
    ): string {
        return match (
            mb_strtoupper(
                trim($tipoDocumento),
                'UTF-8'
            )
        ) {
            'RC',
            'REGISTRO CIVIL' => 'RC',

            'TI',
            'TARJETA DE IDENTIDAD' => 'TI',

            'CC',
            'CÉDULA DE CIUDADANÍA',
            'CEDULA DE CIUDADANIA' => 'CC',

            'CE',
            'CÉDULA DE EXTRANJERÍA',
            'CEDULA DE EXTRANJERIA' => 'CE',

            'PASAPORTE',
            'PA' => 'PA',

            '',
            'SIN DEFINIR' => 'CC',

            default => mb_strtoupper(
                trim($tipoDocumento),
                'UTF-8'
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Parentesco predeterminado
    |--------------------------------------------------------------------------
    */

    private function parentescoPredeterminado(
        string $tipo
    ): ?string {
        return match ($tipo) {
            'padre' => 'Padre',
            'madre' => 'Madre',
            'deudor_economico' => 'Deudor económico',
            default => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Nombre visible del tipo
    |--------------------------------------------------------------------------
    */

    private function tipoVisible(string $tipo): string
    {
        return match ($tipo) {
            'deudor_economico' => 'deudor económico',
            default => str_replace('_', ' ', $tipo),
        };
    }
}