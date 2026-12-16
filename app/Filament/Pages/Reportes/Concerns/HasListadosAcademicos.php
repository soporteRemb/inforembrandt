<?php

namespace App\Filament\Pages\Reportes\Concerns;

use App\Services\Reportes\ListadosAcademicos\ListadosAcademicosService;
use App\Services\Reportes\ListadosAcademicos\ExportarListadosAcademicosExcelService;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HasListadosAcademicos
{
    public string $gradoListadoAcademico = '';

    public string $cursoListadoAcademico = '';

    #[Locked]
    public ?array $resultadoListadoAcademico = null;

    public function getGradosListadoAcademico(): array
    {
        abort_unless(static::canAccess(), 403);

        if (!$this->sede_id || !$this->periodo_lectivo_id) {
            return [];
        }

        return app(ListadosAcademicosService::class)->grados(
            $this->sede_id,
            $this->periodo_lectivo_id
        );
    }

    public function getCursosListadoAcademico(): array
    {
        abort_unless(static::canAccess(), 403);

        if (
            !$this->sede_id
            || !$this->periodo_lectivo_id
            || $this->gradoListadoAcademico === ''
        ) {
            return [];
        }

        return app(ListadosAcademicosService::class)->cursos(
            $this->sede_id,
            $this->periodo_lectivo_id,
            $this->gradoListadoAcademico
        );
    }

    public function updatedGradoListadoAcademico(): void
    {
        $this->cursoListadoAcademico = '';
        $this->resultadoListadoAcademico = null;
        $this->resetValidation();
    }

    public function updatedCursoListadoAcademico(): void
    {
        $this->resultadoListadoAcademico = null;
        $this->resetValidation();
    }

    protected function limpiarListadosAcademicos(): void
    {
        $this->gradoListadoAcademico = '';
        $this->cursoListadoAcademico = '';
        $this->resultadoListadoAcademico = null;
    }

    protected function autorizarListadoAcademico(): void
    {
        abort_unless(static::canAccess(), 403);

        abort_unless(
            in_array($this->reporteSeleccionado, [
                'listado_estudiantes',
                'listado_acudientes',
            ], true),
            403
        );

        $this->cargarContexto();

        abort_unless(
            $this->sede_id && $this->periodo_lectivo_id,
            403
        );
    }

    protected function validarFiltrosListadoAcademico(): void
    {
        if (
            $this->gradoListadoAcademico !== ''
            && !array_key_exists(
                $this->gradoListadoAcademico,
                $this->getGradosListadoAcademico()
            )
        ) {
            throw ValidationException::withMessages([
                'gradoListadoAcademico' =>
                    'Seleccione un grado válido.',
            ]);
        }

        if (
            $this->cursoListadoAcademico !== ''
            && !array_key_exists(
                $this->cursoListadoAcademico,
                $this->getCursosListadoAcademico()
            )
        ) {
            throw ValidationException::withMessages([
                'cursoListadoAcademico' =>
                    'Seleccione un curso válido.',
            ]);
        }
    }

    protected function contextoListadoAcademico(): array
    {
        return [
            'sede_id' => $this->sede_id,
            'periodo_lectivo_id' => $this->periodo_lectivo_id,
            'reporte' => $this->reporteSeleccionado,
            'grado' => $this->gradoListadoAcademico,
            'curso' => $this->cursoListadoAcademico,
        ];
    }

    public function generarListadoAcademico(): void
    {
        $this->resultadoListadoAcademico = null;

        $this->autorizarListadoAcademico();
        $this->validarFiltrosListadoAcademico();

        $service = app(ListadosAcademicosService::class);

        $grado = $this->gradoListadoAcademico !== ''
            ? $this->gradoListadoAcademico
            : null;

        $cursoId = $this->cursoListadoAcademico !== ''
            ? (int) $this->cursoListadoAcademico
            : null;

        $datos = match ($this->reporteSeleccionado) {
            'listado_estudiantes' =>
                $service->listadoEstudiantes(
                    $this->sede_id,
                    $this->periodo_lectivo_id,
                    $grado,
                    $cursoId
                ),

            'listado_acudientes' =>
                $service->listadoAcudientes(
                    $this->sede_id,
                    $this->periodo_lectivo_id,
                    $grado,
                    $cursoId
                ),
        };

        $datos['contexto'] = $this->contextoListadoAcademico();

        $this->resultadoListadoAcademico = $datos;
    }

    public function exportarListadoAcademico(): ?StreamedResponse
    {
        $this->autorizarListadoAcademico();
        $this->validarFiltrosListadoAcademico();

        if (
            $this->resultadoListadoAcademico === null
            || ($this->resultadoListadoAcademico['contexto'] ?? [])
                !== $this->contextoListadoAcademico()
        ) {
            $this->resultadoListadoAcademico = null;

            Notification::make()
                ->title('Genere primero la vista previa del reporte.')
                ->warning()
                ->send();

            return null;
        }

        $nombre = $this->reporteSeleccionado === 'listado_estudiantes'
            ? 'listado_estudiantes'
            : 'listado_acudientes';

        $nombreArchivo = $nombre
            . '_' . \Illuminate\Support\Str::slug($this->nombreSede, '_', null)
            . '_' . now()->format('d-m-Y')
            . '.xlsx';

        return app(
            ExportarListadosAcademicosExcelService::class
        )->exportar(
            $this->resultadoListadoAcademico,
            $nombreArchivo
        );
    }
}