<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_field_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurance_template_id')->constrained('insurance_templates')->cascadeOnDelete();
            $table->string('pdf_field_name');
            $table->string('field_type')->default('text');
            $table->integer('page')->nullable();
            $table->json('position')->nullable();
            $table->string('clinical_field')->nullable();
            $table->string('format_rule')->nullable();
            $table->string('transform')->nullable();
            $table->string('default_value')->nullable();
            $table->string('tooltip')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['insurance_template_id', 'pdf_field_name'], 'ifm_template_field_unique');
            $table->index('clinical_field');
            $table->index('is_verified');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_field_maps');
    }
};
