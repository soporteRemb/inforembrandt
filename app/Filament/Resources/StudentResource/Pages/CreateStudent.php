<?php

namespace App\Filament\Resources\StudentResource\Pages;

use App\Filament\Resources\StudentResource;
use Filament\Resources\Pages\CreateRecord;
use App\Models\Guardian;
use Illuminate\Support\Facades\DB;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;
    protected ?string $maxContentWidth = 'full';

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
