<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observation_types', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code', 80)->unique();
            $table->string('name', 160);
            $table->string('unit', 30)->nullable();
            $table->enum('value_type', ['number', 'text', 'json'])->default('number');
            $table->string('specialty_code', 50)->nullable()->index();
            $table->enum('chart_hint', ['line', 'bar', 'table', 'none'])->default('line');
            $table->json('normal_ranges')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observation_types');
    }
};
