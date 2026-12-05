<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('ssa_registry')->nullable()->after('institution')->comment('Registro SSA del médico');
            $table->text('professional_statement')->nullable()->after('ssa_registry')->comment('Texto legal default para informes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ssa_registry', 'professional_statement']);
        });
    }
};
