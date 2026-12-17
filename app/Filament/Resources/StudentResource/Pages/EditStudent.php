<?php

namespace App\Filament\Resources\StudentResource\Pages;


use App\Models\Guardian;
use App\Services\Estudiantes\IndependenciaAcudientesService;
use App\Services\Estudiantes\EliminarEstudianteService;
use App\Services\Estudiantes\ProteccionCamposService;


use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Resources\StudentResource;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class EditStudent extends EditRecord
{
    protected static string $resource = StudentResource::class;
    protected static string $view = 'filament.resources.student-resource.pages.edit-student';
    protected ?string $maxContentWidth = 'full';

    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);


        $campos = [];

        foreach ($exception->validator->failed() as $campo => $reglas) {
            $esObligatorio = collect(array_keys($reglas))
                ->contains(fn ($regla) => str_starts_with($regla, 'Required'));

            if (! $esObligatorio) {
                continue;
            }

            $nombre = \Illuminate\Support\Str::after($campo, 'data.');

            $componente = $this->form->getFlatFields()[$nombre] ?? null;

            $etiqueta = $componente?->getLabel()
                ?: ucfirst(str_replace('_', ' ', $nombre));

            $tipos = [
                'g_padre_' => 'Padre',
                'g_madre_' => 'Madre',
                'g_acudiente_' => 'Acudiente',
                'g_deudor_economico_' => 'Deudor',
            ];

            foreach ($tipos as $prefijo => $tipo) {
                if (str_starts_with($nombre, $prefijo)) {
                    if ($nombre === $prefijo . 'correo') {
                        $etiqueta = 'Correo';
                    }

                    $etiqueta .= " ({$tipo})";

                    break;
                }
            }

            $campos[] = $etiqueta;
        }

        if (empty($campos)) {
            return;
        }

        Notification::make()
            ->title('Campos obligatorios pendientes')
            ->body(implode(', ', array_unique($campos)))
            ->danger()
            ->persistent()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->using(function ($record): bool {
                    return app(EliminarEstudianteService::class)
                        ->eliminar($record);
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $tipos  = ['padre', 'madre', 'acudiente', 'deudor_economico'];
        $fields = [
            'user_id',
            'nombre',
            'telefono',
            'tipo_documento',
            'documento',
            'lugar_trabajo',
            'correo',
            'direccion',
        ];

        foreach ($tipos as $tipo) {
            /*
            * Primero busca mediante la relación nueva guardian_student.
            */
            $guardian = $this->record->guardians()
                ->wherePivot('tipo', $tipo)
                ->wherePivot('estado', 'activo')
                ->first();

            /*
            * Compatibilidad con acudientes antiguos asociados
            * mediante guardians.student_id y guardians.tipo.
            */
            if (!$guardian) {
                $guardian = Guardian::query()
                    ->where('student_id', $this->record->id)
                    ->where('tipo', $tipo)
                    ->where(function ($query) {
                        $query
                            ->whereNull('estado')
                            ->orWhere('estado', 'activo');
                    })
                    ->first();
            }

            foreach ($fields as $field) {
                $data["g_{$tipo}_{$field}"] = $guardian?->{$field} ?? null;
            }
        }

        return $data;
    }

    protected function handleRecordUpdate(
        Model $record,
        array $data
    ): Model {
        $record->fill($data);

        app(ProteccionCamposService::class)
            ->registrarCambiosManuales($record);

        $record->save();

        return $record;
    }

    protected function afterSave(): void
    {
        DB::transaction(function () {
            $this->saveGuardians();
        });
    }

    private function saveGuardians(): void
    {
        $independencia = app(IndependenciaAcudientesService::class);

        $tipos = ['deudor_economico', 'padre', 'madre', 'acudiente'];

        $fields = [
            'user_id',
            'nombre',
            'telefono',
            'tipo_documento',
            'documento',
            'lugar_trabajo',
            'correo',
            'direccion',
        ];

        foreach ($tipos as $tipo) {
            $guardianData = [];

            foreach ($fields as $field) {
                $guardianData[$field] =
                    $this->data["g_{$tipo}_{$field}"] ?? null;
            }

            if (empty($guardianData['nombre'])) {
                continue;
            }

            $documento = trim((string) ($guardianData['documento'] ?? ''));

            if ($documento === '') {
                $documento = 'TEMP-' . strtoupper($tipo) . '-' . $this->record->id;
            }

            $guardianData['documento'] = $documento;

            /*
            |--------------------------------------------------------------------------
            | Buscar la relación actual del estudiante y tipo
            |--------------------------------------------------------------------------
            */

            $relaciones = DB::table('guardian_student')
                ->where('student_id', $this->record->id)
                ->where('tipo', $tipo)
                ->where('estado', 'activo')
                ->lockForUpdate()
                ->get();

            if ($relaciones->count() > 1) {
                throw new \RuntimeException(
                    'Existen múltiples relaciones activas para el tipo ' . $tipo
                );
            }

            $relacionActual = $relaciones->first();

            $guardian = $relacionActual
                ? Guardian::query()
                    ->lockForUpdate()
                    ->findOrFail($relacionActual->guardian_id)
                : null;

            /*
            |--------------------------------------------------------------------------
            | Compatibilidad con registros antiguos
            |--------------------------------------------------------------------------
            */

            if (!$guardian) {
                $guardian = Guardian::query()
                    ->where('student_id', $this->record->id)
                    ->where('tipo', $tipo)
                    ->whereDoesntHave('students', function ($query) use ($tipo) {
                        $query->where('guardian_student.tipo', $tipo)
                            ->where('guardian_student.estado', 'inactivo');
                    })
                    ->where(function ($query) {
                        $query
                            ->whereNull('estado')
                            ->orWhere('estado', 'activo');
                    })
                    ->lockForUpdate()
                    ->first();
            }

            /*
            |--------------------------------------------------------------------------
            | Proteger registros compartidos
            |--------------------------------------------------------------------------
            */

            if (
                $guardian
                && $independencia->requiereCopiaIndependiente(
                    $guardian,
                    $this->record,
                    $tipo
                )
            ) {
                $guardian = $independencia->crearCopiaIndependiente(
                    $guardian,
                    $this->record,
                    $tipo
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Guardar registro independiente
            |--------------------------------------------------------------------------
            */

            if (!$guardian) {
                $guardian = new Guardian();
            }

            $guardian->fill(array_merge($guardianData, [
                'student_id' => $this->record->id,
                'tipo' => $tipo,
                'estado' => 'activo',
            ]));

            app(ProteccionCamposService::class)
                ->registrarCambiosManuales($guardian);

            $guardian->save();

            /*
            |--------------------------------------------------------------------------
            | Conservar o crear la relación correspondiente
            |--------------------------------------------------------------------------
            */

            if ($relacionActual) {
                if ((int) $relacionActual->guardian_id !== (int) $guardian->id) {
                    DB::table('guardian_student')
                        ->where('id', $relacionActual->id)
                        ->update([
                            'guardian_id' => $guardian->id,
                            'updated_at' => now(),
                        ]);
                }
            } else {
                DB::table('guardian_student')->insert([
                    'guardian_id' => $guardian->id,
                    'student_id' => $this->record->id,
                    'tipo' => $tipo,
                    'estado' => 'activo',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function generarDocumento(string $tipo): void
    {
        $this->record->documentos()->updateOrCreate(
            ['tipo' => $tipo],
            [
                'student_codigo' => $this->record->codigo,
                'generado_at'    => now(),
                'generado_por'   => Auth::user()->name ?? 'Administrador',
            ]
        );

        $this->fillForm();
    }
}