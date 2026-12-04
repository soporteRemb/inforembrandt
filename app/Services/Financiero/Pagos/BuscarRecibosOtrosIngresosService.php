<?php

namespace App\Services\Financiero\Pagos;

use App\Models\OperacionPago;
use App\Models\ReciboPago;

class BuscarRecibosOtrosIngresosService
{
    public function buscar(
        string $busqueda,
        int $sedeId,
        int $periodoLectivoId,
    ): array {
        $busqueda = trim($busqueda);

        if (
            mb_strlen($busqueda) < 2
            || $sedeId <= 0
            || $periodoLectivoId <= 0
        ) {
            return [];
        }

        $patron = '%' . addcslashes($busqueda, '\\%_') . '%';

        $operaciones = OperacionPago::query()
            ->where('sede_id', $sedeId)
            ->where('periodo_lectivo_id', $periodoLectivoId)
            ->whereNull('student_id')
            ->whereHas('recibos', function ($query) {
                $query->where(
                    'tipo_registro',
                    ReciboPago::TIPO_OTROS_INGRESOS
                );
            })
            ->where(function ($query) use ($patron, $busqueda) {
                $query
                    ->where('nombre_persona', 'like', $patron)
                    ->orWhere('documento_persona', 'like', $patron);

                if (ctype_digit($busqueda)) {
                    $query->orWhereHas('recibos', function ($recibos) use ($busqueda) {
                        $recibos
                            ->where('tipo_registro', ReciboPago::TIPO_OTROS_INGRESOS)
                            ->where('numero_recibo', $busqueda);
                    });
                }
            })
            ->with([
                'recibos' => function ($query) {
                    $query
                        ->where('tipo_registro', ReciboPago::TIPO_OTROS_INGRESOS)
                        ->with('conceptoCobro')
                        ->orderBy('id');
                },
            ])
            ->orderByDesc('registrado_en')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return $operaciones->map(function (OperacionPago $operacion) {
            $primerRecibo = $operacion->recibos->first();

            $conceptos = $operacion->recibos
                ->map(fn ($recibo) => $recibo->conceptoCobro?->descripcion)
                ->filter()
                ->unique()
                ->implode(' · ');

            return [
                'operacion_pago_id' => (int) $operacion->id,
                'numero_recibo' => (string) $primerRecibo?->numero_recibo,
                'anio' => $primerRecibo?->anio,
                'nombre' => $operacion->nombre_persona,
                'documento' => $operacion->documento_persona,
                'grado' => $operacion->grado_persona,
                'curso' => $operacion->curso_persona,
                'fecha' => $operacion->registrado_en?->format('d/m/Y'),
                'conceptos' => $conceptos,
                'total_recibido' => (float) $operacion->total_recibido,
                'estado' => $operacion->estado,
                'estado_texto' => match ($operacion->estado) {
                    OperacionPago::ESTADO_CONFIRMADA => 'Confirmado',
                    OperacionPago::ESTADO_ANULADA => 'Anulado',
                    OperacionPago::ESTADO_ANULADA_PARCIALMENTE => 'Anulado parcialmente',
                    default => ucfirst($operacion->estado),
                },
            ];
        })->values()->all();
    }
}