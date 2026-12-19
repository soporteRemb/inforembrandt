<?php

namespace App\Filament\Pages;

use App\Models\OrdenPago;
use App\Services\Pagos\OrdenPagoService;
use App\Services\Pagos\ZonaPagosService;
use App\Services\Pagos\HistorialPagosAcudienteService;

use Filament\Notifications\Notification;
use Filament\Pages\Page;

use Illuminate\Validation\ValidationException;

use Throwable;

class ZonaPagos extends Page
{
    protected static ?string $navigationIcon =
        'heroicon-o-credit-card';

    protected static string $view =
        'filament.pages.zona-pagos';

    protected static ?string $navigationGroup =
        'Portal del Acudiente';

    protected static ?string $navigationLabel =
        'Pagos';

    protected static ?string $title =
        'Pagos';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug =
        'zona-pagos';

    protected ?string $maxContentWidth =
        'full';

    /*
    |--------------------------------------------------------------------------
    | DATOS DE LA ZONA DE PAGOS
    |--------------------------------------------------------------------------
    */

    public array $estudiantes = [];

    public int $cantidadObligaciones = 0;

    public float $totalPendiente = 0;

    /*
    |--------------------------------------------------------------------------
    | SELECCIÓN
    |--------------------------------------------------------------------------
    */

    public array $seleccionados = [];

    public array $resumenSeleccionado = [];

    public int $cantidadSeleccionada = 0;

    public float $totalSeleccionado = 0;

    public string $metodoPago = 'pse';

    /*
    |--------------------------------------------------------------------------
    | HISTORIAL DIGITAL
    |--------------------------------------------------------------------------
    */

    public array $pagosRecientes = [];

    public array $historialPagos = [];

    public bool $mostrarHistorialPagos = false;

    public bool $mostrarDetallePago = false;

    public array $detallePago = [];

    /*
    |--------------------------------------------------------------------------
    | ÚLTIMA ORDEN
    |--------------------------------------------------------------------------
    */

    public ?int $ultimaOrdenId = null;

    public ?string $ultimaOrdenReferencia = null;

    public ?int $ordenPagoCancelarId = null;

