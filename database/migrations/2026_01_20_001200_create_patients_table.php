<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->char('public_id', 26)->unique();
            $table->string('first_name', 100);
            $table->string('paternal_last_name', 100);
            $table->string('maternal_last_name', 100)->nullable();
            $table->enum('sex', ['M', 'F']);
            $table->date('birth_date')->nullable();
            $table->foreignId('birth_state_id')->nullable()->constrained('mx_states')->nullOnDelete();
            $table->char('curp', 18)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('mobile_phone', 20)->nullable();
            $table->string('home_phone', 20)->nullable();
            $table->string('marital_status', 50)->nullable();
            $table->string('blood_type', 5)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->string('referred_by', 100)->nullable();
            $table->string('affiliation', 100)->nullable();
            $table->string('dependency', 100)->nullable();

            $table->string('address_street', 191)->nullable();
            $table->string('address_ext_number', 20)->nullable();
            $table->string('address_int_number', 20)->nullable();
            $table->string('address_neighborhood', 191)->nullable();
            $table->char('address_postal_code', 5)->nullable();
            $table->foreignId('address_state_id')->nullable()->constrained('mx_states')->nullOnDelete();
            $table->foreignId('address_municipality_id')->nullable()->constrained('mx_municipalities')->nullOnDelete();
            $table->foreignId('mx_postal_code_id')->nullable()->constrained('mx_postal_codes')->nullOnDelete();
            $table->string('address_reference', 191)->nullable();

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Explicit index names to stay within MariaDB/MySQL identifier length limits.
            $table->index('organization_id', 'idx_patients_org');
            $table->index(
                ['organization_id', 'paternal_last_name', 'maternal_last_name', 'first_name'],
                'idx_patients_org_fullname'
            );
            $table->index(['organization_id', 'curp'], 'idx_patients_org_curp');
            $table->index(['organization_id', 'email'], 'idx_patients_org_email');
            $table->index('address_postal_code', 'idx_patients_addr_cp');
            // MariaDB allows multiple NULLs in UNIQUE indexes, so this supports “unique when present”.
            $table->unique(['organization_id', 'curp'], 'uq_patients_org_curp');
            $table->index(['organization_id', 'created_at'], 'idx_patients_org_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
