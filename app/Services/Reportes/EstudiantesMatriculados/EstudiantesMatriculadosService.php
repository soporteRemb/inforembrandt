<?php

namespace App\Services\Reportes\EstudiantesMatriculados;

use App\Models\Student;
use Carbon\Carbon;

class EstudiantesMatriculadosService
{
    public function generar(
        int $sedeId,
        int $periodoLectivoId,
        string $fechaDesde,
        string $fechaHasta
    ): array {
        $estudiantes = Student::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->where(function ($query) use ($fechaDesde, $fechaHasta) {
                $query->where(function ($rango) use ($fechaDesde, $fechaHasta) {
                    $rango->whereDate('fecha_matricula', '>=', $fechaDesde)
                        ->whereDate('fecha_matricula', '<=', $fechaHasta);
                })->orWhereNull('fecha_matricula');
            })
            ->whereHas('archivosDocumentos', function ($query) {
                $query->where(
                    'tipo_documento',
                    'matricula_electronica'
                );
            })
            ->with('course')
            ->get();

        $registros = $estudiantes->map(function ($estudiante) {
            return [
                'student_id' => $estudiante->id,

                'course_id' => $estudiante->course_id,

                'codigo' => (string) $estudiante->codigo,

                'documento' => (string) $estudiante->documento,

                'estudiante' => trim(
                    $estudiante->apellidos.' '.$estudiante->nombres
                ),

                'grado' => trim(
                    (string) ($estudiante->course?->descripcion ?? '')
                ),

                'codigo_grado' => (string) (
                    $estudiante->course?->grado ?? ''
                ),

                'curso' => (string) (
                    $estudiante->course?->curso ?? ''
                ),

                'fecha_matricula' => filled($estudiante->fecha_matricula)
                    ? Carbon::parse($estudiante->fecha_matricula)
                        ->format('d/m/Y')
                    : '',

                'fecha_matricula_excel' => filled($estudiante->fecha_matricula)
                    ? Carbon::parse($estudiante->fecha_matricula)
                        ->format('Y-m-d')
                    : null,

                'control' => (string) ($estudiante->control ?? ''),

                'estado' => (string) ($estudiante->estado ?? ''),
            ];
        });

        // Orden académico por grado, curso y estudiante.
        $prioridadGrados = [
            'C' => 0,
            'P' => 1,
            'J' => 2,
            'T' => 3,
        ];

        $registros = $registros->sort(function ($a, $b) use ($prioridadGrados) {
            $gradoA = strtoupper(trim($a['codigo_grado']));
            $gradoB = strtoupper(trim($b['codigo_grado']));

            $ordenA = match (true) {
                isset($prioridadGrados[$gradoA]) => $prioridadGrados[$gradoA],
                $gradoA === '' => 6,
                ctype_digit($gradoA) => 5,
                default => 4,
            };

            $ordenB = match (true) {
                isset($prioridadGrados[$gradoB]) => $prioridadGrados[$gradoB],
                $gradoB === '' => 6,
                ctype_digit($gradoB) => 5,
                default => 4,
            };

            if ($ordenA !== $ordenB) {
                return $ordenA <=> $ordenB;
            }

            $comparacion = strnatcasecmp($gradoA, $gradoB);

            if ($comparacion !== 0) {
                return $comparacion;
            }

            $comparacion = strnatcasecmp(
                $a['curso'],
                $b['curso']
            );

            if ($comparacion !== 0) {
                return $comparacion;
            }

            return strnatcasecmp(
                $a['estudiante'],
                $b['estudiante']
            );
        })->values();

        // Resumen por curso.
        $resumenCursos = $registros
            ->groupBy('course_id')
            ->map(function ($grupo) {
                $primero = $grupo->first();

                return [
                    'grado' => $primero['grado'],

                    'curso' => $primero['curso'],

                    ...$this->contabilizar($grupo),
                ];
            })
            ->values()
            ->all();

        return [
            'contexto' => [
                'sede_id' => $sedeId,
                'periodo_lectivo_id' => $periodoLectivoId,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],

            'registros' => $registros->all(),

            'cantidad_registros' => $registros->count(),

            'resumen_cursos' => $resumenCursos,

            'totales' => $this->contabilizar($registros),

            'total_inactivos' => $registros
                ->where('estado', 'inactivo')
                ->count(),

            'total_retirados' => $registros
                ->where('estado', 'retirado')
                ->count(),
        ];
    }

    protected function contabilizar($registros): array
    {
        $nuevos = $registros
            ->where('control', 'Estudiante nuevo')
            ->count();

        $antiguos = $registros
            ->where('control', 'Estudiante antiguo')
            ->count();

        $transferidos = $registros
            ->where('control', 'Transferido')
            ->count();

        $total = $registros->count();

        return [
            'nuevos' => $nuevos,

            'antiguos' => $antiguos,

            'transferidos' => $transferidos,

            'sin_clasificar' => $total
                - $nuevos
                - $antiguos
                - $transferidos,

            'total' => $total,
        ];
    }
}