<?php

namespace App\Services\Financiero\Pagos\Bancos;

use App\Models\HistorialOperacionBancaria;
use App\Models\OperacionPago;
use App\Models\PagoBancario;
use App\Services\Financiero\Pagos\AnularOperacionPagoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevertirImportacionBancoService
{
    public function __construct(
        protected AnularOperacionPagoService $anulador,
    ) {
    }

    public function revertir(
        int $historialId,
        int $sedeId,
        int $periodoLectivoId,
        int $reversadoPor,
        string $motivo,
    ): array {
        return app(
            BloqueoImportacionBancoService::class
        )->ejecutar(
            sedeId: $sedeId,
            accion: fn () => $this->ejecutarReversion(
                historialId: $historialId,
                sedeId: $sedeId,
                periodoLectivoId: $periodoLectivoId,
                reversadoPor: $reversadoPor,
                motivo: $motivo,
            )
        );
    }

    protected function ejecutarReversion(
        int $historialId,
        int $sedeId,
        int $periodoLectivoId,
        int $reversadoPor,
        string $motivo,
    ): array {
        $motivo = trim($motivo);

        if (
            $historialId <= 0
            || $sedeId <= 0
            || $periodoLectivoId <= 0
            || $reversadoPor <= 0
            || $motivo === ''
        ) {
            throw ValidationException::withMessages([
                'reversion' =>
                    'Los datos de la reversión no son válidos.',
            ]);
        }

        return DB::transaction(function () use (
            $historialId,
            $sedeId,
            $periodoLectivoId,
            $reversadoPor,
            $motivo,
        ) {
            /*
            |--------------------------------------------------------------------------
            | Bloquear y validar historial
            |--------------------------------------------------------------------------
            */

            $historial = HistorialOperacionBancaria::query()
                ->whereKey($historialId)
                ->where('sede_id', $sedeId)
                ->where('periodo_lectivo_id', $periodoLectivoId)
                ->where(
                    'tipo_operacion',
                    HistorialOperacionBancaria::IMPORTACION
                )
                ->lockForUpdate()
                ->first();

            if (! $historial) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'No se encontró la importación bancaria '
                        . 'en la sede y periodo seleccionados.',
                ]);
            }

            if (
                ! in_array(
                    $historial->estado,
                    [
                        HistorialOperacionBancaria::ESTADO_COMPLETADA,
                        HistorialOperacionBancaria::ESTADO_INTERRUMPIDA,
                    ],
                    true
                )
                || $historial->reversado_en !== null
            ) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'La importación no se encuentra '
                        . 'en un estado que permita reversarla.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Obtener pagos vinculados a la importación
            |--------------------------------------------------------------------------
            */

            $pagos = PagoBancario::query()
                ->where(
                    'historial_operacion_bancaria_id',
                    $historial->id
                )
                ->orderByDesc('id')
                ->get();

            if (
                $pagos->isEmpty()
                || $pagos->count() !==
                    (int) $historial->cantidad_registros
                || $historial->total_importado === null
            ) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'Los pagos vinculados no coinciden '
                        . 'con el historial de la importación.',
                ]);
            }

            $totalCentavos = $pagos->sum(
                fn (PagoBancario $pago) =>
                    $this->centavos($pago->total)
            );

            if (
                $totalCentavos !==
                $this->centavos($historial->total_importado)
            ) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'El total de los pagos no coincide '
                        . 'con el total original de la importación.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Validar operaciones financieras
            |--------------------------------------------------------------------------
            */

            $operaciones = OperacionPago::query()
                ->whereIn(
                    'id',
                    $pagos->pluck('operacion_pago_id')
                )
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $pagos = PagoBancario::query()
                ->where(
                    'historial_operacion_bancaria_id',
                    $historial->id
                )
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            foreach ($pagos as $pago) {
                $operacion = $operaciones->get(
                    $pago->operacion_pago_id
                );

                if (
                    ! $operacion
                    || (int) $operacion->sede_id !== $sedeId
                    || (int) $operacion->periodo_lectivo_id
                        !== $periodoLectivoId
                    || (int) $operacion->student_id <= 0
                    || $pago->reversado_en !== null
                    || $operacion->estado !==
                        OperacionPago::ESTADO_CONFIRMADA
                    || $this->centavos($operacion->total_recibido)
                        !== $this->centavos($pago->total)
                ) {
                    throw ValidationException::withMessages([
                        'reversion' =>
                            'El pago bancario NoPago '
                            . $pago->no_pago
                            . ' presenta inconsistencias '
                            . 'o fue anulado previamente.',
                    ]);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Bloquear estudiantes involucrados
            |--------------------------------------------------------------------------
            */

            $estudiantesIds = $operaciones
                ->pluck('student_id')
                ->unique()
                ->sort()
                ->values();

            $estudiantes = DB::table('students')
                ->whereIn('id', $estudiantesIds)
                ->where('sede_id', $sedeId)
                ->where('periodo_lectivo_id', $periodoLectivoId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $estudiantes->count() !==
                $estudiantesIds->count()
            ) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'Existen estudiantes inconsistentes '
                        . 'en la importación bancaria.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Reversar operaciones en orden inverso
            |--------------------------------------------------------------------------
            */

            $fechaReversion = now();

            $cantidadRecibos = 0;

            foreach ($pagos as $pago) {
                $operacion = $operaciones->get(
                    $pago->operacion_pago_id
                );

                $trazabilidad = $this->validarOrdenesDigitales(
                    $pago,
                    $operacion
                );

                $resultado = $this->anulador->anular(
                    operacionPagoId: $operacion->id,
                    studentId: $operacion->student_id,
                    sedeId: $sedeId,
                    periodoLectivoId: $periodoLectivoId,
                    anuladoPor: $reversadoPor,
                    motivo: 'Reversión de importación bancaria #'
                        . $historial->id
                        . ': '
                        . $motivo,
                );

                $this->restaurarOrdenesDigitales(
                    $trazabilidad
                );

                $cantidadRecibos +=
                    $resultado['cantidad_recibos_anulados'];
            }

            /*
            |--------------------------------------------------------------------------
            | Liberar números NoPago
            |--------------------------------------------------------------------------
            */

            foreach ($pagos as $pago) {
                $pago->update([
                    'reversado_en' => $fechaReversion,
                    'reversado_por' => $reversadoPor,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Registrar reversión del historial
            |--------------------------------------------------------------------------
            */

            $historial->update([
                'estado' =>
                    HistorialOperacionBancaria::ESTADO_REVERSADA,

                'reversado_en' => $fechaReversion,

                'reversado_por' => $reversadoPor,

                'motivo_reversion' => $motivo,
            ]);

            return [
                'historial_id' => $historial->id,

                'cantidad_pagos_reversados' =>
                    $pagos->count(),

                'cantidad_recibos_anulados' =>
                    $cantidadRecibos,

                'total_reversado' =>
                    $historial->total_importado,

                'reversado_por' => $reversadoPor,

                'reversado_en' => $fechaReversion,

                'motivo_reversion' => $motivo,
            ];
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar trazabilidad de órdenes digitales
    |--------------------------------------------------------------------------
    */

    protected function validarOrdenesDigitales(
        PagoBancario $pago,
        OperacionPago $operacion
    ): array {
        $registros = DB::table(
            'pagos_bancarios_ordenes_trazabilidad'
        )
            ->where('pago_bancario_id', $pago->id)
            ->orderBy('orden_pago_id')
            ->lockForUpdate()
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Verificar cobertura de la trazabilidad
        |--------------------------------------------------------------------------
        */

        $ordenesVinculadas = DB::table(
            'ordenes_pago_detalles as d'
        )
            ->join(
                'aplicaciones_pago as a',
                'a.id',
                '=',
                'd.aplicacion_pago_id'
            )
            ->join(
                'recibos_pago as r',
                'r.id',
                '=',
                'a.recibo_pago_id'
            )
            ->where(
                'r.operacion_pago_id',
                $operacion->id
            )
            ->select('d.orden_pago_id')
            ->distinct()
            ->pluck('d.orden_pago_id');

        $ordenesSinTrazabilidad = $ordenesVinculadas
            ->diff(
                $registros->pluck('orden_pago_id')
            );

        if ($ordenesSinTrazabilidad->isNotEmpty()) {
            throw ValidationException::withMessages([
                'reversion' =>
                    'El pago bancario NoPago '
                    . $pago->no_pago
                    . ' tiene órdenes digitales '
                    . 'sin trazabilidad suficiente '
                    . 'para realizar una reversión segura.',
            ]);
        }

        $restauraciones = [];

        foreach ($registros as $registro) {
            $anterior = json_decode(
                $registro->estado_anterior,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $posterior = json_decode(
                $registro->estado_posterior,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $ordenActual = DB::table('ordenes_pago')
                ->where('id', $registro->orden_pago_id)
                ->lockForUpdate()
                ->first();

            $detallesActuales = DB::table(
                'ordenes_pago_detalles'
            )
                ->where(
                    'orden_pago_id',
                    $registro->orden_pago_id
                )
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->map(fn ($detalle) => (array) $detalle)
                ->all();

            /*
            |--------------------------------------------------------------------------
            | Detectar modificaciones posteriores
            |--------------------------------------------------------------------------
            */

            $ordenPosterior = $posterior['orden'] + [
                'cancelada_en' => null,
                'cancelada_por_user_id' => null,
                'origen_cancelacion' => null,
            ];

            if (
                ! $ordenActual
                || (array) $ordenActual != $ordenPosterior
                || $detallesActuales != $posterior['detalles']
            ) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'La orden digital #'
                        . $registro->orden_pago_id
                        . ' presenta modificaciones posteriores '
                        . 'a la importación bancaria.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Proteger órdenes con procesamiento externo
            |--------------------------------------------------------------------------
            */

            $ordenAnterior = $anterior['orden'];

            if (
                $ordenAnterior['estado'] !== 'pendiente'
                || $ordenAnterior['metodo_pago'] !== 'pse'
                || $ordenAnterior['proveedor'] !== null
                || $ordenAnterior['referencia_proveedor'] !== null
                || $ordenAnterior['transaccion_proveedor'] !== null
                || $ordenAnterior['respuesta_proveedor'] !== null
                || $ordenAnterior['iniciada_en'] !== null
                || $ordenAnterior['confirmada_en'] !== null
                || $ordenAnterior['rechazada_en'] !== null
                || (
                    $ordenAnterior['expira_en'] !== null
                    && \Carbon\Carbon::parse(
                        $ordenAnterior['expira_en']
                    )->lte(now())
                )
            ) {
                throw ValidationException::withMessages([
                    'reversion' =>
                        'La orden digital #'
                        . $registro->orden_pago_id
                        . ' no puede restaurarse automáticamente '
                        . 'por su estado o información del proveedor.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Identificar exclusivamente los detalles modificados
            |--------------------------------------------------------------------------
            */

            $detallesPosteriores = collect(
                $posterior['detalles']
            )->keyBy('id');

            $detallesRestaurar = [];

            foreach ($anterior['detalles'] as $detalle) {
                $detallePosterior = $detallesPosteriores->get(
                    $detalle['id']
                );

                if (! $detallePosterior) {
                    throw ValidationException::withMessages([
                        'reversion' =>
                            'La trazabilidad de la orden digital '
                            . 'se encuentra incompleta.',
                    ]);
                }

                if ($detalle == $detallePosterior) {
                    continue;
                }

                if (
                    (int) $detalle['student_id']
                        !== (int) $operacion->student_id
                    || (int) $detalle['sede_id']
                        !== (int) $operacion->sede_id
                    || (int) $detalle['periodo_lectivo_id']
                        !== (int) $operacion->periodo_lectivo_id
                    || $detalle['estado'] !== 'pendiente'
                ) {
                    throw ValidationException::withMessages([
                        'reversion' =>
                            'La orden contiene modificaciones '
                            . 'que no corresponden al estudiante '
                            . 'de la operación bancaria.',
                    ]);
                }

                $detallesRestaurar[] = $detalle;
            }

            /*
            * Impedir que la restauración genere obligaciones
            * vinculadas simultáneamente a dos órdenes activas.
            */
            $movimientosRestaurar = collect($anterior['detalles'])
                ->where('estado', 'pendiente')
                ->pluck('movimiento_cartera_estudiante_id')
                ->unique()
                ->sort()
                ->values();

            if ($movimientosRestaurar->isNotEmpty()) {
                \App\Models\MovimientoCarteraEstudiante::query()
                    ->whereIn('id', $movimientosRestaurar)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                $conflicto = DB::table('ordenes_pago_detalles as d')
                    ->join(
                        'ordenes_pago as o',
                        'o.id',
                        '=',
                        'd.orden_pago_id'
                    )
                    ->join(
                        'students as e',
                        'e.id',
                        '=',
                        'd.student_id'
                    )
                    ->whereIn(
                        'd.movimiento_cartera_estudiante_id',
                        $movimientosRestaurar
                    )
                    ->where('o.id', '!=', $registro->orden_pago_id)
                    ->whereIn('o.estado', ['pendiente', 'procesando'])
                    ->where('d.estado', 'pendiente')
                    ->orderBy('o.id')
                    ->lockForUpdate()
                    ->first([
                        'o.referencia',
                        'o.total',
                        'e.primer_nombre',
                        'e.segundo_nombre',
                        'e.primer_apellido',
                        'e.segundo_apellido',
                    ]);

                if ($conflicto) {
                    $nombreEstudiante = trim(implode(' ', array_filter([
                        $conflicto->primer_nombre,
                        $conflicto->segundo_nombre,
                        $conflicto->primer_apellido,
                        $conflicto->segundo_apellido,
                    ])));

                    throw ValidationException::withMessages([
                        'reversion' =>
                            'No es posible reversar la importación bancaria. '
                            . 'Existen obligaciones vinculadas a otra orden de pago activa. '
                            . 'Estudiante: ' . $nombreEstudiante . '. '
                            . 'Orden que genera el conflicto: '
                            . $conflicto->referencia . '. '
                            . 'Valor: $'
                            . number_format((float) $conflicto->total, 0, ',', '.')
                            . '. Verifique el estado de la orden antes de continuar.',
                    ]);
                }
            }

            $restauraciones[] = [
                'orden' => $ordenAnterior,
                'detalles' => $detallesRestaurar,
            ];
        }

        return $restauraciones;
    }

    /*
    |--------------------------------------------------------------------------
    | Restaurar órdenes digitales
    |--------------------------------------------------------------------------
    */

    protected function restaurarOrdenesDigitales(
        array $restauraciones
    ): void {
        foreach ($restauraciones as $restauracion) {
            $orden = $restauracion['orden'];

            foreach ($restauracion['detalles'] as $detalle) {
                DB::table('ordenes_pago_detalles')
                    ->where('id', $detalle['id'])
                    ->where('orden_pago_id', $orden['id'])
                    ->update([
                        'estado' =>
                            $detalle['estado'],

                        'aplicacion_pago_id' =>
                            $detalle['aplicacion_pago_id'],

                        'updated_at' =>
                            $detalle['updated_at'],
                    ]);
            }

            DB::table('ordenes_pago')
                ->where('id', $orden['id'])
                ->update([
                    'estado' =>
                        $orden['estado'],

                    'confirmada_en' =>
                        $orden['confirmada_en'],

                    'updated_at' =>
                        $orden['updated_at'],
                ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Convertir valores monetarios a centavos
    |--------------------------------------------------------------------------
    */

    protected function centavos($valor): int
    {
        return (int) round((float) $valor * 100);
    }
}