<?php

namespace App\Services\Financiero\Pagos;

use App\Models\AsignacionConcepto;
use App\Models\MovimientoCarteraEstudiante;
use App\Models\ReciboPago;
use App\Models\PeriodoLectivo;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class CalcularValorVigenteObligacionService
{
    public function calcular(
        MovimientoCarteraEstudiante $movimiento,
        CarbonInterface|string|null $fechaCorte = null,
    ): array {
        $fechaConsulta = $fechaCorte
            ? Carbon::parse($fechaCorte)->endOfDay()
            : now()->endOfDay();

        /*
        |--------------------------------------------------------------------------
        | Valor original de la causación
        |--------------------------------------------------------------------------
        |
        | movimiento->valor ya contiene el valor definitivo inicial:
        | - tarifa ordinaria, o
        | - valor personalizado del estudiante.
        |
        | Nunca modificamos este valor histórico.
        */
        $valorOriginal = round(
            (float) $movimiento->valor,
            2
        );

        $valorVigente = $valorOriginal;
        $vencimientoAplicado = null;

        /*
        |--------------------------------------------------------------------------
        | Pagos que siguen siendo válidos
        |--------------------------------------------------------------------------
        |
        | Una aplicación cuyo recibo fue anulado deja de descontar cartera.
        */
        $aplicacionesConfirmadas = $movimiento
            ->aplicacionesPago
            ->filter(function ($aplicacion) use ($fechaConsulta) {
                $recibo = $aplicacion->reciboPago;

                if (
                    ! $recibo
                    || (
                        $recibo->estado !== ReciboPago::ESTADO_CONFIRMADO
                        && ! (
                            $recibo->estado === ReciboPago::ESTADO_ANULADO
                            && $recibo->anulado_en
                            && Carbon::parse($recibo->anulado_en)->gt($fechaConsulta)
                        )
                    )
                ) {
                    return false;
                }

                $fechaPago = $recibo->fecha_pago
                    ?? $aplicacion->created_at;

                if (! $fechaPago) {
                    return false;
                }

                /*
                * Para una consulta histórica solo cuentan los pagos
                * realizados hasta la fecha de corte.
                */
                return Carbon::parse($fechaPago)
                    ->lte($fechaConsulta);
            })
            ->sortBy(function ($aplicacion) {
                return $aplicacion->reciboPago?->fecha_pago
                    ?? $aplicacion->created_at;
            })
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Buscar la asignación correspondiente
        |--------------------------------------------------------------------------
        |
        | El movimiento no conserva asignacion_concepto_id, por lo que se
        | localiza usando el contexto académico que sí quedó almacenado:
        |
        | sede + periodo lectivo + grado + concepto.
        */
        $asignacion = AsignacionConcepto::query()
            ->with([
                'vencimientos.tipoLimiteExtemporaneo',
            ])
            ->where('sede_id', $movimiento->sede_id)
            ->where(
                'periodo_lectivo_id',
                $movimiento->periodo_lectivo_id
            )
            ->whereIn('grado', [$movimiento->grado, 'todos'])
            ->orderByRaw('CASE WHEN grado = ? THEN 0 ELSE 1 END', [$movimiento->grado])
            ->orderBy('id')
            ->where(
                'concepto_cobro_id',
                $movimiento->concepto_cobro_id
            )
            ->where('activo', true)
            ->first();


        // Mes correspondiente a la obligación causada.
        $mesObligacion = (int) ($movimiento->mes_numero ?? 0);

        // Año académico del periodo lectivo de la obligación.
        $anioObligacion = PeriodoLectivo::query()
            ->whereKey($movimiento->periodo_lectivo_id)
            ->value('nombre');

        // Correspondencia entre número y nombre del mes.
        $meses = [
            1 => 'ENERO',
            2 => 'FEBRERO',
            3 => 'MARZO',
            4 => 'ABRIL',
            5 => 'MAYO',
            6 => 'JUNIO',
            7 => 'JULIO',
            8 => 'AGOSTO',
            9 => 'SEPTIEMBRE',
            10 => 'OCTUBRE',
            11 => 'NOVIEMBRE',
            12 => 'DICIEMBRE',
        ];

        $nombreMesObligacion = $meses[$mesObligacion] ?? null;
        /*
        |--------------------------------------------------------------------------
        | Aplicar tarifas configuradas por fecha
        |--------------------------------------------------------------------------
        |
        | No dependemos de nombres como:
        | - 30 días
        | - 60 días
        | - 90 días
        |
        | Tampoco asumimos una cantidad fija de límites.
        |
        | La tarifa empieza a aplicar después de la fecha de vencimiento.
        | Ejemplo: vencimiento 28/02 → nuevo valor desde el 01/03.
        */
        if ($asignacion) {
            $vencimientos = $asignacion->vencimientos
                ->filter(function ($vencimiento) use ($fechaConsulta, $nombreMesObligacion, $anioObligacion, $meses) {
                    $mes = mb_strtoupper(trim((string) $vencimiento->mes));

                    if (! in_array($mes, $meses, true)
                        || $vencimiento->anio === null
                        || (string) $vencimiento->anio !== (string) $anioObligacion
                        || ($nombreMesObligacion !== null && $mes !== $nombreMesObligacion)) {
                        return false;
                    }

                    return $vencimiento->fecha_vencimiento
                        && $vencimiento->valor !== null
                        && (float) $vencimiento->valor >= 0
                        && $fechaConsulta->isAfter($vencimiento->fecha_vencimiento->copy()->endOfDay());
                })
                ->sortBy([
                    ['fecha_vencimiento', 'asc'],
                    ['id', 'asc'],
                ])
                ->values();

            foreach ($vencimientos as $vencimiento) {
                $fechaLimite = $vencimiento->fecha_vencimiento->copy()->endOfDay();
                $pagadoHastaElLimite = round(
                    (float) $aplicacionesConfirmadas
                        ->filter(function ($aplicacion) use ($fechaLimite) {
                            $fechaPago = $aplicacion->reciboPago?->fecha_pago
                                ?? $aplicacion->created_at;

                            return $fechaPago && Carbon::parse($fechaPago)->lte($fechaLimite);
                        })
                        ->sum(fn ($aplicacion) => (float) $aplicacion->valor_aplicado),
                    2
                );

                // El primer abono confirmado congela la tarifa que estaba vigente
                // cuando se realizó. Los límites posteriores no la incrementan.
                // Los pagos anulados no cuentan (ya fueron filtrados arriba).
                if ($pagadoHastaElLimite > 0) {
                    break;
                }

                // El valor configurado reemplaza la tarifa anterior.
                // El valor original de la causación no se modifica.
                $valorVigente = round((float) $vencimiento->valor, 2);
                $vencimientoAplicado = $vencimiento;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Total actualmente aplicado
        |--------------------------------------------------------------------------
        */
        $valorAplicado = round(
            (float) $aplicacionesConfirmadas->sum(
                fn ($aplicacion) =>
                    (float) $aplicacion->valor_aplicado
            ),
            2
        );

        $saldoPendiente = max(
            0,
            round(
                $valorVigente - $valorAplicado,
                2
            )
        );

        return [
            'valor_original' =>
                $valorOriginal,

            'valor_vigente' =>
                $valorVigente,

            'valor_aplicado' =>
                $valorAplicado,

            'saldo_pendiente' =>
                $saldoPendiente,

            

            'tiene_tarifa_extemporanea' =>
                $vencimientoAplicado !== null,

            'asignacion_concepto_id' =>
                $asignacion?->id,

            'vencimiento_aplicado_id' =>
                $vencimientoAplicado?->id,

            'tipo_limite_extemporaneo_id' =>
                $vencimientoAplicado
                    ?->tipo_limite_extemporaneo_id,

            'tipo_limite_texto' =>
                $vencimientoAplicado
                    ?->tipoLimiteExtemporaneo
                    ?->nombre
                ?? null,

            'fecha_vencimiento_aplicada' =>
                $vencimientoAplicado
                    ?->fecha_vencimiento
                    ?->format('Y-m-d'),

            'fecha_corte' =>
                $fechaConsulta->format('Y-m-d'),

            'aumento_extemporaneo' =>
            max(
                0,
                round(
                    $valorVigente - $valorOriginal,
                    2
                )
            ),


        ];
    }
}