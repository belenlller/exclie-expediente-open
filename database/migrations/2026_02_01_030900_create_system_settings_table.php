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
        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique()->index();
                $table->longText('value')->nullable();
                $table->string('type')->default('string'); // string, json, boolean, encrypted, number
                $table->text('description')->nullable();
                $table->boolean('is_encrypted')->default(false);
                $table->boolean('is_system')->default(false);
                $table->string('category')->default('general');
                $table->timestamps();

                // Indexes for better query performance
                $table->index('category');
                $table->index(['is_system', 'category']);
                $table->index('is_encrypted');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
