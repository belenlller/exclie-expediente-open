<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_offices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('schedule')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('medical_client_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_offices');
    }
};
