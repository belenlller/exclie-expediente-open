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
        Schema::table('organizations', function (Blueprint $table) {
            // Mi Consultorio fields
            $table->string('business_name')->nullable()->after('name');
            $table->string('rfc')->nullable()->after('business_name');
            $table->text('address')->nullable()->after('rfc');
            $table->string('logo_path')->nullable()->after('address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['business_name', 'rfc', 'address', 'logo_path']);
        });
    }
};
