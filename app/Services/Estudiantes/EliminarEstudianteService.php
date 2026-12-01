<?php

namespace App\Services\Estudiantes;

use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;

class EliminarEstudianteService
{
    public function eliminar(Student $estudiante): bool
    {
        try {
            return DB::transaction(
                fn () => (bool) $estudiante->delete()
            );
        } catch (QueryException $e) {
            /*
            |--------------------------------------------------------------------------
            | Controlar restricciones de eliminación
            |--------------------------------------------------------------------------
            */

            if ((int) ($e->errorInfo[1] ?? 0) !== 1451) {
                throw $e;
            }

            $dependencia = $this->identificarDependencia($e);

            Notification::make()
                ->danger()
                ->title('No es posible eliminar el estudiante')
                ->body(
                    "El estudiante tiene registros asociados en {$dependencia}.\n\n"
                    . 'Puede cambiar su estado a Inactivo para retirarlo '
                    . 'de los procesos operativos sin perder su información histórica.'
                )
                ->persistent()
                ->send();

            return false;
        }
    }

    private function identificarDependencia(QueryException $e): string
    {
        $restricciones = [
            'acuerdos_pago_estudiantes_student_id_foreign'
                => 'acuerdos de pago',

            'extractos_estudiantes_student_id_foreign'
                => 'extractos financieros',

            'movimientos_cartera_estudiante_student_id_foreign'
                => 'movimientos de cartera',

            'operaciones_pago_student_id_foreign'
                => 'operaciones de pago',

            'ordenes_pago_detalles_student_id_foreign'
                => 'órdenes de pago',

            'recibos_pago_student_id_foreign'
                => 'recibos de pago',

            'saldos_favor_estudiantes_student_id_foreign'
                => 'saldos a favor',
        ];

        $mensaje = $e->errorInfo[2] ?? $e->getMessage();

        foreach ($restricciones as $restriccion => $descripcion) {
            if (str_contains($mensaje, $restriccion)) {
                return $descripcion;
            }
        }

        return 'otros módulos del sistema';
    }
}