<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('paternal_last_name', 100);
            $table->string('maternal_last_name', 100)->nullable();
            $table->string('professional_license', 50)->nullable();
            $table->string('specialty', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->timestamps();

            $table->index('organization_id');
            $table->unique(['organization_id', 'professional_license']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctors');
    }
};
