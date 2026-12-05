<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widget_data_cache', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('widget_id')->constrained('widgets')->cascadeOnDelete();
            $table->string('cache_key', 191)->index();
            $table->string('status', 20)->default('ready')->index();
            $table->longText('data');
            $table->longText('meta')->nullable();
            $table->dateTime('generated_at')->index();
            $table->dateTime('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['widget_id', 'cache_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('widget_data_cache');
    }
};
