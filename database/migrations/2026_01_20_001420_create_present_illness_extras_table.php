<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('present_illness_extras', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('present_illness_id')->constrained('present_illnesses')->cascadeOnDelete();
            $table->longText('details')->nullable();
            $table->timestamps();

            $table->unique('present_illness_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('present_illness_extras');
    }
};
