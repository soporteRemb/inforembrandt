<?php

namespace App\Filament\Pages\Reportes\Concerns;


use App\Models\HistorialOperacionBancaria;

use App\Services\Reportes\HistorialBancario\HistorialBancarioService;
use App\Services\Reportes\HistorialBancario\ExportarHistorialBancarioExcelService;
use App\Services\Financiero\Pagos\Bancos\RevertirImportacionBancoService;
use App\Services\Financiero\Pagos\HistorialOperacionesBancariasService;

use Filament\Notifications\Notification;

use Livewire\Attributes\Locked;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

use Illuminate\Validation\ValidationException;

use Throwable;

trait HasHistorialBancario
{
    public ?string $fechaDesdeHistorialBancario = null;

    public ?string $fechaHastaHistorialBancario = null;

    #[Locked]
    public ?array $resultadoHistorialBancario = null;

    /*
    |--------------------------------------------------------------------------
    | Reversión de importaciones bancarias
    |--------------------------------------------------------------------------
    */

    #[Locked]
    public bool $mostrarModalReversionBancaria = false;

    #[Locked]
    public ?array $importacionBancariaSeleccionada = null;

    public string $motivoReversionBancaria = '';

    /*
    |--------------------------------------------------------------------------
    | Autorización de reversión bancaria
    |--------------------------------------------------------------------------
    */

    public function puedeReversarImportacionBancaria(): bool
    {
        return static::canAccess()
            && auth()->user()?->can(
                'reversar_importacion_bancaria'
            ) === true;
    }

