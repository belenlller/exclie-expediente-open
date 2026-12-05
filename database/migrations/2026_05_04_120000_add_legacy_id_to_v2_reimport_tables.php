<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds legacy_id columns required by exclie:v2:full-reimport pipeline:
 *   - organizations         (consultorios → orgs multi-org)
 *   - medical_templates     (plantillasordenes + plantillasimpresion)
 *   - appointment_types     (tiposevento)
 *   - medical_catalogs      (diagnosticos personales)
 *
 * Idempotent: skip if column already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->index('legacy_id');
            }
            if (! Schema::hasColumn('organizations', 'phone')) {
                $table->string('phone', 30)->nullable()->after('rfc');
            }
        });

        Schema::table('medical_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('medical_templates', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->index('legacy_id');
            }
        });

        Schema::table('appointment_types', function (Blueprint $table) {
            if (! Schema::hasColumn('appointment_types', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->index('legacy_id');
            }
        });

        Schema::table('medical_catalogs', function (Blueprint $table) {
            if (! Schema::hasColumn('medical_catalogs', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->index('legacy_id');
            }
        });
    }

    public function down(): void
    {
        foreach (['organizations', 'medical_templates', 'appointment_types', 'medical_catalogs'] as $tbl) {
            Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                if (Schema::hasColumn($tbl, 'legacy_id')) {
                    $table->dropIndex(['legacy_id']);
                    $table->dropColumn('legacy_id');
                }
            });
        }
        Schema::table('organizations', function (Blueprint $table) {
            if (Schema::hasColumn('organizations', 'phone')) {
                $table->dropColumn('phone');
            }
        });
    }
};