    /*
    |--------------------------------------------------------------------------
    | ACCESO
    |--------------------------------------------------------------------------
    */

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ver_pagos_acudientes') ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /*
    |--------------------------------------------------------------------------
    | INICIO
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        $this->cargarZonaPagos();
        $this->cargarPagosRecientes();
    }

    /*
    |--------------------------------------------------------------------------
    | OBLIGACIONES
    |--------------------------------------------------------------------------
    */

    private function cargarZonaPagos(): void
    {
        $datos = app(
            ZonaPagosService::class
        )->obtenerZonaPagos(
            (int) auth()->id()
        );

        $this->estudiantes =
            $datos['estudiantes'] ?? [];

        $this->cantidadObligaciones = (int) (
            $datos['cantidad_obligaciones']
            ?? collect($this->estudiantes)
                ->sum('cantidad_obligaciones')
        );

        $this->totalPendiente = (float) (
            $datos['total_pendiente']
            ?? collect($this->estudiantes)
                ->sum('total_pendiente')
        );

        $this->limpiarSeleccionInvalida();

        $this->recalcularResumen();
    }

    /*
    |--------------------------------------------------------------------------
    | SELECCIÓN
    |--------------------------------------------------------------------------
    */

    public function solicitarReintentoPago(int $ordenId): void
    {
        abort_unless(static::canAccess(), 403);

        $this->cargarZonaPagos();

        $ordenDisponible = collect($this->estudiantes)
            ->flatMap(
                fn (array $estudiante) =>
                    $estudiante['obligaciones'] ?? []
            )
            ->contains(
                fn (array $obligacion) =>
                    (int) ($obligacion['orden_pago_id'] ?? 0)
                        === $ordenId
                    && ($obligacion['puede_cancelar_orden'] ?? false)
            );

        if (! $ordenDisponible) {
            Notification::make()
                ->title('El intento de pago ya no está disponible')
                ->warning()
                ->send();

            return;
        }

        $this->ordenPagoCancelarId = $ordenId;
    }

    public function cerrarReintentoPago(): void
    {
        $this->ordenPagoCancelarId = null;
    }

    public function confirmarReintentoPago(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $this->ordenPagoCancelarId) {
            return;
        }

        $ordenId = $this->ordenPagoCancelarId;

        try {
            app(OrdenPagoService::class)
                ->cancelarOrdenDesdePortal($ordenId);
        } catch (ValidationException $e) {
            $this->cerrarReintentoPago();

            $this->cargarZonaPagos();
            $this->cargarPagosRecientes();

            Notification::make()
                ->title('No fue posible cancelar el intento de pago')
                ->body($e->validator->errors()->first())
                ->warning()
                ->send();

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title('No fue posible cancelar el intento de pago')
                ->body('Intenta nuevamente o comunícate con el colegio.')
                ->danger()
                ->send();

            return;
        }

        $this->cerrarReintentoPago();

        $this->cargarZonaPagos();
        $this->cargarPagosRecientes();

        Notification::make()
            ->title('Ya puedes intentar tu pago nuevamente')
            ->body('Selecciona los cobros que deseas pagar y continúa con el proceso de pago.')
            ->success()
            ->send();
    }

    public function updatedSeleccionados(): void
    {
        $this->limpiarSeleccionInvalida();

        $this->recalcularResumen();
    }

    private function limpiarSeleccionInvalida(): void
    {
        $permitidos = collect($this->estudiantes)
            ->flatMap(
                fn (array $estudiante) =>
                    collect(
                        $estudiante['obligaciones'] ?? []
                    )
            )
            ->filter(
                fn (array $obligacion) =>
                    (bool) (
                        $obligacion['seleccionable']
                        ?? false
                    )
            )
            ->pluck('movimiento_id')
            ->map(
                fn ($id) => (int) $id
            )
            ->values();

        $this->seleccionados =
            collect($this->seleccionados)
                ->map(
                    fn ($id) => (int) $id
                )
                ->filter(
                    fn ($id) =>
                        $permitidos->contains($id)
                )
                ->unique()
                ->values()
                ->toArray();
    }

    private function recalcularResumen(): void
    {
        $seleccionados =
            collect($this->seleccionados)
                ->map(
                    fn ($id) => (int) $id
                );

        $resumen = [];

        foreach ($this->estudiantes as $estudiante) {
            $obligacionesSeleccionadas =
                collect(
                    $estudiante['obligaciones']
                    ?? []
                )
                    ->filter(
                        fn (array $obligacion) =>
                            $seleccionados->contains(
                                (int) $obligacion[
                                    'movimiento_id'
                                ]
                            )
                    )
                    ->values()
                    ->toArray();

            if (
                empty(
                    $obligacionesSeleccionadas
                )
            ) {
                continue;
            }

            $resumen[] = [
                'student_id' =>
                    $estudiante['id'],

                'nombre_completo' =>
                    $estudiante[
                        'nombre_completo'
                    ]
                    ?? 'Estudiante',

                'curso' =>
                    $estudiante['curso']
                    ?? '-',

                'obligaciones' =>
                    $obligacionesSeleccionadas,

                'subtotal' =>
                    collect(
                        $obligacionesSeleccionadas
                    )
                        ->sum(
                            'saldo_pendiente'
                        ),
            ];
        }

        $this->resumenSeleccionado =
            $resumen;

        $this->cantidadSeleccionada =
            collect($resumen)
                ->sum(
                    fn (
                        array $estudiante
                    ) =>
                        count(
                            $estudiante[
                                'obligaciones'
                            ]
                        )
                );

        $this->totalSeleccionado =
            (float) collect($resumen)
                ->sum('subtotal');
    }

    /*
    |--------------------------------------------------------------------------
    | CONTINUAR CON EL PAGO
    |--------------------------------------------------------------------------
    */

    public function continuarPago(
    OrdenPagoService $ordenPagoService
    ) {
        if (
            empty(
                $this->seleccionados
            )
        ) {
            Notification::make()
                ->title(
                    'Seleccione una obligación'
                )
                ->body(
                    'Seleccione al menos una obligación para continuar con el pago.'
                )
                ->warning()
                ->send();

            return;
        }

        if (
            $this->metodoPago !== 'pse'
        ) {
            Notification::make()
                ->title(
                    'Método no disponible'
                )
                ->body(
                    'Por ahora el único método de pago disponible es PSE.'
                )
                ->warning()
                ->send();

            return;
        }

        try {
            /*
             * OrdenPagoService vuelve a validar todo.
             *
             * No confiamos en los valores enviados
             * por la pantalla.
             */
            $orden =
                $ordenPagoService->crearOrden([
                    'user_id' =>
                        (int) auth()->id(),

                    'movimiento_ids' =>
                        $this->seleccionados,

                    'metodo_pago' =>
                        $this->metodoPago,
                ]);

            $this->ultimaOrdenId =
                $orden->id;

            $this->ultimaOrdenReferencia =
                $orden->referencia;

            /*
             * Más adelante:
             *
             * OrdenPago
             * -> proveedor
             * -> checkout_url
             * -> redirección externa.
             *
             * En este punto todavía NO se aplica
             * ningún pago a cartera.
             */

            $this->seleccionados = [];

            $this->cargarZonaPagos();

            $this->cargarPagosRecientes();

            Notification::make()
                ->title('Orden de pago creada')
                ->body(
                    'Orden '
                    . $orden->referencia
                    . ' por $ '
                    . number_format(
                        (float) $orden->total,
                        0,
                        ',',
                        '.'
                    )
                )
                ->success()
                ->send();

            return redirect()->away(
                'https://www.zonapagos.com/t_Colegiorembrandt'
            );

            return;

        } catch (
            ValidationException $exception
        ) {
            $mensaje =
                collect(
                    $exception->errors()
                )
                    ->flatten()
                    ->first();

            Notification::make()
                ->title(
                    'No fue posible iniciar el pago'
                )
                ->body(
                    $mensaje
                    ?: 'Revise las obligaciones seleccionadas.'
                )
                ->warning()
                ->send();

            $this->cargarZonaPagos();

        } catch (
            Throwable $exception
        ) {
            report($exception);

            Notification::make()
                ->title(
                    'No fue posible iniciar el pago'
                )
                ->body(
                    'Ocurrió un error al preparar la orden. Ninguna obligación fue marcada como pagada.'
                )
                ->danger()
                ->send();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PAGOS RECIENTES
    |--------------------------------------------------------------------------
    */

    private function cargarPagosRecientes(): void
    {
        $this->pagosRecientes =
            $this->obtenerHistorialUnificado()
                ->take(3)
                ->values()
                ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | HISTORIAL COMPLETO
    |--------------------------------------------------------------------------
    */

    public function abrirHistorialPagos(): void
    {
        $this->historialPagos =
            $this->obtenerHistorialUnificado()
                ->toArray();

        $this->mostrarHistorialPagos = true;
    }

    public function cerrarHistorialPagos(): void
    {
        $this->mostrarHistorialPagos =
            false;
    }

    private function obtenerHistorialUnificado(): \Illuminate\Support\Collection
    {
        $recibos = app(
            HistorialPagosAcudienteService::class
        )->obtenerRecibos(
            (int) auth()->id()
        );

        $ordenes = $this->consultaOrdenesUsuario()
            ->get()
            ->filter(function (OrdenPago $orden) {
                if (! in_array(
                    $orden->estado,
                    ['confirmada', 'aprobada'],
                    true
                )) {
                    return true;
                }

                return $orden->detalles->isEmpty()
                    || ! $orden->detalles->every(
                        fn ($detalle) =>
                            $detalle->aplicacion_pago_id !== null
                    );
            })
            ->map(
                fn (OrdenPago $orden) =>
                    $this->transformarOrden($orden)
            );

        return $recibos
            ->concat($ordenes)
            ->sortByDesc('fecha_ordenamiento')
            ->values();
    }

    public function abrirDetallePago(
        int $ordenId,
        string $tipo = 'orden'
    ): void {
        if ($tipo === 'recibo') {
            $detalle = app(
                HistorialPagosAcudienteService::class
            )->obtenerDetalle(
                (int) auth()->id(),
                $ordenId
            );

            if (! $detalle) {
                Notification::make()
                    ->title('Recibo no disponible')
                    ->body(
                        'No fue posible consultar el recibo de pago.'
                    )
                    ->warning()
                    ->send();

                return;
            }

            $this->detallePago = $detalle;

            $this->mostrarDetallePago = true;

            return;
        }

        if ($tipo !== 'orden') {
            return;
        }

        $orden = $this->consultaOrdenesUsuario()
            ->whereKey($ordenId)
            ->first();

        if (! $orden) {
            Notification::make()
                ->title('Orden no disponible')
                ->body(
                    'No fue posible consultar la orden de pago.'
                )
                ->warning()
                ->send();

            return;
        }

        $detalles = $orden->detalles
            ->map(function ($detalle) {
                $estudiante = $detalle->estudiante;

                $nombreEstudiante = $estudiante
                    ? trim(
                        $estudiante->primer_nombre
                        . ' '
                        . $estudiante->segundo_nombre
                        . ' '
                        . $estudiante->primer_apellido
                        . ' '
                        . $estudiante->segundo_apellido
                    )
                    : 'Estudiante';

                return [
                    'id' =>
                        $detalle->id,

                    'student_id' =>
                        $detalle->student_id,

                    'estudiante' =>
                        $nombreEstudiante,

                    'concepto' =>
                        $detalle->concepto
                        ?? $detalle->descripcion
                        ?? 'Concepto',

                    'descripcion' =>
                        $detalle->descripcion,

                    'mes' =>
                        $detalle->mes,

                    'valor_obligacion' =>
                        (float) $detalle->valor_obligacion,

                    'saldo_al_seleccionar' =>
                        (float) $detalle->saldo_al_seleccionar,

                    'valor_a_pagar' =>
                        (float) $detalle->valor_a_pagar,

                    'estado' =>
                        $detalle->estado,
                ];
            })
            ->values()
            ->toArray();

        $this->detallePago = [
            'tipo' => 'orden',

            'id' =>
                $orden->id,

            'referencia' =>
                $orden->referencia,

            'fecha' =>
                $orden->created_at
                    ?->format('d/m/Y h:i a'),

            'metodo_pago' =>
                strtoupper($orden->metodo_pago),

            'estado' =>
                $orden->estado,

            'subtotal' =>
                (float) $orden->subtotal,

            'total' =>
                (float) $orden->total,

            'detalles' =>
                $detalles,
        ];

        $this->mostrarDetallePago = true;
    }

    public function cerrarDetallePago(): void
    {
        $this->mostrarDetallePago = false;

        $this->detallePago = [];
    }

    /*
    |--------------------------------------------------------------------------
    | CONSULTA COMÚN
    |--------------------------------------------------------------------------
    */

    private function consultaOrdenesUsuario()
    {
        return OrdenPago::query()
            ->where(
                'user_id',
                (int) auth()->id()
            )
            ->where('estado', '!=', 'cancelada')
            ->with([
                'detalles.estudiante',
            ])
            ->latest();
    }

    /*
    |--------------------------------------------------------------------------
    | FORMATO PARA LA PANTALLA
    |--------------------------------------------------------------------------
    */

    private function transformarOrden(
        OrdenPago $orden
    ): array {
        $estudiantes =
            $orden->detalles
                ->map(
                    fn ($detalle) =>
                        $detalle->estudiante
                )
                ->filter()
                ->unique('id')
                ->map(
                    function ($student) {
                        return trim(
                            $student->primer_nombre
                            . ' '
                            . $student->segundo_nombre
                            . ' '
                            . $student->primer_apellido
                            . ' '
                            . $student->segundo_apellido
                        );
                    }
                )
                ->filter()
                ->values()
                ->implode(', ');

        return [
            'id' =>
                $orden->id,

            'tipo' => 'orden',

            'fecha_ordenamiento' =>
                $orden->created_at?->timestamp ?? 0,

            'fecha' =>
                $orden->created_at
                    ?->format(
                        'd/m/Y h:i a'
                    ),

            'referencia' =>
                $orden->referencia,

            'estudiantes' =>
                $estudiantes ?: '-',

            'metodo_pago' =>
                strtoupper(
                    $orden->metodo_pago
                ),

            'total' =>
                (float) $orden->total,

            'estado' =>
                $orden->estado,
        ];
    }
    public function getHeading(): string
    {
        return '';
    }
}