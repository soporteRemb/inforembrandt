<?php

namespace App\Services\Reportes;

class CatalogoReportes
{
    public static function disponibles(): array
    {
        $reportes = [
            'resumen_ingresos' => 'Resumen de ingresos',
            'historial_bancario' => 'Historial de operaciones bancarias',
            'estudiantes_matriculados' => 'Estudiantes matriculados',
            'listado_estudiantes' => 'Listado de estudiantes',
            'listado_acudientes' => 'Listado de acudientes',
        ];

        asort($reportes, SORT_NATURAL | SORT_FLAG_CASE);

        return $reportes;
    }
}