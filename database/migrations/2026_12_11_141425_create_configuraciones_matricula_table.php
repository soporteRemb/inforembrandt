<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuraciones_matricula', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sede_id')
                ->unique()
                ->constrained('sedes')
                ->restrictOnDelete();

            $table->foreignId('periodo_destino_id')
                ->constrained('periodos_lectivos')
                ->restrictOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones_matricula');
    }
};