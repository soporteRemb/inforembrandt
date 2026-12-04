<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->json('campos_protegidos')->nullable();
        });

        Schema::table('guardians', function (Blueprint $table) {
            $table->json('campos_protegidos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropColumn('campos_protegidos');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('campos_protegidos');
        });
    }
};