<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_bancarios', function (Blueprint $table) {
            $table->id();

            $table->foreignId('operacion_pago_id')
                ->unique()
                ->constrained('operaciones_pago')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            // Información original suministrada por el banco.
            $table->string('id_banco', 191);
            $table->string('no_pago', 191)->unique();
            $table->dateTime('fecha');
            $table->decimal('total', 15, 2);
            $table->string('id_cliente', 100);
            $table->string('nombre_cliente', 255)->nullable();
            $table->string('apellido_cliente', 255)->nullable();
            $table->string('campo1', 100);
            $table->string('campo2', 100);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_bancarios');
    }
};