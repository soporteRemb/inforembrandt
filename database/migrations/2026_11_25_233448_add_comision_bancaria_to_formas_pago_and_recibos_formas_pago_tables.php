<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formas_pago', function (Blueprint $table) {
            $table->boolean('aplica_comision_bancaria')
                ->default(false);
        });

        Schema::table('recibos_formas_pago', function (Blueprint $table) {
            $table->decimal('porcentaje_comision', 7, 4)
                ->default(0);

            $table->decimal('valor_comision', 15, 2)
                ->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('recibos_formas_pago', function (Blueprint $table) {
            $table->dropColumn([
                'porcentaje_comision',
                'valor_comision',
            ]);
        });

        Schema::table('formas_pago', function (Blueprint $table) {
            $table->dropColumn('aplica_comision_bancaria');
        });
    }
};