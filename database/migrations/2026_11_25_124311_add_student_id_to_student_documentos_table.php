<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Leer las asociaciones históricas autorizadas para esta ejecución.
        $resoluciones = json_decode(
            getenv('STUDENT_DOCUMENTOS_RESOLUCIONES') ?: '{}',
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($resoluciones)) {
            throw new \RuntimeException(
                'El formato de las resoluciones de documentos no es válido.'
            );
        }

        // Identificar todas las asociaciones ambiguas antes de modificar la tabla.
        $ambiguos = DB::table('student_documentos as sd')
            ->join('students as s', 's.codigo', '=', 'sd.student_codigo')
            ->groupBy('sd.id')
            ->havingRaw('COUNT(s.id) > 1')
            ->pluck('sd.id');

        $asociacionesVerificadas = [];

        foreach ($ambiguos as $documentoId) {
            $resolucion = $resoluciones[$documentoId] ?? null;

            if (
                !is_array($resolucion)
                || !isset(
                    $resolucion['student_id'],
                    $resolucion['codigo'],
                    $resolucion['tipo'],
                    $resolucion['sede_id'],
                    $resolucion['periodo_lectivo_id']
                )
            ) {
                throw new \RuntimeException(
                    "El documento {$documentoId} tiene múltiples estudiantes "
                    . 'asociados y requiere una resolución explícita.'
                );
            }

            $documento = DB::table('student_documentos')
                ->where('id', $documentoId)
                ->where('student_codigo', $resolucion['codigo'])
                ->where('tipo', $resolucion['tipo'])
                ->first();

            $estudiante = DB::table('students')
                ->where('id', $resolucion['student_id'])
                ->where('codigo', $resolucion['codigo'])
                ->where('sede_id', $resolucion['sede_id'])
                ->where(
                    'periodo_lectivo_id',
                    $resolucion['periodo_lectivo_id']
                )
                ->first();

            if (!$documento || !$estudiante) {
                throw new \RuntimeException(
                    "La resolución del documento {$documentoId} no es válida."
                );
            }

            $asociacionesVerificadas[$documentoId] = $estudiante->id;
        }

        // Rechazar resoluciones sobrantes o correspondientes a otros entornos.
        if (array_diff_key($resoluciones, $asociacionesVerificadas)) {
            throw new \RuntimeException(
                'Existen resoluciones que no corresponden a documentos ambiguos.'
            );
        }

        // Agregar la referencia al registro individual del estudiante.
        Schema::table('student_documentos', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')
                ->nullable()
                ->after('id');
        });

        // Asociar únicamente los documentos con un estudiante inequívoco.
        DB::statement("
            UPDATE student_documentos AS sd
            INNER JOIN (
                SELECT codigo, MIN(id) AS student_id
                FROM students
                WHERE codigo IS NOT NULL
                GROUP BY codigo
                HAVING COUNT(*) = 1
            ) AS s ON s.codigo = sd.student_codigo
            SET
                sd.student_id = s.student_id,
                sd.generado_at = sd.generado_at,
                sd.updated_at = sd.updated_at
            WHERE sd.student_id IS NULL
        ");

        // Aplicar exclusivamente las asociaciones ambiguas verificadas.
        foreach ($asociacionesVerificadas as $documentoId => $studentId) {
            DB::table('student_documentos')
                ->where('id', $documentoId)
                ->update([
                    'student_id' => $studentId,
                    'generado_at' => DB::raw('generado_at'),
                    'updated_at' => DB::raw('updated_at'),
                ]);
        }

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