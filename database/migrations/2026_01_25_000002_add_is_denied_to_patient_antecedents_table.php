<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            $table->boolean('is_denied')->default(false)->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            $table->dropColumn('is_denied');
        });
    }
};
