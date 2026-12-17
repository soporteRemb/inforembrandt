<?php

namespace App\Filament\Resources\StudentResource\Pages;

use App\Filament\Resources\StudentResource;
use Filament\Resources\Pages\CreateRecord;
use App\Models\Guardian;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;
    protected static string $view = 'filament.resources.student-resource.pages.create-student';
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

    protected function afterCreate(): void
    {
        DB::transaction(function () {
            $tipos = [
                'padre',
                'madre',
                'acudiente',
                'deudor_economico',
            ];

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

                $documento = trim(
                    (string) ($guardianData['documento'] ?? '')
                );

                if ($documento === '') {
                    $documento = 'TEMP-'
                        . strtoupper($tipo)
                        . '-'
                        . $this->record->id;
                }

                $guardianData['documento'] = $documento;

                $guardian = Guardian::create(
                    array_merge($guardianData, [
                        'student_id' => $this->record->id,
                        'tipo' => $tipo,
                        'estado' => 'activo',
                    ])
                );

                DB::table('guardian_student')->updateOrInsert(
                    [
                        'guardian_id' => $guardian->id,
                        'student_id' => $this->record->id,
                        'tipo' => $tipo,
                    ],
                    [
                        'estado' => 'activo',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        });
    }
}
