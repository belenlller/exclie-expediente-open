<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('action_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('action', ['granted', 'revoked', 'role_changed', 'permissions_updated']);
            $table->string('role')->nullable();
            $table->json('permissions')->nullable();
            $table->text('notes')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'created_at']);
            $table->index(['doctor_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_access_logs');
    }
};
