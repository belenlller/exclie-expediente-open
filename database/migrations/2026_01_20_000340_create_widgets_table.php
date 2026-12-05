<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50)->index();
            $table->string('name', 120);
            $table->string('status', 20)->default('active')->index();
            $table->unsignedInteger('position')->default(0)->index();
            $table->longText('ui_options')->nullable();
            $table->timestamps();

            $table->index(['dashboard_id', 'position']);
            $table->index(['organization_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('widgets');
    }
};
