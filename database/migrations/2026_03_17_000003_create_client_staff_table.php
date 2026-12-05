<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained('client_offices')->nullOnDelete();
            $table->string('staff_role'); // recepcionista, enfermero, auxiliar, administrador, otro
            $table->string('position_title')->nullable();
            $table->boolean('is_active')->default(true);
            $table->date('hired_at')->nullable();
            $table->date('terminated_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['medical_client_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_staff');
    }
};
