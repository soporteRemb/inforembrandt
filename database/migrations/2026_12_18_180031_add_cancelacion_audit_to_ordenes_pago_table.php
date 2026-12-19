<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_pago', function (Blueprint $table) {
            $table->timestamp('cancelada_en')
                ->nullable()
                ->after('expira_en');

            $table->unsignedBigInteger('cancelada_por_user_id')
                ->nullable()
                ->after('cancelada_en');

            $table->string('origen_cancelacion', 30)
                ->nullable()
                ->after('cancelada_por_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_pago', function (Blueprint $table) {
            $table->dropColumn([
                'cancelada_en',
                'cancelada_por_user_id',
                'origen_cancelacion',
            ]);
        });
    }
};