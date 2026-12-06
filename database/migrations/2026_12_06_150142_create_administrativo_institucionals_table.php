<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrativos_institucionales', function (Blueprint $table) {
            $table->id();
            $table->string('cargo', 60)->unique();
            $table->string('nombre', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrativos_institucionales');
    }
};