<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_recharge_packages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->decimal('credits', 14, 4);
            $table->decimal('price_mxn', 10, 2);
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::table('ai_recharges', function (Blueprint $table) {
            $table->decimal('amount_mxn', 10, 2)->default(0)->after('amount_usd');
            $table->foreignId('ai_recharge_package_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_recharges', function (Blueprint $table) {
            $table->dropForeign(['ai_recharge_package_id']);
            $table->dropColumn(['amount_mxn', 'ai_recharge_package_id']);
        });

        Schema::dropIfExists('ai_recharge_packages');
    }
};
