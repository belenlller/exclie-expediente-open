<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_surgical_notes', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->string('surgeon', 191);
            $table->string('anesthesiologist', 191)->nullable();
            $table->string('assistants', 191)->nullable();
            $table->string('diagnosis_pre_op', 255)->nullable();
            $table->string('diagnosis_post_op', 255)->nullable();
            $table->integer('surgery_time')->nullable()->comment('Duration in minutes');
            $table->longText('findings')->nullable();
            $table->longText('procedure_description')->nullable();
            $table->timestamps();

            $table->index('consultation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_surgical_notes');
    }
};
