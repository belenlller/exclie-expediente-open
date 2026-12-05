<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('radiology_report_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radiology_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amended_by_user_id')->constrained('users');
            $table->text('reason');
            $table->text('previous_findings')->nullable();
            $table->text('new_findings')->nullable();
            $table->text('previous_impression')->nullable();
            $table->text('new_impression')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radiology_report_amendments');
    }
};
