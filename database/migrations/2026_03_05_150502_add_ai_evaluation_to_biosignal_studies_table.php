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
        Schema::table('biosignal_studies', function (Blueprint $table) {
            $table->json('ai_evaluation')->nullable()->after('processed_data')
                ->comment('Caché de evaluación IA (Gemini) para no repetir tokens');
        });
    }

    public function down(): void
    {
        Schema::table('biosignal_studies', function (Blueprint $table) {
            $table->dropColumn('ai_evaluation');
        });
    }
};
