<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('receipts', 'payment_method')) {
            Schema::table('receipts', function (Blueprint $table) {
                $table->string('payment_method', 50)->default('Efectivo')->after('total_amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('receipts', 'payment_method')) {
            Schema::table('receipts', function (Blueprint $table) {
                $table->dropColumn('payment_method');
            });
        }
    }
};
