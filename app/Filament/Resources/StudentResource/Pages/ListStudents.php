<?php

namespace App\Filament\Resources\StudentResource\Pages;

use App\Filament\Resources\StudentResource;
use App\Models\AsignacionCostosEstudiante;
use App\Models\Course;
use App\Models\PeriodoLectivo;
use App\Services\Financiero\AsignacionCostosEstudianteService;
use Filament\Actions;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListStudents extends ListRecords
{
    protected static string $resource = StudentResource::class;

    protected function applyGlobalSearchToTableQuery(Builder $query): Builder
    {
        $search = $this->getTableSearch();

        if (blank($search)) {
            return $query;
        }

        foreach ($this->extractTableSearchWords($search) as $word) {
            $query->where(function (Builder $query) use ($word): void {
                $query->where('students.codigo', 'like', "%{$word}%")
                    ->orWhere('students.documento', 'like', "%{$word}%")
                    ->orWhere('students.primer_nombre', 'like', "%{$word}%")
                    ->orWhere('students.segundo_nombre', 'like', "%{$word}%")
                    ->orWhere('students.primer_apellido', 'like', "%{$word}%")
                    ->orWhere('students.segundo_apellido', 'like', "%{$word}%");
            });
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('asignarCostosMasivamente')
                ->label('Asignar costos masivamente')
                ->icon('heroicon-o-calculator')
                ->color('info')
                ->outlined()
                ->visible(fn () => $this->puedeAsignarCostos())
                ->modalHeading('Asignar costos masivamente')
                ->modalDescription('Solo se asignarán costos iniciales a estudiantes activos sin asignación individual. No se generarán causaciones.')
                ->modalSubmitActionLabel('Asignar costos')
                ->form([
                    Placeholder::make('contexto')->label('Sede y periodo lectivo')
                        ->content(fn () => $this->periodoAsignacion()?->sede?->nombre . ' - ' . $this->periodoAsignacion()?->nombre),
                    Select::make('grado')->label('Grado')->options(fn () => $this->gradosAsignacion())
                        ->default('todos')->required()->live(),
                    Placeholder::make('resumen')->label('Resumen')
                        ->content(function (Get $get): string {
                            if (! $this->periodoAsignacion()) return 'No hay periodo lectivo seleccionado.';
                            $query = $this->estudiantesAsignacion((string) ($get('grado') ?? 'todos'));
                            $total = (clone $query)->count();
                            $pendientes = $this->sinAsignacion($query)->count();
                            return "Activos: {$total} | Ya asignados: " . ($total - $pendientes) . " | Pendientes: {$pendientes}";
                        }),
                ])
                ->action(function (array $data): void {
                    abort_unless($this->puedeAsignarCostos(), 403);
                    $grado = (string) ($data['grado'] ?? 'todos');
                    abort_unless(array_key_exists($grado, $this->gradosAsignacion()), 422);
                    $query = $this->estudiantesAsignacion($grado);
                    $total = (clone $query)->count();
                    $resultado = ['asignado' => 0, 'omitido' => 0, 'inactivo' => 0, 'sin_configuracion' => 0, 'error' => 0];
                    $pendientes = $this->sinAsignacion($query);
                    $resultado['omitido'] = $total - (clone $pendientes)->count();
                    $servicio = app(AsignacionCostosEstudianteService::class);
                    $pendientes->chunkById(100, function ($estudiantes) use ($servicio, &$resultado) {
                        foreach ($estudiantes as $student) {
                            try {
                                $estado = $servicio->asignar($student, true);
                                $resultado[$estado]++;
                            } catch (\Throwable $e) {
                                report($e);
                                $resultado['error']++;
                            }
                        }
                    });
                    $mensaje = "Asignados: {$resultado['asignado']} | Omitidos: {$resultado['omitido']} | Sin configuración: {$resultado['sin_configuracion']} | Inactivos: {$resultado['inactivo']} | Errores: {$resultado['error']}";
                    $notification = Notification::make()->title('Asignación masiva finalizada')->body($mensaje);
                    if ($resultado['error'] || $resultado['sin_configuracion'] || $resultado['inactivo']) {
                        $notification->warning();
                    } else {
                        $notification->success();
                    }
                    $notification->send();
                }),
            Actions\CreateAction::make(),
        ];
    }

    private function puedeAsignarCostos(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user();
        // Operación masiva financiera: restringida inicialmente a roles administrativos.
        return (bool) ($user && $user->hasAnyRole(['admin', 'superadmin', 'sistemas']) && $this->periodoAsignacion());
    }

    private function periodoAsignacion(): ?PeriodoLectivo
    {
        $sede = session('sede_id');
        if (! $sede) return null;
        return PeriodoLectivo::where('sede_id', $sede)->where('nombre', session('anio', date('Y')))->first();
    }

    private function gradosAsignacion(): array
    {
        $periodo = $this->periodoAsignacion();
        if (! $periodo) return [];
        return ['todos' => 'Todos los grados'] + Course::where('sede_id', $periodo->sede_id)
            ->where('periodo_lectivo_id', $periodo->id)->distinct()->orderBy('grado')
            ->pluck('grado', 'grado')->map(fn ($grado) => $grado . '°')->all();
    }

    private function estudiantesAsignacion(string $grado): Builder
    {
        $periodo = $this->periodoAsignacion();
        abort_unless($periodo, 403);
        $query = StudentResource::getEloquentQuery()->where('students.sede_id', $periodo->sede_id)
            ->where('students.periodo_lectivo_id', $periodo->id)->where('students.estado', 'activo');
        if ($grado !== 'todos') {
            $query->whereHas('course', fn ($q) => $q->where('grado', $grado));
        }
        return $query;
    }

    private function sinAsignacion(Builder $query): Builder
    {
        return $query->whereNotExists(function ($subquery) {
            $subquery->selectRaw('1')->from((new AsignacionCostosEstudiante())->getTable())
                ->whereColumn('asignacion_costos_estudiantes.student_id', 'students.id')
                ->whereColumn('asignacion_costos_estudiantes.periodo_lectivo_id', 'students.periodo_lectivo_id');
        });
    }
}