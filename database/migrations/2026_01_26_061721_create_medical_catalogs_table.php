<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_catalogs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code', 50)->index();
            $table->text('description');
            $table->enum('type', ['CIE10', 'CIE11', 'PERSONAL'])->index();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            // Composite index for fast searching
            $table->index(['type', 'code']);
        });

        // Full-text index for description search (MySQL only)
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('medical_catalogs', function (Blueprint $table) {
                $table->fullText(['description', 'code'], 'medical_catalogs_search_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_catalogs');
    }
};
