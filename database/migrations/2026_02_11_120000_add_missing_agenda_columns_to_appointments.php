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
        Schema::table('appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('appointments', 'appointment_type_id')) {
                $table->foreignId('appointment_type_id')
                    ->nullable()
                    ->after('consultation_id')
                    ->constrained('appointment_types')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('appointments', 'phone2')) {
                $table->string('phone2', 20)
                    ->nullable()
                    ->after('phone');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'appointment_type_id')) {
                try {
                    $table->dropForeign(['appointment_type_id']);
                } catch (\Throwable $e) {
                    // Column may exist without FK on legacy environments.
                }
                $table->dropColumn('appointment_type_id');
            }

            if (Schema::hasColumn('appointments', 'phone2')) {
                $table->dropColumn('phone2');
            }
        });
    }
};
