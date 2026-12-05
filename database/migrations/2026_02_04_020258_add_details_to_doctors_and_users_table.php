<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            if (! Schema::hasColumn('doctors', 'logo_path')) {
                $table->string('logo_path')->nullable();
            }
            if (! Schema::hasColumn('doctors', 'signature_path')) {
                $table->string('signature_path')->nullable();
            }
            if (! Schema::hasColumn('doctors', 'professional_license')) {
                $table->string('professional_license')->nullable();
            }
            if (! Schema::hasColumn('doctors', 'specialty')) {
                $table->string('specialty')->nullable();
            }
            if (! Schema::hasColumn('doctors', 'institution')) {
                $table->string('institution')->nullable();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_onboarding_complete')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'signature_path', 'professional_license', 'specialty', 'institution']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_onboarding_complete');
        });
    }
};
