<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Verificar que no existan asociaciones ambiguas.
        $ambiguos = DB::table('student_documentos as sd')
            ->join('students as s', 's.codigo', '=', 'sd.student_codigo')
            ->groupBy('sd.id')
            ->havingRaw('COUNT(s.id) > 1')
            ->pluck('sd.id');

        if ($ambiguos->isNotEmpty()) {
            throw new \RuntimeException(
                'Existen documentos con múltiples estudiantes asociados. '
                . 'Se requiere una revisión antes de continuar.'
            );
        }

        // Agregar la referencia al registro individual del estudiante.
        Schema::table('student_documentos', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')
                ->nullable()
                ->after('id');
        });

        // Asociar los documentos históricos sin alterar sus fechas.
        DB::statement("
            UPDATE student_documentos AS sd
            INNER JOIN students AS s
                ON s.codigo = sd.student_codigo
            SET
                sd.student_id = s.id,
                sd.generado_at = sd.generado_at,
                sd.updated_at = sd.updated_at
            WHERE sd.student_id IS NULL
        ");

        // Permitir formatos independientes para cada periodo lectivo.
        Schema::table('student_documentos', function (Blueprint $table) {
            $table->unique(
                ['student_id', 'tipo'],
                'student_documentos_student_id_tipo_unique'
            );
        });

        Schema::table('student_documentos', function (Blueprint $table) {
            $table->dropUnique(
                'student_documentos_student_codigo_tipo_unique'
            );

            $table->index(
                'student_codigo',
                'student_documentos_student_codigo_index'
            );
        });
    }

    public function down(): void
    {
        // Impedir una reversión que genere conflictos entre años.
        $duplicados = DB::table('student_documentos')
            ->select('student_codigo', 'tipo')
            ->groupBy('student_codigo', 'tipo')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicados->isNotEmpty()) {
            throw new \RuntimeException(
                'No se puede revertir la migración porque existen '
                . 'formatos del mismo estudiante en diferentes periodos.'
            );
        }

        Schema::table('student_documentos', function (Blueprint $table) {
            $table->unique(
                ['student_codigo', 'tipo'],
                'student_documentos_student_codigo_tipo_unique'
            );
        });

        Schema::table('student_documentos', function (Blueprint $table) {
            $table->dropUnique(
                'student_documentos_student_id_tipo_unique'
            );

            $table->dropIndex(
                'student_documentos_student_codigo_index'
            );

            $table->dropColumn('student_id');
        });
    }
};