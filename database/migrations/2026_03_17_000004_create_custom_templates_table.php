<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type'); // receta, formato, reporte, carta, otro
            $table->string('status')->default('pending'); // pending, in_progress, review, approved, rejected, delivered
            $table->string('priority')->default('normal'); // low, normal, high, urgent
            $table->date('due_date')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['medical_client_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_templates');
    }
};
