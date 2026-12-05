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
        Schema::create('vaccine_catalogs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable()->comment('NOM-036 code or custom code');
            $table->string('manufacturer')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_custom')->default(false)->comment('true = created by a doctor');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('name');
            $table->index('is_custom');
            $table->index('organization_id');
            $table->index('created_by_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vaccine_catalogs');
    }
};
