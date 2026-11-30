<?php

namespace App\Services\Reportes;

class CatalogoReportes
{
    public static function disponibles(): array
    {
        $reportes = [
            'resumen_ingresos' => 'Resumen de ingresos',
        ];

        asort($reportes, SORT_NATURAL | SORT_FLAG_CASE);

        return $reportes;
    }
}