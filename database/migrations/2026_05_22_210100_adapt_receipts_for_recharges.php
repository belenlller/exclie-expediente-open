<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('patient_id')->nullable()->change();
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('payment_id')->nullable()->after('patient_id')->constrained()->nullOnDelete();
            $table->foreignId('ai_recharge_id')->nullable()->after('payment_id')->constrained()->nullOnDelete();
            $table->string('emitter_type', 30)->default('doctor')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
            $table->dropForeign(['ai_recharge_id']);
            $table->dropColumn(['payment_id', 'ai_recharge_id', 'emitter_type']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('patient_id')->nullable(false)->change();
        });
    }
};
