<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medications', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255)->index();
            $table->string('generic_name', 255)->nullable();
            $table->string('presentation', 100)->nullable(); // e.g., "Tabletas", "Jarabe"
            $table->string('concentration', 100)->nullable(); // e.g., "500mg", "250mg/5ml"
            $table->text('notes')->nullable();
            $table->timestamps();

            // Composite index for fast searching within organization
            $table->index(['organization_id', 'name']);
            $table->unique(['organization_id', 'name']); // Prevent duplicates per organization
        });

        // Full-text index for medication search (MySQL only)
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('medications', function (Blueprint $table) {
                $table->fullText(['name', 'generic_name'], 'medications_search_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('medications');
    }
};
