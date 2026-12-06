<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'pagos_bancarios_ordenes_trazabilidad',
            function (Blueprint $table) {
                $table->id();

                $table->unsignedBigInteger('pago_bancario_id');
                $table->unsignedBigInteger('orden_pago_id');

                $table->json('estado_anterior');
                $table->json('estado_posterior');

                $table->timestamp('created_at')->useCurrent();

                /*
                |--------------------------------------------------------------------------
                | Claves foráneas
                |--------------------------------------------------------------------------
                */

                $table->foreign(
                    'pago_bancario_id',
                    'pb_trazabilidad_pago_fk'
                )
                    ->references('id')
                    ->on('pagos_bancarios')
                    ->restrictOnDelete();

                $table->foreign(
                    'orden_pago_id',
                    'pb_trazabilidad_orden_fk'
                )
                    ->references('id')
                    ->on('ordenes_pago')
                    ->restrictOnDelete();

                /*
                |--------------------------------------------------------------------------
                | Índices
                |--------------------------------------------------------------------------
                */

                $table->unique(
                    [
                        'pago_bancario_id',
                        'orden_pago_id',
                    ],
                    'pb_trazabilidad_pago_orden_unique'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'pagos_bancarios_ordenes_trazabilidad'
        );
    }
};