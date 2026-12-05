<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_results', function (Blueprint $table) {
            $table->longText('ai_summary_text')->nullable()->after('result_text');
            $table->string('ai_summary_model', 64)->nullable()->after('ai_summary_text');
            $table->timestamp('ai_summary_generated_at')->nullable()->after('ai_summary_model');
            $table->unsignedBigInteger('ai_summary_generated_by_user_id')->nullable()->after('ai_summary_generated_at');
            $table->unsignedBigInteger('ai_summary_file_id')->nullable()->after('ai_summary_generated_by_user_id');
            $table->char('ai_summary_result_text_hash', 64)->nullable()->after('ai_summary_file_id');

            $table->index('ai_summary_generated_at');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_results', function (Blueprint $table) {
            $table->dropIndex(['ai_summary_generated_at']);

            $table->dropColumn([
                'ai_summary_text',
                'ai_summary_model',
                'ai_summary_generated_at',
                'ai_summary_generated_by_user_id',
                'ai_summary_file_id',
                'ai_summary_result_text_hash',
            ]);
        });
    }
};
