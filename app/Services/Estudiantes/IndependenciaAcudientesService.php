<?php

namespace App\Services\Estudiantes;

use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class IndependenciaAcudientesService
{
    public function perteneceAOtroPeriodo(
        Guardian $guardian,
        Student $student
    ): bool {
        $estudiantesIds = DB::table('guardian_student')
            ->where('guardian_id', $guardian->id)
            ->pluck('student_id');

        if ($guardian->student_id) {
            $estudiantesIds->push($guardian->student_id);
        }

        return Student::query()
            ->whereIn('id', $estudiantesIds->unique()->values())
            ->where(function ($query) use ($student) {
                $query
                    ->where('periodo_lectivo_id', '!=', $student->periodo_lectivo_id)
                    ->orWhereNull('periodo_lectivo_id')
                    ->orWhere('sede_id', '!=', $student->sede_id)
                    ->orWhereNull('sede_id');
            })
            ->exists();
    }

    public function crearCopiaIndependiente(
        Guardian $guardian,
        Student $student,
        string $tipo
    ): Guardian {
        $copia = $guardian->replicate();

        $copia->student_id = $student->id;
        $copia->tipo = $tipo;
        $copia->estado = 'activo';

        $copia->save();

        return $copia;
    }

    public function requiereCopiaIndependiente(
        Guardian $guardian,
        Student $student,
        string $tipo
    ): bool {
        if (
            (int) $guardian->student_id !== (int) $student->id
            || $guardian->tipo !== $tipo
        ) {
            return true;
        }

        return DB::table('guardian_student')
            ->where('guardian_id', $guardian->id)
            ->where(function ($query) use ($student, $tipo) {
                $query
                    ->where('student_id', '!=', $student->id)
                    ->orWhere('tipo', '!=', $tipo);
            })
            ->exists();
    }
}