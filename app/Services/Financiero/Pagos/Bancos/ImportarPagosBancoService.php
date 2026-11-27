<?php

namespace App\Services\Financiero\Pagos\Bancos;

use App\Models\PagoBancario;
use DomainException;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImportarPagosBancoService
{
    public function __construct(
        protected ConciliarPagoBancoService $conciliador,
    ) {
    }

    public function importar(
        array $registros,
        int $registradoPor,
        int $sedeId,
        int $periodoLectivoId
    ): array {
        if ($registradoPor <= 0) {
            throw new DomainException(
                'No se pudo identificar el usuario responsable.'
            );
        }

        $resultado = [
            'cantidad_registros' => count($registros),
            'procesados' => 0,
            'duplicados' => 0,
            'omitidos' => 0,
            'total_recibido' => 0,
            'total_aplicado' => 0,
            'saldo_favor_generado' => 0,
            'pagos' => [],
            'inconsistencias' => [],
        ];

        /*
        |--------------------------------------------------------------------------
        | Procesar cronológicamente los pagos bancarios
        |--------------------------------------------------------------------------
        */

        $registros = collect($registros)
            ->sortBy([
                ['fecha', 'asc'],
                ['fila', 'asc'],
            ])
            ->values();

        foreach ($registros as $registro) {
            $noPago = trim(
                (string) ($registro['no_pago'] ?? '')
            );

            $fila = $registro['fila'] ?? null;

            try {
                /*
                |--------------------------------------------------------------------------
                | Verificar duplicados
                |--------------------------------------------------------------------------
                */

                if (
                    PagoBancario::query()
                        ->where('no_pago', $noPago)
                        ->exists()
                ) {
                    $resultado['duplicados']++;

                    $resultado['inconsistencias'][] = [
                        'fila' => $fila,
                        'no_pago' => $noPago,
                        'tipo' => 'duplicado',
                        'motivo' =>
                            'El NoPago ya fue importado anteriormente.',
                    ];

                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Conciliar individualmente
                |--------------------------------------------------------------------------
                */

                $pago = $this->conciliador->conciliar(
                    registro: $registro,
                    registradoPor: $registradoPor,
                    sedeId: $sedeId,
                    periodoLectivoId: $periodoLectivoId,
                );

                $resultado['procesados']++;

                $resultado['total_recibido'] +=
                    $pago['total_recibido'];

                $resultado['total_aplicado'] +=
                    $pago['total_aplicado'];

                $resultado['saldo_favor_generado'] +=
                    $pago['saldo_favor_generado'];

                $resultado['pagos'][] = array_merge(
                    $pago,
                    ['fila' => $fila]
                );

            } catch (DomainException | ValidationException $e) {
                /*
                |--------------------------------------------------------------------------
                | Inconsistencias de negocio
                |--------------------------------------------------------------------------
                */

                if (
                    PagoBancario::query()
                        ->where('no_pago', $noPago)
                        ->exists()
                ) {
                    $resultado['duplicados']++;
                    $tipo = 'duplicado';
                    $motivo =
                        'El NoPago ya fue importado anteriormente.';
                } else {
                    $resultado['omitidos']++;
                    $tipo = 'inconsistencia';

                    $motivo = $e instanceof ValidationException
                        ? collect($e->errors())
                            ->flatten()
                            ->implode(' ')
                        : $e->getMessage();
                }

                $resultado['inconsistencias'][] = [
                    'fila' => $fila,
                    'no_pago' => $noPago,
                    'tipo' => $tipo,
                    'motivo' => $motivo,
                ];

            } catch (Throwable $e) {
                /*
                |--------------------------------------------------------------------------
                | Errores inesperados
                |--------------------------------------------------------------------------
                */

                report($e);

                $resultado['omitidos']++;

                $resultado['inconsistencias'][] = [
                    'fila' => $fila,
                    'no_pago' => $noPago,
                    'tipo' => 'error',
                    'motivo' =>
                        'No fue posible registrar el pago. '
                        . 'Consulte el registro de errores del sistema.',
                ];
            }
        }

        $resultado['total_recibido'] = round(
            $resultado['total_recibido'],
            2
        );

        $resultado['total_aplicado'] = round(
            $resultado['total_aplicado'],
            2
        );

        $resultado['saldo_favor_generado'] = round(
            $resultado['saldo_favor_generado'],
            2
        );

        return $resultado;
    }
}