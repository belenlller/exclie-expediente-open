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
        // Verificar si existen las columnas nuevas, si no, agregarlas
        if (! Schema::hasColumn('appointments', 'user_id')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->foreignId('user_id')
                    ->after('id')
                    ->constrained('users')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasColumn('appointments', 'start')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dateTime('start')->nullable()->after('user_id');
            });
        }

        if (! Schema::hasColumn('appointments', 'end')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dateTime('end')->nullable()->after('start');
            });
        }

        if (! Schema::hasColumn('appointments', 'patient_name')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('patient_name', 255)->nullable()->after('patient_id');
            });
        }

        if (! Schema::hasColumn('appointments', 'title')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('title', 255)->nullable()->after('patient_name');
            });
        }

        if (! Schema::hasColumn('appointments', 'color')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('color', 20)->nullable()->after('status');
            });
        }

        if (! Schema::hasColumn('appointments', 'phone')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('phone', 20)->nullable()->after('color');
            });
        }

        if (! Schema::hasColumn('appointments', 'referred_by')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('referred_by', 255)->nullable()->after('phone');
            });
        }

        if (! Schema::hasColumn('appointments', 'cargo')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('cargo', 255)->nullable()->after('referred_by');
            });
        }

        // Si existe scheduled_at, copiar a start/end
        if (Schema::hasColumn('appointments', 'scheduled_at') && Schema::hasColumn('appointments', 'start')) {
            \DB::statement('UPDATE appointments SET start = scheduled_at WHERE start IS NULL');
        }

        // Eliminar columnas viejas si existen
        if (Schema::hasColumn('appointments', 'scheduled_at')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dropColumn('scheduled_at');
            });
        }

        if (Schema::hasColumn('appointments', 'duration_minutes')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dropColumn('duration_minutes');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No reversible por simplicidad
    }
};
