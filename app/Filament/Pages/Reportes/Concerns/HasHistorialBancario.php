<?php

namespace App\Filament\Pages\Reportes\Concerns;

use App\Services\Reportes\HistorialBancario\HistorialBancarioService;
use App\Services\Reportes\HistorialBancario\ExportarHistorialBancarioExcelService;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait HasHistorialBancario
{
    public ?string $fechaDesdeHistorialBancario = null;

    public ?string $fechaHastaHistorialBancario = null;

    #[Locked]
    public ?array $resultadoHistorialBancario = null;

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
        $this->resultadoHistorialBancario = null;
    }

    public function updatedFechaHastaHistorialBancario(): void
    {
        $this->resultadoHistorialBancario = null;
    }
}