<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dermatomes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->enum('region', ['trigeminal', 'cervical', 'toracic', 'lumbar', 'sacro']);
            $table->boolean('spinal')->default(true);
            $table->string('description', 255);
            $table->string('description_anterior', 255)->nullable();
            $table->string('description_posterior', 255)->nullable();
            $table->json('covers')->nullable();
            $table->string('fill_color', 7)->nullable();
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->index(['region', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dermatomes');
    }
};
