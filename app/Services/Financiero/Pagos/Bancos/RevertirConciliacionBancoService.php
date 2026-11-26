<?php

namespace App\Services\Financiero\Pagos\Bancos;

use App\Models\OperacionPago;
use App\Models\PagoBancario;
use Illuminate\Support\Facades\DB;

class RevertirConciliacionBancoService
{
    public function revertir(OperacionPago $operacion): void
    {
        /*
        |--------------------------------------------------------------------------
        | Verificar si corresponde a un pago bancario
        |--------------------------------------------------------------------------
        */

        $pagoBancario = PagoBancario::query()
            ->where('operacion_pago_id', $operacion->id)
            ->lockForUpdate()
            ->first();

        if (! $pagoBancario) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar aplicaciones de la operación anulada
        |--------------------------------------------------------------------------
        */

        $aplicacionesIds = DB::table('aplicaciones_pago as a')
            ->join(
                'recibos_pago as r',
                'r.id',
                '=',
                'a.recibo_pago_id'
            )
            ->where('r.operacion_pago_id', $operacion->id)
            ->pluck('a.id');

        if ($aplicacionesIds->isEmpty()) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar detalles digitales afectados
        |--------------------------------------------------------------------------
        */

        $detalles = DB::table('ordenes_pago_detalles')
            ->whereIn('aplicacion_pago_id', $aplicacionesIds)
            ->where('student_id', $operacion->student_id)
            ->where('sede_id', $operacion->sede_id)
            ->where(
                'periodo_lectivo_id',
                $operacion->periodo_lectivo_id
            )
            ->whereIn('estado', [
                'confirmado',
                'parcial',
            ])
            ->lockForUpdate()
            ->get();

        if ($detalles->isEmpty()) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Anular detalles conservando su trazabilidad
        |--------------------------------------------------------------------------
        */

        DB::table('ordenes_pago_detalles')
            ->whereIn('id', $detalles->pluck('id'))
            ->update([
                'estado' => 'anulado',
                'updated_at' => now(),
            ]);

        /*
        |--------------------------------------------------------------------------
        | Actualizar encabezados de las órdenes afectadas
        |--------------------------------------------------------------------------
        */

        $ordenesIds = $detalles
            ->pluck('orden_pago_id')
            ->unique()
            ->sort()
            ->values();

        foreach ($ordenesIds as $ordenId) {
            $orden = DB::table('ordenes_pago')
                ->where('id', $ordenId)
                ->lockForUpdate()
                ->first();

            if (! $orden) {
                continue;
            }

            $estados = DB::table('ordenes_pago_detalles')
                ->where('orden_pago_id', $ordenId)
                ->lockForUpdate()
                ->pluck('estado');

            /*
             * Si existen detalles pendientes de otros estudiantes,
             * conservar el estado activo de la orden.
             */

            if ($estados->contains('pendiente')) {
                continue;
            }

            /*
             * Si quedan pagos válidos, conservar la orden parcial.
             * De lo contrario, marcarla como anulada.
             */

            $tienePagosValidos = $estados->contains(
                fn ($estado) => in_array(
                    $estado,
                    ['confirmado', 'parcial'],
                    true
                )
            );

            DB::table('ordenes_pago')
                ->where('id', $ordenId)
                ->update([
                    'estado' => $tienePagosValidos
                        ? 'parcial'
                        : 'anulada',

                    'updated_at' => now(),
                ]);
        }
    }
}