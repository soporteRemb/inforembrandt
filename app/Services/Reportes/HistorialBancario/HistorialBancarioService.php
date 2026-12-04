<?php

namespace App\Services\Reportes\HistorialBancario;

use App\Models\HistorialOperacionBancaria;
use Carbon\Carbon;

class HistorialBancarioService
{
    public function generar(
        int $sedeId,
        int $periodoLectivoId,
        string $fechaDesde,
        string $fechaHasta
    ): array {
        $desde = Carbon::parse($fechaDesde)->startOfDay();
        $hasta = Carbon::parse($fechaHasta)->addDay()->startOfDay();

        $operaciones = HistorialOperacionBancaria::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->where('created_at', '>=', $desde)
            ->where('created_at', '<', $hasta)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $registros = $operaciones->map(function ($operacion) {
            $fecha = $operacion->created_at
                ->copy()
                ->setTimezone('America/Bogota');

            return [
                'fecha' => $fecha->format('d/m/Y'),
                'hora' => $fecha->format('h:i:s A'),
                'fecha_hora' => $fecha->format('Y-m-d H:i:s'),
                'usuario' => $operacion->nombre_usuario,
                'operacion' => match ($operacion->tipo_operacion) {
                    HistorialOperacionBancaria::EXPORTACION =>
                        'Exportación de archivo plano bancario',

                    HistorialOperacionBancaria::IMPORTACION =>
                        'Importación de pagos bancarios',

                    default => $operacion->tipo_operacion,
                },
            ];
        })->values()->all();

        return [
            'contexto' => [
                'sede_id' => $sedeId,
                'periodo_lectivo_id' => $periodoLectivoId,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],

            'registros' => $registros,

            'cantidad_registros' => count($registros),

            'total_exportaciones' => $operaciones
                ->where(
                    'tipo_operacion',
                    HistorialOperacionBancaria::EXPORTACION
                )->count(),

            'total_importaciones' => $operaciones
                ->where(
                    'tipo_operacion',
                    HistorialOperacionBancaria::IMPORTACION
                )->count(),
        ];
    }
}