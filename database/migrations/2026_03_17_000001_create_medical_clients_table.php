<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('business_name')->nullable();
            $table->string('rfc', 13)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email_contact')->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('plan')->default('free'); // free, basic, professional, enterprise
            $table->string('status')->default('trial'); // active, inactive, suspended, trial
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('subscription_starts_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable();
            $table->decimal('monthly_rate', 10, 2)->default(0);
            $table->json('settings')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'organization_id']);
            $table->index('status');
            $table->index('plan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_clients');
    }
};
