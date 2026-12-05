<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            // Gynecological fields
            $table->date('fur')->nullable()->after('since_text')->comment('Fecha última regla');
            $table->integer('gestas')->nullable()->after('fur');
            $table->integer('partos')->nullable()->after('gestas');
            $table->integer('cesareas')->nullable()->after('partos');
            $table->integer('abortos')->nullable()->after('cesareas');
        });
    }

    public function down(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            $table->dropColumn(['fur', 'gestas', 'partos', 'cesareas', 'abortos']);
        });
    }
};
