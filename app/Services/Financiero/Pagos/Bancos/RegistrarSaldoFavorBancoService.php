<?php

namespace App\Services\Financiero\Pagos\Bancos;

use App\Models\ReciboPago;
use App\Models\ReciboFormaPago;
use App\Services\Financiero\Pagos\CrearOperacionPagoService;
use App\Services\Financiero\Pagos\GenerarConsecutivoReciboService;
use App\Services\Financiero\Pagos\SaldoFavorService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class RegistrarSaldoFavorBancoService
{
    public function __construct(
        protected GenerarConsecutivoReciboService $consecutivoService,
        protected CrearOperacionPagoService $crearOperacionService,
        protected SaldoFavorService $saldoFavorService,
    ) {
    }

    public function registrar(
        int $sedeId,
        int $periodoLectivoId,
        int $studentId,
        int $formaPagoId,
        float $valor,
        string $recibidoDe,
        int $registradoPor,
        Carbon $fechaPago,
        string $noPago,
        Carbon $fechaBancaria,
    ): array {
        $valor = round($valor, 2);

        if (
            $sedeId <= 0
            || $periodoLectivoId <= 0
            || $studentId <= 0
            || $formaPagoId <= 0
            || $registradoPor <= 0
            || ! is_finite($valor)
            || $valor <= 0
            || trim($recibidoDe) === ''
            || trim($noPago) === ''
        ) {
            throw new DomainException(
                'Datos inválidos para registrar el saldo a favor bancario.'
            );
        }

        return DB::transaction(function () use (
            $sedeId,
            $periodoLectivoId,
            $studentId,
            $formaPagoId,
            $valor,
            $recibidoDe,
            $registradoPor,
            $fechaPago,
            $noPago,
            $fechaBancaria,
        ) {
            /*
            |--------------------------------------------------------------------------
            | Generar consecutivo del recibo
            |--------------------------------------------------------------------------
            */

            $numeroRecibo = $this->consecutivoService->generar(
                sedeId: $sedeId,
                anio: (int) $fechaPago->year,
            );

            /*
            |--------------------------------------------------------------------------
            | Crear operación financiera
            |--------------------------------------------------------------------------
            */

            $operacion = $this->crearOperacionService->crear(
                sedeId: $sedeId,
                periodoLectivoId: $periodoLectivoId,
                studentId: $studentId,
                recibidoDe: $recibidoDe,
                subtotal: $valor,
                totalDescuentos: 0,
                totalRecibido: $valor,
                registradoPor: $registradoPor,
                registradoEn: $fechaPago,
            );

            /*
            |--------------------------------------------------------------------------
            | Crear recibo sin obligación asociada
            |--------------------------------------------------------------------------
            */

            $recibo = ReciboPago::create([
                'operacion_pago_id' => $operacion->id,
                'sede_id' => $sedeId,
                'periodo_lectivo_id' => $periodoLectivoId,
                'student_id' => $studentId,
                'concepto_cobro_id' => null,
                'numero_recibo' => $numeroRecibo,
                'anio' => (int) $fechaPago->year,
                'tipo_registro' => ReciboPago::TIPO_SALDO_FAVOR,
                'mes' => null,
                'mes_numero' => null,
                'valor_ordinario' => 0,
                'tipo_limite_extemporaneo_id' => null,
                'valor_vigente' => 0,
                'penalizacion' => 0,
                'descuento' => 0,
                'valor_recibido' => $valor,
                'valor_aplicado' => 0,
                'saldo_favor_generado' => $valor,
                'recibido_de' => trim($recibidoDe),
                'detalle' => 'Saldo a favor por pago bancario '
                    . $noPago,
                'estado' => ReciboPago::ESTADO_CONFIRMADO,
                'recibido_por' => $registradoPor,
                'fecha_pago' => $fechaPago,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Registrar forma de pago
            |--------------------------------------------------------------------------
            */

            ReciboFormaPago::create([
                'recibo_pago_id' => $recibo->id,
                'forma_pago_id' => $formaPagoId,
                'valor' => $valor,
                'numero_referencia' => $noPago,
                'fecha_consignacion' => $fechaBancaria->toDateString(),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Generar saldo a favor general
            |--------------------------------------------------------------------------
            */

            $this->saldoFavorService->generar(
                recibo: $recibo,
                sedeId: $sedeId,
                periodoLectivoId: $periodoLectivoId,
                studentId: $studentId,
                valor: $valor,
                registradoPor: $registradoPor,
                detalle: 'Saldo a favor generado por pago bancario '
                    . $noPago,
            );

            $recibo = $recibo->fresh([
                'formasPago',
                'aplicaciones',
                'movimientosSaldoFavor',
            ]);

            return [
                'operacion' => $operacion->fresh(['recibos']),
                'operacion_id' => $operacion->id,
                'numero_recibo' => $numeroRecibo,
                'anio' => (int) $fechaPago->year,
                'fecha_pago' => $fechaPago,
                'cantidad_lineas' => 1,
                'subtotal' => $valor,
                'total_descuentos' => 0,
                'total_recibido' => $valor,
                'total_aplicado' => 0,
                'saldo_favor_generado' => $valor,
                'recibos' => [$recibo],
            ];
        });
    }
}