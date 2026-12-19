<?php

namespace App\Services\Pagos;

use App\Models\MovimientoCarteraEstudiante;
use App\Models\OrdenPago;
use App\Services\Financiero\Pagos\CalcularValorVigenteObligacionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrdenPagoService
{
    public function __construct(
        protected CalcularValorVigenteObligacionService $calculador,
        protected ZonaPagosService $zonaPagosService,
    ) {
    }
    /**
     * Reserva de forma segura el siguiente consecutivo del año
     * y construye la referencia visible de la orden.
     *
     * Ejemplo:
     * 2026-00000001235
     */
    protected function generarReferencia(?int $anio = null): array
    {
        $anio ??= now()->year;

        /*
         * insertOrIgnore evita el problema de dos solicitudes simultáneas
         * intentando crear por primera vez el consecutivo del mismo año.
         */
        DB::table('consecutivos_ordenes_pago')->insertOrIgnore([
            'anio' => $anio,
            'ultimo_numero' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registro = DB::table('consecutivos_ordenes_pago')
            ->where('anio', $anio)
            ->lockForUpdate()
            ->first();

        $siguiente = ((int) $registro->ultimo_numero) + 1;

        DB::table('consecutivos_ordenes_pago')
            ->where('anio', $anio)
            ->update([
                'ultimo_numero' => $siguiente,
                'updated_at' => now(),
            ]);

        return [
            'anio' => $anio,
            'consecutivo' => $siguiente,
            'referencia' => sprintf(
                '%d-%011d',
                $anio,
                $siguiente
            ),
        ];
    }

    /**
     * Crea una orden completa con una o varias obligaciones.
     *
     * IMPORTANTE:
     * - NO aplica pagos.
     * - NO crea recibos.
     * - NO modifica movimientos de cartera.
     * - NO marca ninguna obligación como pagada.
     */
    public function crearOrden(array $datos): OrdenPago
    {
        return DB::transaction(function () use ($datos) {
            $userId = (int) ($datos['user_id'] ?? 0);

            $movimientoIds = collect(
                $datos['movimiento_ids'] ?? []
            )
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->values();

            if (!$userId) {
                throw ValidationException::withMessages([
                    'user_id' => 'No se pudo identificar la cuenta familiar.',
                ]);
            }

            if ($movimientoIds->isEmpty()) {
                throw ValidationException::withMessages([
                    'obligaciones' => 'Debe seleccionar al menos una obligación.',
                ]);
            }

            $estudiantesVisibles = $this->zonaPagosService
                ->obtenerEstudiantesVisibles($userId)
                ->keyBy('id');

            if ($estudiantesVisibles->isEmpty()) {
                throw ValidationException::withMessages([
                    'estudiantes' =>
                        'La cuenta familiar no tiene estudiantes habilitados para realizar pagos.',
                ]);
            }

            /*
             * Bloqueamos los movimientos seleccionados mientras se construye
             * la orden para trabajar sobre una fotografía consistente.
             */
            $movimientos = MovimientoCarteraEstudiante::query()
                ->with([
                    'conceptoCobro',
                    'aplicacionesPago.reciboPago',
                ])
                ->whereIn('id', $movimientoIds)
                ->lockForUpdate()
                ->get();

            if ($movimientos->count() !== $movimientoIds->count()) {
                throw ValidationException::withMessages([
                    'obligaciones' => 'Una o más obligaciones seleccionadas no existen.',
                ]);
            }

            $detallesPreparados = [];
            $totalCentavos = 0;

            foreach ($movimientos as $movimiento) {
                $estudiante = $estudiantesVisibles->get(
                    (int) $movimiento->student_id
                );

                if (
                    ! $estudiante
                    || (int) $movimiento->sede_id
                        !== (int) $estudiante->sede_id
                    || (int) $movimiento->periodo_lectivo_id
                        !== (int) $estudiante->periodo_lectivo_id
                ) {
                    throw ValidationException::withMessages([
                        'obligaciones' =>
                            'Una de las obligaciones no pertenece al periodo lectivo habilitado para realizar pagos.',
                    ]);
                }

                if ($movimiento->tipo_movimiento !== 'causacion') {
                    throw ValidationException::withMessages([
                        'obligaciones' =>
                            'Uno de los movimientos seleccionados no corresponde a una obligación de pago.',
                    ]);
                }

                if ($movimiento->estado !== 'activo') {
                    throw ValidationException::withMessages([
                        'obligaciones' => 'Una de las obligaciones ya no se encuentra activa.',
                    ]);
                }

                                /*
                 * Validar que el concepto continúe habilitado
                 * para pagos desde el Portal del Acudiente.
                 *
                 * Esta validación NO modifica la cartera
                 * ni afecta los pagos administrativos.
                 */
                if (! $movimiento->conceptoCobro?->portal_acudientes) {
                    throw ValidationException::withMessages([
                        'obligaciones' =>
                            'Una de las obligaciones seleccionadas ya no está disponible para pago en línea.',
                    ]);
                }

                /*
                * Recalculamos el valor financiero vigente dentro del bloqueo.
                *
                * Utilizamos exactamente el mismo motor de la pantalla
                * administrativa de Pagos y de la Zona de Pagos.
                *
                * Este cálculo contempla:
                * - valor original o personalizado;
                * - pagos que continúan confirmados;
                * - recibos anulados;
                * - tarifas extemporáneas;
                * - fecha actual.
                */
                $calculo = $this->calculador->calcular(
                    movimiento: $movimiento,
                    fechaCorte: now(),
                );

                $valorVigenteCentavos = $this->aCentavos(
                    number_format(
                        (float) ($calculo['valor_vigente'] ?? 0),
                        2,
                        '.',
                        ''
                    )
                );

                $saldoCentavos = $this->aCentavos(
                    number_format(
                        (float) ($calculo['saldo_pendiente'] ?? 0),
                        2,
                        '.',
                        ''
                    )
                );

                if ($saldoCentavos <= 0) {
                    throw ValidationException::withMessages([
                        'obligaciones' =>
                            'Una de las obligaciones seleccionadas ya no tiene saldo pendiente.',
                    ]);
                }

                /*
                 * Evitamos una segunda orden activa sobre la misma obligación.
                 *
                 * La cartera sigue activa; simplemente impedimos iniciar
                 * simultáneamente dos intentos digitales sobre el mismo saldo.
                 */
                $yaTieneOrdenActiva = DB::table('ordenes_pago_detalles as opd')
                    ->join(
                        'ordenes_pago as op',
                        'op.id',
                        '=',
                        'opd.orden_pago_id'
                    )
                    ->where(
                        'opd.movimiento_cartera_estudiante_id',
                        $movimiento->id
                    )
                    ->whereIn('op.estado', [
                        'pendiente',
                        'procesando',
                    ])
                    ->where('opd.estado', 'pendiente')
                    ->exists();

                if ($yaTieneOrdenActiva) {
                    throw ValidationException::withMessages([
                        'obligaciones' => 'Una de las obligaciones seleccionadas ya tiene un pago digital en proceso.',
                    ]);
                }

                $concepto = null;

                if ($movimiento->concepto_cobro_id) {
                    $concepto = DB::table('concepto_cobros')
                        ->where('id', $movimiento->concepto_cobro_id)
                        ->value('descripcion');
                }

                $valorVigente = $this->desdeCentavos(
                    $valorVigenteCentavos
                );

                $saldo = $this->desdeCentavos(
                    $saldoCentavos
                );

                $detallesPreparados[] = [
                    'student_id' => $movimiento->student_id,
                    'sede_id' => $movimiento->sede_id,
                    'periodo_lectivo_id' => $movimiento->periodo_lectivo_id,

                    'movimiento_cartera_estudiante_id' => $movimiento->id,
                    'concepto_cobro_id' => $movimiento->concepto_cobro_id,

                    'concepto' => $concepto
                        ?: $movimiento->descripcion
                        ?: 'Obligación',

                    'descripcion' => $movimiento->descripcion,
                    'tipo_concepto' => $movimiento->tipo_concepto,

                    'mes' => $movimiento->mes,
                    'mes_numero' => $movimiento->mes_numero,
                    'fecha_vencimiento' => $movimiento->fecha_vencimiento,

                    'valor_obligacion' => $valorVigente,
                    'saldo_al_seleccionar' => $saldo,
                    'valor_a_pagar' => $saldo,

                    'estado' => 'pendiente',
                    'aplicacion_pago_id' => null,
                ];

                $totalCentavos += $saldoCentavos;
            }

            $numeracion = $this->generarReferencia(
                $datos['anio'] ?? null
            );

            $total = $this->desdeCentavos($totalCentavos);

            $orden = OrdenPago::create([
                'uuid' => (string) Str::uuid(),

                'anio' => $numeracion['anio'],
                'consecutivo' => $numeracion['consecutivo'],
                'referencia' => $numeracion['referencia'],

                'user_id' => $userId,

                'metodo_pago' => $datos['metodo_pago'] ?? 'pse',
                'estado' => 'pendiente',

                'subtotal' => $total,
                'total' => $total,

                'proveedor' => $datos['proveedor'] ?? null,

                'referencia_proveedor' => null,
                'transaccion_proveedor' => null,
                'respuesta_proveedor' => null,

                'iniciada_en' => null,
                'confirmada_en' => null,
                'rechazada_en' => null,
                'expira_en' => $datos['expira_en'] ?? null,
            ]);

            foreach ($detallesPreparados as $detalle) {
                $orden->detalles()->create($detalle);
            }

            return $orden->load([
                'detalles.estudiante',
                'detalles.sede',
                'detalles.periodoLectivo',
                'detalles.movimientoCartera',
                'detalles.conceptoCobro',
            ]);
        });
    }


    public function cancelarOrden(
        int $ordenId,
        int $studentId,
        int $sedeId,
        int $periodoLectivoId
    ): void {
        $userId = (int) auth()->id();

        if ($userId <= 0) {
            throw ValidationException::withMessages([
                'orden' => 'No se pudo identificar el usuario.',
            ]);
        }

        $this->procesarCancelacion(
            ordenId: $ordenId,
            userId: $userId,
            origen: 'administracion',
            studentId: $studentId,
            sedeId: $sedeId,
            periodoLectivoId: $periodoLectivoId,
        );
    }

    public function cancelarOrdenDesdePortal(
        int $ordenId
    ): void {
        $userId = (int) auth()->id();

        if (
            $userId <= 0
            || ! auth()->user()?->can('ver_pagos_acudientes')
        ) {
            throw ValidationException::withMessages([
                'orden' => 'No tienes autorización para realizar esta acción.',
            ]);
        }

        $this->procesarCancelacion(
            ordenId: $ordenId,
            userId: $userId,
            origen: 'portal_acudiente',
        );
    }

    protected function procesarCancelacion(
        int $ordenId,
        int $userId,
        string $origen,
        ?int $studentId = null,
        ?int $sedeId = null,
        ?int $periodoLectivoId = null
    ): void {
        DB::transaction(function () use (
            $ordenId,
            $userId,
            $origen,
            $studentId,
            $sedeId,
            $periodoLectivoId
        ) {
            $consulta = OrdenPago::query()
                ->whereKey($ordenId);

            if ($origen === 'portal_acudiente') {
                $consulta->where('user_id', $userId);
            }

            $orden = $consulta
                ->lockForUpdate()
                ->first();

            if (! $orden) {
                throw ValidationException::withMessages([
                    'orden' => 'La orden de pago no está disponible.',
                ]);
            }

            $detalles = $orden->detalles()
                ->lockForUpdate()
                ->get();

            if ($origen === 'administracion') {
                $perteneceAlEstudiante = $detalles->contains(
                    fn ($detalle) =>
                        (int) $detalle->student_id === $studentId
                        && (int) $detalle->sede_id === $sedeId
                        && (int) $detalle->periodo_lectivo_id === $periodoLectivoId
                );

                if (! $perteneceAlEstudiante) {
                    throw ValidationException::withMessages([
                        'orden' => 'La orden no pertenece al estudiante seleccionado.',
                    ]);
                }
            } else {
                $zonaPagos = $this->zonaPagosService
                    ->obtenerZonaPagos($userId);

                $ordenVisible = collect(
                    $zonaPagos['estudiantes'] ?? []
                )
                    ->flatMap(
                        fn (array $estudiante) =>
                            $estudiante['obligaciones'] ?? []
                    )
                    ->contains(
                        fn (array $obligacion) =>
                            (int) ($obligacion['orden_pago_id'] ?? 0)
                                === $ordenId
                            && ($obligacion['estado_pago'] ?? null)
                                === 'en_proceso'
                    );

                if (! $ordenVisible) {
                    throw ValidationException::withMessages([
                        'orden' => 'Esta orden de pago ya no está disponible en tu portal.',
                    ]);
                }
            }

            $this->validarOrdenCancelable(
                $orden,
                $detalles
            );

            $orden->detalles()->update([
                'estado' => 'cancelado',
            ]);

            $orden->update([
                'estado' => 'cancelada',
                'cancelada_en' => now(),
                'cancelada_por_user_id' => $userId,
                'origen_cancelacion' => $origen,
            ]);
        }, 3);
    }

    protected function validarOrdenCancelable(
        OrdenPago $orden,
        \Illuminate\Support\Collection $detalles
    ): void {
        if (
            $orden->estado !== 'pendiente'
            || $orden->confirmada_en !== null
            || $detalles->isEmpty()
        ) {
            throw ValidationException::withMessages([
                'orden' => 'Esta orden ya no está disponible para cancelación.',
            ]);
        }

        $tienePagos = $detalles->contains(
            fn ($detalle) =>
                $detalle->aplicacion_pago_id !== null
                || $detalle->estado !== 'pendiente'
        );

        if ($tienePagos) {
            throw ValidationException::withMessages([
                'orden' => 'La orden tiene pagos aplicados o detalles procesados y no puede cancelarse.',
            ]);
        }
    }
    /**
     * Convierte un decimal monetario a centavos sin utilizar float.
     *
     * "120000.00" -> 12000000
     */
    protected function aCentavos(string $valor): int
    {
        $valor = trim($valor);

        if ($valor === '') {
            return 0;
        }

        $negativo = str_starts_with($valor, '-');

        $valor = ltrim($valor, '+-');

        [$entero, $decimal] = array_pad(
            explode('.', $valor, 2),
            2,
            '0'
        );

        $decimal = substr(
            str_pad($decimal, 2, '0'),
            0,
            2
        );

        $centavos = ((int) $entero * 100) + (int) $decimal;

        return $negativo
            ? -$centavos
            : $centavos;
    }

    /**
     * Convierte centavos nuevamente a decimal exacto.
     *
     * 12000000 -> "120000.00"
     */
    protected function desdeCentavos(int $centavos): string
    {
        $negativo = $centavos < 0;

        $centavos = abs($centavos);

        $entero = intdiv($centavos, 100);

        $decimal = $centavos % 100;

        return sprintf(
            '%s%d.%02d',
            $negativo ? '-' : '',
            $entero,
            $decimal
        );
    }
}