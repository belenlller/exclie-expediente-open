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
        Schema::create('campaign_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->nullable();
            $table->string('email')->unique();
            $table->string('type', 30);
            $table->timestamp('subscribed_at')->useCurrent();
            $table->timestamps();

            $table->index('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('campaign_subscribers');
    }
};
