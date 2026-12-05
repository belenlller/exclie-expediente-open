<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('pdf_filename')->nullable();
            $table->enum('render_method', ['pypdf', 'browsershot'])->default('pypdf');
            $table->integer('total_fields')->default(0);
            $table->integer('mapped_fields')->default(0);
            $table->integer('verified_fields')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_templates');
    }
};
