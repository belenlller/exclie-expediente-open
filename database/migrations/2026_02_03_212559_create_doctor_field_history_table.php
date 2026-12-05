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
        Schema::create('doctor_field_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('organization_id')->constrained()->onDelete('cascade');
            $table->string('field_name', 50); // 'visit_kind', 'reason', etc.
            $table->string('field_value', 191);
            $table->integer('usage_count')->default(1);
            $table->timestamp('last_used_at')->useCurrent();
            $table->timestamps();

            // Índices para búsqueda rápida
            $table->index(['user_id', 'field_name', 'last_used_at']);
            $table->unique(['user_id', 'organization_id', 'field_name', 'field_value'], 'unique_field_history');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_field_history');
    }
};
