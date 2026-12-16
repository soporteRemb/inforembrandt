<?php

namespace App\Filament\Pages;

use App\Models\PeriodoLectivo;
use App\Models\Sede;
use App\Services\Reportes\CatalogoReportes;
use App\Traits\HasPagePermissions;
use Filament\Pages\Page;
use App\Filament\Pages\Reportes\Concerns\HasResumenIngresos;
use App\Filament\Pages\Reportes\Concerns\HasHistorialBancario;
use App\Filament\Pages\Reportes\Concerns\HasEstudiantesMatriculados;
use App\Filament\Pages\Reportes\Concerns\HasListadosAcademicos;
use Livewire\Attributes\Locked;

class Reportes extends Page
{
    use HasPagePermissions;
    use HasResumenIngresos;
    use HasHistorialBancario;
    use HasEstudiantesMatriculados;
    use HasListadosAcademicos;

    protected static ?string $viewPermission = 'ver_reportes';

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'Financiero';

    protected static ?string $navigationLabel = 'Reportes';

    protected static ?string $title = 'Reportes';

    protected static ?int $navigationSort = 3;

    protected static string $view = 'filament.pages.reportes';

    protected static ?string $slug = 'reportes';

    /*
    |--------------------------------------------------------------------------
    | CONTEXTO ACTIVO
    |--------------------------------------------------------------------------
    */

    #[Locked]
    public ?int $sede_id = null;

    #[Locked]
    public ?int $periodo_lectivo_id = null;

    #[Locked]
    public string $nombreSede = '';

    #[Locked]
    public string $nombrePeriodo = '';

    /*
    |--------------------------------------------------------------------------
    | SELECCIÓN DE REPORTES
    |--------------------------------------------------------------------------
    */

    public ?string $reporteSeleccionado = null;

    public function getReportesDisponibles(): array
    {
        return CatalogoReportes::disponibles();
    }

    public function updatedReporteSeleccionado(): void
    {
        $this->limpiarResumenIngresos();
        $this->limpiarHistorialBancario();
        $this->limpiarEstudiantesMatriculados();
        $this->limpiarListadosAcademicos();
    }
    /*
    |--------------------------------------------------------------------------
    | CARGA INICIAL
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        $this->cargarContexto();
    }

    protected function cargarContexto(): void
    {
        $this->sede_id = null;
        $this->periodo_lectivo_id = null;
        $this->nombreSede = '';
        $this->nombrePeriodo = '';
        $sedeId = (int) session('sede_id');
        $anioActivo = session('anio');

        $sede = Sede::query()
            ->where('id', $sedeId)
            ->where('activa', true)
            ->first();

        if (! $sede) {
            return;
        }

        $periodo = PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->when(
                $anioActivo,
                fn ($query) => $query->where(
                    'nombre',
                    (string) $anioActivo
                ),
                fn ($query) => $query->where(
                    'id',
                    (int) session('periodo_lectivo_id')
                )
            )
            ->first();

        if (! $periodo) {
            return;
        }

        $this->sede_id = (int) $sede->id;
        $this->periodo_lectivo_id = (int) $periodo->id;
        $this->nombreSede = (string) $sede->nombre;
        $this->nombrePeriodo = (string) $periodo->nombre;
    }
}