<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
    protected ?bool $hasDatabaseTransactions = true;

   
    protected function beforeCreate(): void
    {
        $rolesSeleccionados = collect(
            $this->data['roles'] ?? []
        )
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $requiereFormulario = \Spatie\Permission\Models\Role::query()
            ->whereIn('id', $rolesSeleccionados)
            ->where(function ($query) {
                $query->where('name', 'temporal')
                    ->orWhereHas('permissions', function ($query) {
                        $query->where(
                            'name',
                            'diligenciar_formulario_pre_matricula'
                        );
                    });
            })
            ->exists();

        if (! $requiereFormulario) {
            return;
        }

        $sedeIds = collect($this->data['sedes'] ?? [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($sedeIds->count() !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'data.sedes' =>
                    'El usuario con formulario de pre-matrícula debe tener exactamente una sede asignada.',
            ]);
        }

        $existePeriodoActual = \App\Models\PeriodoLectivo::query()
            ->where('sede_id', $sedeIds->first())
            ->where('nombre', (string) now()->year)
            ->exists();

        if (! $existePeriodoActual) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'data.sedes' =>
                    'La sede seleccionada no tiene configurado el período lectivo '
                    . now()->year . '.',
            ]);
        }
    }
   
    protected function afterCreate(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Sincronizar roles seleccionados
        |--------------------------------------------------------------------------
        */

        $rolesSeleccionados = collect(
            $this->data['roles'] ?? []
        )
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $nombresRoles = \Spatie\Permission\Models\Role::query()
            ->whereIn('id', $rolesSeleccionados)
            ->pluck('name')
            ->all();

        $this->record->syncRoles(
            $nombresRoles
        );

        /*
        |--------------------------------------------------------------------------
        | Sincronizar tipo_usuario
        |--------------------------------------------------------------------------
        */

        $tipoUsuario = UserResource::tipoUsuarioDesdeRoles(
            $rolesSeleccionados
        );

        if ($tipoUsuario) {
            $this->record->forceFill([
                'tipo_usuario' => $tipoUsuario,
            ])->saveQuietly();
        }

        if (
            ! $this->record->hasRole('temporal')
            && ! $this->record->hasPermissionTo(
                'diligenciar_formulario_pre_matricula'
            )
        ) {
            return;
        }

        $sedeIds = collect($this->data['sedes'] ?? [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($sedeIds->count() !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'data.sedes' =>
                    'El usuario con formulario de pre-matrícula debe tener exactamente una sede asignada.',
            ]);
        }

        $sedeId = $sedeIds->first();

        $periodoLectivo = \App\Models\PeriodoLectivo::query()
            ->where('sede_id', $sedeId)
            ->where('nombre', (string) now()->year)
            ->first();

        if (! $periodoLectivo) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'data.sedes' =>
                    'La sede seleccionada no tiene configurado el período lectivo '
                    . now()->year . '.',
            ]);
        }

        $administrador = auth()->user();

        if (! $administrador) {
            throw new \RuntimeException(
                'No se pudo identificar al usuario que creó el acceso al formulario.'
            );
        }

        app(
            \App\Services\PreMatriculas\PreMatriculaService::class
        )->crearFormulario(
            usuarioTemporal: $this->record,
            sedeId: $sedeId,
            periodoLectivoId: $periodoLectivo->id,
            creadoPor: $administrador,
        );
    }

    

}