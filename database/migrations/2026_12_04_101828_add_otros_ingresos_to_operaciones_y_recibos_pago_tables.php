<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operaciones_pago', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')
                ->nullable()
                ->change();

            $table->string('nombre_persona', 255)
                ->nullable()
                ->after('student_id');

            $table->string('documento_persona', 50)
                ->nullable()
                ->after('nombre_persona');

            $table->string('grado_persona', 100)
                ->nullable()
                ->after('documento_persona');

            $table->string('curso_persona', 100)
                ->nullable()
                ->after('grado_persona');
        });

        Schema::table('recibos_pago', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')
                ->nullable()
                ->change();
        });
    }

    public function down(): void
    {
        if (
            DB::table('operaciones_pago')->whereNull('student_id')->exists()
            || DB::table('recibos_pago')->whereNull('student_id')->exists()
        ) {
            throw new \RuntimeException(
                'No se puede revertir la migración porque existen operaciones o recibos sin estudiante asociado.'
            );
        }

        Schema::table('recibos_pago', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')
                ->nullable(false)
                ->change();
        });

        Schema::table('operaciones_pago', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')
                ->nullable(false)
                ->change();

            $table->dropColumn([
                'nombre_persona',
                'documento_persona',
                'grado_persona',
                'curso_persona',
            ]);
        });
    }
};