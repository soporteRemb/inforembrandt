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
            ->with('reversadoPor')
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
                'id' => (int) $operacion->id,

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

                'tipo_operacion' => $operacion->tipo_operacion,
                'nombre_archivo' => $operacion->nombre_archivo,
                'estado' => $operacion->estado,
                'cantidad_pagos' => (int) $operacion->cantidad_registros,
                'total_importado' => $operacion->total_importado,

                'reversado_en' => $operacion->reversado_en
                    ?->copy()
                    ->setTimezone('America/Bogota')
                    ->format('d/m/Y h:i:s A'),

                'reversado_por' => $operacion->reversadoPor?->name,
                'motivo_reversion' => $operacion->motivo_reversion,

                'puede_reversarse' =>
                    $operacion->tipo_operacion
                        === HistorialOperacionBancaria::IMPORTACION
                    && in_array(
                        $operacion->estado,
                        [
                            HistorialOperacionBancaria::ESTADO_COMPLETADA,
                            HistorialOperacionBancaria::ESTADO_INTERRUMPIDA,
                        ],
                        true
                    )
                    && $operacion->reversado_en === null
                    && $operacion->cantidad_registros > 0,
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