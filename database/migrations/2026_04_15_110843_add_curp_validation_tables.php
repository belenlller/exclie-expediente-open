<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->timestamp('curp_verified_at')->nullable()->after('curp');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('curp', 18)->nullable()->after('email');
            $table->timestamp('curp_verified_at')->nullable()->after('curp');
        });

        Schema::create('curp_validations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('curp', 18)->index();
            $table->enum('status', ['valid', 'invalid', 'error'])->default('error');
            $table->json('response')->nullable();
            $table->string('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curp_validations');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['curp', 'curp_verified_at']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('curp_verified_at');
        });
    }
};