    protected function autorizarReversionBancaria(): void
    {
        abort_unless(
            $this->puedeReversarImportacionBancaria(),
            403
        );

        abort_unless(
            $this->reporteSeleccionado === 'historial_bancario',
            403
        );

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );
    }

    public function abrirModalReversionBancaria(
        int $historialId
    ): void {
        $this->autorizarReversionBancaria();

        $contexto = $this->resultadoHistorialBancario['contexto'] ?? [];

        abort_unless(
            ($contexto['sede_id'] ?? null) === $this->sede_id
            && ($contexto['periodo_lectivo_id'] ?? null)
                === $this->periodo_lectivo_id
            && ($contexto['fecha_desde'] ?? null)
                === $this->fechaDesdeHistorialBancario
            && ($contexto['fecha_hasta'] ?? null)
                === $this->fechaHastaHistorialBancario,
            403
        );

        abort_unless(
            collect($this->resultadoHistorialBancario['registros'] ?? [])
                ->contains('id', $historialId),
            403
        );

        $historial = HistorialOperacionBancaria::query()
            ->whereKey($historialId)
            ->where('sede_id', $this->sede_id)
            ->where('periodo_lectivo_id', $this->periodo_lectivo_id)
            ->where(
                'tipo_operacion',
                HistorialOperacionBancaria::IMPORTACION
            )
            ->whereIn('estado', [
                HistorialOperacionBancaria::ESTADO_COMPLETADA,
                HistorialOperacionBancaria::ESTADO_INTERRUMPIDA,
            ])
            ->whereNull('reversado_en')
            ->where('cantidad_registros', '>', 0)
            ->first();

        if (! $historial) {
            Notification::make()
                ->title('Importación no disponible')
                ->body(
                    'La importación ya no se encuentra disponible para reversión.'
                )
                ->warning()
                ->send();

            $this->generarHistorialBancario();

            return;
        }

        $this->importacionBancariaSeleccionada = [
            'id' => (int) $historial->id,
            'sede_id' => (int) $historial->sede_id,
            'periodo_lectivo_id' => (int) $historial->periodo_lectivo_id,
            'nombre_archivo' => $historial->nombre_archivo,
            'usuario' => $historial->nombre_usuario,
            'fecha' => $historial->created_at
                ->copy()
                ->setTimezone('America/Bogota')
                ->format('d/m/Y h:i:s A'),
            'cantidad_pagos' => (int) $historial->cantidad_registros,
            'total_importado' => $historial->total_importado,
            'estado' => $historial->estado,
        ];

        $this->motivoReversionBancaria = '';

        $this->resetValidation('motivoReversionBancaria');

        $this->mostrarModalReversionBancaria = true;
    }

    public function cerrarModalReversionBancaria(): void
    {
        $this->mostrarModalReversionBancaria = false;

        $this->importacionBancariaSeleccionada = null;

        $this->motivoReversionBancaria = '';

        $this->resetValidation('motivoReversionBancaria');
    }

    public function confirmarReversionBancaria(): void
    {
        $this->autorizarReversionBancaria();

        $seleccion = $this->importacionBancariaSeleccionada;

        abort_unless(
            $this->mostrarModalReversionBancaria
            && $seleccion !== null
            && $seleccion['sede_id'] === $this->sede_id
            && $seleccion['periodo_lectivo_id'] === $this->periodo_lectivo_id,
            403
        );

        $this->motivoReversionBancaria = trim(
            $this->motivoReversionBancaria
        );

        $this->validate([
            'motivoReversionBancaria' => [
                'required',
                'string',
                'max:1000',
            ],
        ], [], [
            'motivoReversionBancaria' => 'motivo de la reversión',
        ]);

        try {
            $resultado = app(
                RevertirImportacionBancoService::class
            )->revertir(
                historialId: $seleccion['id'],
                sedeId: $this->sede_id,
                periodoLectivoId: $this->periodo_lectivo_id,
                reversadoPor: (int) auth()->id(),
                motivo: $this->motivoReversionBancaria,
            );
        } catch (ValidationException $e) {
            Notification::make()
                ->title('No fue posible reversar la importación')
                ->body($e->validator->errors()->first())
                ->warning()
                ->persistent()
                ->send();

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title('Error durante la reversión')
                ->body(
                    'Consulte nuevamente el historial antes de intentar otra reversión.'
                )
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $this->cerrarModalReversionBancaria();

        Notification::make()
            ->title('Importación reversada correctamente')
            ->body(
                'Pagos reversados: '
                .$resultado['cantidad_pagos_reversados']
                .' | Recibos anulados: '
                .$resultado['cantidad_recibos_anulados']
                .' | Total reversado: $ '
                .number_format(
                    $resultado['total_reversado'],
                    2,
                    ',',
                    '.'
                )
            )
            ->success()
            ->persistent()
            ->send();

        $this->generarHistorialBancario();
    }

    public function recuperarImportacionesBancarias(): void
    {
        $this->autorizarReversionBancaria();

        $contexto = $this->resultadoHistorialBancario['contexto'] ?? [];

        abort_unless(
            ($contexto['sede_id'] ?? null) === $this->sede_id
            && ($contexto['periodo_lectivo_id'] ?? null)
                === $this->periodo_lectivo_id
            && ($contexto['fecha_desde'] ?? null)
                === $this->fechaDesdeHistorialBancario
            && ($contexto['fecha_hasta'] ?? null)
                === $this->fechaHastaHistorialBancario,
            403
        );

        try {
            $cantidad = app(
                HistorialOperacionesBancariasService::class
            )->recuperarImportacionesInterrumpidas(
                sedeId: $this->sede_id,
                periodoLectivoId: $this->periodo_lectivo_id,
            );
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Recuperación no disponible')
                ->body($e->validator->errors()->first())
                ->warning()
                ->persistent()
                ->send();

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title('Error durante la recuperación')
                ->body(
                    'Consulte nuevamente el historial de operaciones bancarias.'
                )
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $this->cerrarModalReversionBancaria();

        Notification::make()
            ->title('Verificación de importaciones finalizada')
            ->body(
                $cantidad > 0
                    ? 'Importaciones procesadas durante la recuperación: '.$cantidad
                    : 'No se encontraron importaciones pendientes de recuperación.'
            )
            ->success()
            ->send();

        $this->generarHistorialBancario();
    }

    public function generarHistorialBancario(): void
    {
        abort_unless(static::canAccess(), 403);

        abort_unless(
            $this->reporteSeleccionado === 'historial_bancario',
            403
        );

        $this->resultadoHistorialBancario = null;

        $this->validate([
            'fechaDesdeHistorialBancario' => [
                'required',
                'date_format:Y-m-d',
            ],
            'fechaHastaHistorialBancario' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:fechaDesdeHistorialBancario',
            ],
        ], [], [
            'fechaDesdeHistorialBancario' => 'fecha desde',
            'fechaHastaHistorialBancario' => 'fecha hasta',
        ]);

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );

        $this->resultadoHistorialBancario = app(
            HistorialBancarioService::class
        )->generar(
            sedeId: $this->sede_id,
            periodoLectivoId: $this->periodo_lectivo_id,
            fechaDesde: $this->fechaDesdeHistorialBancario,
            fechaHasta: $this->fechaHastaHistorialBancario,
        );
    }

    public function exportarHistorialBancario(): ?BinaryFileResponse
    {
        abort_unless(static::canAccess(), 403);

        abort_unless(
            $this->reporteSeleccionado === 'historial_bancario',
            403
        );

        if ($this->resultadoHistorialBancario === null) {
            return null;
        }

        $this->cargarContexto();

        $contexto = $this->resultadoHistorialBancario['contexto'];

        if (
            $contexto['sede_id'] !== $this->sede_id
            || $contexto['periodo_lectivo_id'] !== $this->periodo_lectivo_id
            || $contexto['fecha_desde'] !== $this->fechaDesdeHistorialBancario
            || $contexto['fecha_hasta'] !== $this->fechaHastaHistorialBancario
        ) {
            $this->resultadoHistorialBancario = null;

            Notification::make()
                ->title('Genere nuevamente la vista previa.')
                ->body('Los parámetros del reporte han cambiado.')
                ->warning()
                ->send();

            return null;
        }

        return app(
            ExportarHistorialBancarioExcelService::class
        )->exportar(
            resultado: $this->resultadoHistorialBancario,
            nombreSede: $this->nombreSede,
            nombrePeriodo: $this->nombrePeriodo,
        );
    }

    public function limpiarHistorialBancario(): void
    {
        $this->cerrarModalReversionBancaria();

        $this->fechaDesdeHistorialBancario = null;
        $this->fechaHastaHistorialBancario = null;
        $this->resultadoHistorialBancario = null;

        $this->resetValidation([
            'fechaDesdeHistorialBancario',
            'fechaHastaHistorialBancario',
        ]);
    }

    public function updatedFechaDesdeHistorialBancario(): void
    {
        $this->cerrarModalReversionBancaria();

        $this->resultadoHistorialBancario = null;
    }

    public function updatedFechaHastaHistorialBancario(): void
    {
        $this->cerrarModalReversionBancaria();

        $this->resultadoHistorialBancario = null;
    }
}