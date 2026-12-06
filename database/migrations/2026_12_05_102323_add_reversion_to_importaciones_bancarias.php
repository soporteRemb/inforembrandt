<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Control y auditoría de importaciones bancarias
        |--------------------------------------------------------------------------
        */

        Schema::table(
            'historial_operaciones_bancarias',
            function (Blueprint $table) {
                $table->string('estado', 30)
                    ->nullable();

                $table->decimal('total_importado', 15, 2)
                    ->nullable();

                $table->timestamp('reversado_en')
                    ->nullable();

                $table->unsignedBigInteger('reversado_por')
                    ->nullable();

                $table->text('motivo_reversion')
                    ->nullable();
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Vinculación de pagos bancarios con su importación
        |--------------------------------------------------------------------------
        */

        Schema::table(
            'pagos_bancarios',
            function (Blueprint $table) {
                $table->unsignedBigInteger(
                    'historial_operacion_bancaria_id'
                )->nullable();

                $table->foreign(
                    'historial_operacion_bancaria_id',
                    'pagos_bancarios_historial_fk'
                )
                    ->references('id')
                    ->on('historial_operaciones_bancarias')
                    ->restrictOnDelete();

                $table->timestamp('reversado_en')
                    ->nullable();

                $table->unsignedBigInteger('reversado_por')
                    ->nullable();
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Protección contra duplicados de pagos vigentes
        |--------------------------------------------------------------------------
        */

        Schema::table(
            'pagos_bancarios',
            function (Blueprint $table) {
                $table->string('no_pago_vigente', 191)
                    ->storedAs(
                        'CASE WHEN reversado_en IS NULL '
                        . 'THEN no_pago ELSE NULL END'
                    );

                $table->unique(
                    'no_pago_vigente',
                    'pagos_bancarios_no_pago_vigente_unique'
                );
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Retirar restricción anterior después de crear la nueva
        |--------------------------------------------------------------------------
        */

        Schema::table(
            'pagos_bancarios',
            function (Blueprint $table) {
                $table->dropUnique(
                    'pagos_bancarios_no_pago_unique'
                );

                $table->index(
                    'no_pago',
                    'pagos_bancarios_no_pago_idx'
                );
            }
        );
    }

    public function down(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Restaurar protección original contra duplicados
        |--------------------------------------------------------------------------
        */

        Schema::table(
            'pagos_bancarios',
            function (Blueprint $table) {
                $table->unique(
                    'no_pago',
                    'pagos_bancarios_no_pago_unique'
                );
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Retirar campos de reversión bancaria
        |--------------------------------------------------------------------------
        */

        Schema::table(
            'pagos_bancarios',
            function (Blueprint $table) {
                $table->dropUnique(
                    'pagos_bancarios_no_pago_vigente_unique'
                );

                $table->dropIndex(
                    'pagos_bancarios_no_pago_idx'
                );

                $table->dropForeign(
                    'pagos_bancarios_historial_fk'
                );

                $table->dropColumn('no_pago_vigente');
            }
        );

        Schema::table(
            'pagos_bancarios',
            function (Blueprint $table) {
                $table->dropColumn([
                    'historial_operacion_bancaria_id',
                    'reversado_en',
                    'reversado_por',
                ]);
            }
        );

        Schema::table(
            'historial_operaciones_bancarias',
            function (Blueprint $table) {
                $table->dropColumn([
                    'estado',
                    'total_importado',
                    'reversado_en',
                    'reversado_por',
                    'motivo_reversion',
                ]);
            }
        );
    }
};