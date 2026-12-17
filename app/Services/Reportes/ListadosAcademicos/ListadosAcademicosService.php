<?php

namespace App\Services\Reportes\ListadosAcademicos;

use App\Models\Course;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Support\Collection;

class ListadosAcademicosService
{
    public function grados(
        int $sedeId,
        int $periodoId
    ): array {
        $orden = array_flip([
            'C', 'P', 'J', 'T',
            '1', '2', '3', '4', '5',
            '6', '7', '8', '9', '10', '11',
        ]);

        return Course::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoId)
            ->whereNotNull('grado')
            ->distinct()
            ->pluck('grado')
            ->sortBy(fn ($grado) =>
                $orden[(string) $grado] ?? 999
            )
            ->mapWithKeys(fn ($grado) => [
                (string) $grado => match ((string) $grado) {
                    'C' => 'Ciclo 1',
                    'P' => 'Prejardín',
                    'J' => 'Jardín',
                    'T' => 'Transición',
                    default => $grado . '°',
                },
            ])
            ->all();
    }

    public function cursos(
        int $sedeId,
        int $periodoId,
        ?string $grado = null
    ): array {
        return Course::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoId)
            ->when(
                filled($grado),
                fn ($query) => $query->where('grado', $grado)
            )
            ->orderBy('curso')
            ->pluck('curso', 'id')
            ->all();
    }

    private function estudiantes(
        int $sedeId,
        int $periodoId,
        ?string $grado = null,
        ?int $cursoId = null
    ): Collection {
        return Student::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoId)
            ->where('estado', 'activo')
            ->whereHas('archivosDocumentos', function ($query) {
                $query->where('tipo_documento', 'matricula_electronica');
            })
            ->with([
                'course' => fn ($query) => $query
                    ->where('sede_id', $sedeId)
                    ->where('periodo_lectivo_id', $periodoId),

                'guardians' => fn ($query) => $query
                    ->where('guardian_student.estado', 'activo')
                    ->whereIn('guardian_student.tipo', [
                        'acudiente', 'padre', 'madre',
                    ])
                    ->orderBy('guardians.id'),
            ])
            ->when(
                filled($grado) || $cursoId !== null,
                function ($query) use (
                    $sedeId,
                    $periodoId,
                    $grado,
                    $cursoId
                ) {
                    $query->whereHas(
                        'course',
                        function ($course) use (
                            $sedeId,
                            $periodoId,
                            $grado,
                            $cursoId
                        ) {
                            $course
                                ->where('sede_id', $sedeId)
                                ->where(
                                    'periodo_lectivo_id',
                                    $periodoId
                                )
                                ->when(
                                    filled($grado),
                                    fn ($q) => $q->where(
                                        'grado', $grado
                                    )
                                )
                                ->when(
                                    $cursoId !== null,
                                    fn ($q) => $q->where(
                                        'id', $cursoId
                                    )
                                );
                        }
                    );
                }
            )
            ->orderBy('primer_apellido')
            ->orderBy('segundo_apellido')
            ->orderBy('primer_nombre')
            ->orderBy('segundo_nombre')
            ->orderBy('id')
            ->get();
    }

    private function familiar(
        Student $student,
        string $tipo
    ): ?Guardian {
        $guardian = $student->guardians
            ->first(fn ($item) =>
                $item->pivot->tipo === $tipo
            );

        if ($guardian) {
            return $guardian;
        }

        return Guardian::query()
            ->where('student_id', $student->id)
            ->where('tipo', $tipo)
            ->where(function ($query) {
                $query
                    ->whereNull('estado')
                    ->orWhere('estado', 'activo');
            })
            ->orderBy('id')
            ->first();
    }

    private function nivel(?string $grado): string
    {
        return match ($grado) {
            'C', 'P', 'J', 'T',
            '1', '2', '3', '4', '5' => 'Primaria',

            '6', '7', '8', '9',
            '10', '11' => 'Secundaria',

            default => '',
        };
    }

    private function genero(?string $sexo): string
    {
        return match (
            mb_strtoupper(trim((string) $sexo), 'UTF-8')
        ) {
            'M', 'MASCULINO' => 'M',
            'F', 'FEMENINO' => 'F',
            default => '',
        };
    }

    private function documentoFamiliar(
        ?Guardian $guardian
    ): string {
        $documento = trim(
            (string) $guardian?->documento
        );

        return str_starts_with(
            strtoupper($documento),
            'TEMP-'
        ) ? '' : $documento;
    }

    private function datosFamiliar(
        ?Guardian $guardian
    ): array {
        return [
            (string) $guardian?->nombre,
            $this->documentoFamiliar($guardian),
            (string) $guardian?->telefono,
            (string) $guardian?->correo,
            (string) $guardian?->direccion,
        ];
    }

    public function listadoEstudiantes(
        int $sedeId,
        int $periodoId,
        ?string $grado = null,
        ?int $cursoId = null
    ): array {
        $encabezados = [
            'NOMBRES',
            'APELLIDOS',
            'IDENTIFICACION',
            'FECHA_NACIMIENTO',
            'GENERO',
            'TELEFONO',
            'EMAIL',
            'DIRECCION',
            'NIVEL',
            'GRADO',
            'SECCION',
            'CODIGO',
        ];

        $filas = $this->estudiantes(
            $sedeId,
            $periodoId,
            $grado,
            $cursoId
        )->map(function (Student $student) {
            $acudiente = $this->familiar(
                $student,
                'acudiente'
            );

            $gradoActual = (string) $student->course?->grado;

            return [
                (string) $student->nombres,
                (string) $student->apellidos,
                (string) $student->documento,

                $student->fecha_nacimiento
                    ? \Illuminate\Support\Carbon::parse(
                        $student->fecha_nacimiento
                    )->format('d/m/Y')
                    : '',

                $this->genero($student->sexo),
                (string) $student->telefono_emergencia,
                (string) $student->correo,
                (string) $acudiente?->direccion,
                $this->nivel($gradoActual),
                $gradoActual,
                (string) $student->course?->curso,
                (string) $student->codigo,
            ];
        })->all();

        return [
            'encabezados' => $encabezados,
            'filas' => $filas,
            'total' => count($filas),
        ];
    }

    public function listadoAcudientes(
        int $sedeId,
        int $periodoId,
        ?string $grado = null,
        ?int $cursoId = null
    ): array {
        $encabezados = [
            'IDENTIFICACION',
            'NOMBRE ACUDIENTE',
            'CEDULA ACUDIENTE',
            'TELEFONO ACUDIENTE',
            'CORREO ACUDIENTE',
            'DIRECCION ACUDIENTE',
            'PADRE',
            'CEDULA PADRE',
            'TELEFONO PADRE',
            'CORREO PADRE',
            'DIRECCION PADRE',
            'NOMBRE MADRE',
            'CEDULA MADRE',
            'TELEFONO MADRE',
            'CORREO MADRE',
            'DIRECCION MADRE',
        ];

        $filas = $this->estudiantes(
            $sedeId,
            $periodoId,
            $grado,
            $cursoId
        )->map(function (Student $student) {
            return array_merge(
                [(string) $student->documento],

                $this->datosFamiliar(
                    $this->familiar($student, 'acudiente')
                ),

                $this->datosFamiliar(
                    $this->familiar($student, 'padre')
                ),

                $this->datosFamiliar(
                    $this->familiar($student, 'madre')
                )
            );
        })->all();

        return [
            'encabezados' => $encabezados,
            'filas' => $filas,
            'total' => count($filas),
        ];
    }
}