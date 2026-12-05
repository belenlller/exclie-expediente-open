<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_team_members', function (Blueprint $table) {
            $table->id();

            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            // Principal doctor (the "maestro")
            $table->foreignId('principal_user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Team member (can be a doctor or staff)
            $table->foreignId('member_user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('status', 16)->default('active')->index(); // active|removed
            $table->timestamp('removed_at')->nullable();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('removed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['principal_user_id', 'member_user_id'], 'uq_doctor_team_principal_member');
            $table->index(['organization_id', 'principal_user_id', 'status'], 'idx_team_org_principal_status');
            $table->index(['organization_id', 'member_user_id', 'status'], 'idx_team_org_member_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_team_members');
    }
};
