<?php

namespace App\Filament\Pages\Reportes\Concerns;

use App\Services\Reportes\ResumenIngresos\ExportarResumenIngresosExcelService;
use App\Services\Reportes\ResumenIngresos\ResumenIngresosService;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait HasResumenIngresos
{
    public ?string $fechaDesde = null;

    public ?string $fechaHasta = null;

    public string $tipoIngresos = 'internos';

    #[Locked]
    public ?array $resultadoResumenIngresos = null;

    public function generarResumenIngresos(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->reporteSeleccionado !== 'resumen_ingresos') {
            return;
        }

        $this->resultadoResumenIngresos = null;

        $this->validate([
            'fechaDesde' => ['required', 'date_format:Y-m-d'],
            'fechaHasta' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:fechaDesde',
            ],
            'tipoIngresos' => ['required', 'in:internos,externos'],
        ], [
            'fechaDesde.required' => 'Seleccione la fecha inicial.',
            'fechaHasta.required' => 'Seleccione la fecha final.',
            'fechaHasta.after_or_equal' =>
                'La fecha final no puede ser anterior a la fecha inicial.',
            'tipoIngresos.in' => 'Seleccione un tipo de ingresos válido.',
        ]);

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );

        $this->resultadoResumenIngresos = app(
            ResumenIngresosService::class
        )->generar(
            $this->sede_id,
            $this->periodo_lectivo_id,
            $this->fechaDesde,
            $this->fechaHasta,
            $this->tipoIngresos
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Exportar resumen de ingresos a Excel
    |--------------------------------------------------------------------------
    */

    public function exportarResumenIngresos(): ?BinaryFileResponse
    {
        abort_unless(static::canAccess(), 403);

        if ($this->reporteSeleccionado !== 'resumen_ingresos') {
            return null;
        }

        if ($this->resultadoResumenIngresos === null) {
            Notification::make()
                ->title('Genere primero la vista previa del reporte.')
                ->warning()
                ->send();

            return null;
        }

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );

        $contexto = $this->resultadoResumenIngresos['contexto'];

        /*
        |--------------------------------------------------------------------------
        | Verificar contexto y filtros de la vista previa
        |--------------------------------------------------------------------------
        */

        if (
            (int) $contexto['sede_id'] !== $this->sede_id
            || (int) $contexto['periodo_lectivo_id'] !== $this->periodo_lectivo_id
            || $contexto['fecha_desde'] !== $this->fechaDesde
            || $contexto['fecha_hasta'] !== $this->fechaHasta
            || $contexto['tipo_ingresos'] !== $this->tipoIngresos
        ) {
            $this->limpiarResumenIngresos();

            Notification::make()
                ->title('El contexto o los filtros del reporte han cambiado.')
                ->body('Genere nuevamente la vista previa antes de exportar.')
                ->warning()
                ->send();

            return null;
        }

        /*
        |--------------------------------------------------------------------------
        | Generar y descargar el archivo Excel
        |--------------------------------------------------------------------------
        */

        return app(
            ExportarResumenIngresosExcelService::class
        )->exportar(
            $this->resultadoResumenIngresos,
            $this->nombreSede,
            $this->nombrePeriodo
        );
    }

    public function limpiarResumenIngresos(): void
    {
        $this->resultadoResumenIngresos = null;
        $this->resetValidation();
    }

    public function updatedFechaDesde(): void
    {
        $this->limpiarResumenIngresos();
    }

    public function updatedFechaHasta(): void
    {
        $this->limpiarResumenIngresos();
    }

    public function updatedTipoIngresos(): void
    {
        $this->limpiarResumenIngresos();
    }
}