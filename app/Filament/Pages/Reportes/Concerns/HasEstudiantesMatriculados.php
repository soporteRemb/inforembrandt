<?php

namespace App\Filament\Pages\Reportes\Concerns;

use App\Services\Reportes\EstudiantesMatriculados\EstudiantesMatriculadosService;
use App\Services\Reportes\EstudiantesMatriculados\ExportarEstudiantesMatriculadosExcelService;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait HasEstudiantesMatriculados
{
    #[Locked]
    public ?array $resultadoEstudiantesMatriculados = null;

    public function generarEstudiantesMatriculados(): void
    {
        abort_unless(static::canAccess(), 403);

        abort_unless(
            $this->reporteSeleccionado === 'estudiantes_matriculados',
            403
        );

        $this->resultadoEstudiantesMatriculados = null;

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );

        $this->resultadoEstudiantesMatriculados = app(
            EstudiantesMatriculadosService::class
        )->generar(
            (int) $this->sede_id,
            (int) $this->periodo_lectivo_id
        );
    }

    public function exportarEstudiantesMatriculados(): ?BinaryFileResponse
    {
        abort_unless(static::canAccess(), 403);

        abort_unless(
            $this->reporteSeleccionado === 'estudiantes_matriculados',
            403
        );

        if ($this->resultadoEstudiantesMatriculados === null) {
            return null;
        }

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );

        $contexto = $this->resultadoEstudiantesMatriculados['contexto'];

        if (
            (int) $contexto['sede_id'] !== (int) $this->sede_id
            || (int) $contexto['periodo_lectivo_id'] !== (int) $this->periodo_lectivo_id
        ) {
            $this->limpiarEstudiantesMatriculados();

            Notification::make()
                ->title('El contexto del reporte ha cambiado')
                ->body('Genere nuevamente el reporte antes de exportarlo.')
                ->warning()
                ->send();

            return null;
        }

        return app(
            ExportarEstudiantesMatriculadosExcelService::class
        )->exportar(
            $this->resultadoEstudiantesMatriculados,
            $this->nombreSede,
            $this->nombrePeriodo
        );
    }

    public function limpiarEstudiantesMatriculados(): void
    {
        $this->resultadoEstudiantesMatriculados = null;
    }
}