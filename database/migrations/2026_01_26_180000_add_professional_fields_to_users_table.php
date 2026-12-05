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
        Schema::table('users', function (Blueprint $table) {
            // Name fields (for proper name splitting)
            $table->string('first_name')->nullable()->after('name');
            $table->string('last_name_paternal')->nullable()->after('first_name');
            $table->string('last_name_maternal')->nullable()->after('last_name_paternal');

            // Professional identification
            $table->string('rfc', 13)->nullable()->after('email');
            $table->string('professional_license')->nullable()->after('rfc');
            $table->string('specialty_license')->nullable()->after('professional_license');
            $table->string('specialty')->nullable()->after('specialty_license');
            $table->string('institution')->nullable()->after('specialty');

            // Contact and location
            $table->text('consultory_address')->nullable()->after('institution');
            $table->string('consultory_phone')->nullable()->after('consultory_address');
            $table->string('mobile_phone')->nullable()->after('consultory_phone');

            // Banking information (for reimbursements)
            $table->string('bank_name')->nullable()->after('mobile_phone');
            $table->string('clabe', 18)->nullable()->after('bank_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'first_name',
                'last_name_paternal',
                'last_name_maternal',
                'rfc',
                'professional_license',
                'specialty_license',
                'specialty',
                'institution',
                'consultory_address',
                'consultory_phone',
                'mobile_phone',
                'bank_name',
                'clabe',
            ]);
        });
    }
};
