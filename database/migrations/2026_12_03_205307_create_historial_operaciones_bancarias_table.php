<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historial_operaciones_bancarias', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('sede_id');
            $table->unsignedBigInteger('periodo_lectivo_id');

            $table->unsignedBigInteger('usuario_id');
            $table->string('nombre_usuario', 255);

            $table->string('tipo_operacion', 50);
            $table->string('nombre_archivo', 255)->nullable();

            $table->unsignedInteger('cantidad_registros')->default(0);

            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['sede_id', 'periodo_lectivo_id', 'created_at'],
                'historial_bancario_contexto_fecha_idx'
            );

            $table->index('usuario_id');
            $table->index('tipo_operacion');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_operaciones_bancarias');
    }
};