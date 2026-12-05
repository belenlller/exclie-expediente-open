<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds soft-delete column (deleted_at) to users and doctors.
 *
 * Per the project notes (legacy cleanup, 2026-04-29), production was
 * manually ALTERed on 2026-04-29 to add deleted_at when 301 dirty legacy
 * users were soft-deleted. The ALTER was never committed as a migration,
 * so any fresh DB (e.g. staging) doesn't have the column. This migration
 * formalizes that change so migrate:fresh works on any environment.
 *
 * Idempotent: skip if column already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('doctors', function (Blueprint $table) {
            if (! Schema::hasColumn('doctors', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        foreach (['users', 'doctors'] as $tbl) {
            Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                if (Schema::hasColumn($tbl, 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }
    }
};
