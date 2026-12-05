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
        Schema::create('consultation_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')
                ->constrained()
                ->onDelete('cascade');
            $table->string('path');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('consultation_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consultation_images');
    }
};
