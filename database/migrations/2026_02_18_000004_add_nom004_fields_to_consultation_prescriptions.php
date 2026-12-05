<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_prescriptions', function (Blueprint $table) {
            $table->foreignId('medication_id')
                ->nullable()
                ->after('consultation_id')
                ->constrained('medications')
                ->nullOnDelete();

            $table->string('route', 100)->nullable()->after('notes');
            $table->string('presentation', 100)->nullable()->after('route');
        });
    }

    public function down(): void
    {
        Schema::table('consultation_prescriptions', function (Blueprint $table) {
            $table->dropForeign(['medication_id']);
            $table->dropColumn(['medication_id', 'route', 'presentation']);
        });
    }
};
