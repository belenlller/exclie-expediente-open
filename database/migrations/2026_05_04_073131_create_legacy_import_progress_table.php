<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * legacy_import_progress — checkpoint para resume de comandos largos.
 * Permite retomar la migración desde el último ID procesado si crashea.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_import_progress', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->string('command', 100)
                ->comment('Comando que reporta progreso (ej: exclie:v2:migrate-consultations)');
            $table->string('scope', 100)->default('default')
                ->comment('Sub-scope dentro del comando (ej: cbasica, dermatologia)');
            $table->bigInteger('last_legacy_id')->unsigned()->default(0)
                ->comment('Último ID legacy procesado exitosamente');
            $table->unsignedBigInteger('rows_processed')->default(0);
            $table->unsignedBigInteger('rows_inserted')->default(0);
            $table->unsignedBigInteger('rows_skipped')->default(0);
            $table->unsignedBigInteger('rows_quarantined')->default(0);
            $table->unsignedBigInteger('rows_errors')->default(0);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->enum('status', ['pending', 'running', 'completed', 'failed', 'aborted'])
                ->default('pending')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['command', 'scope'], 'uq_progress_command_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_import_progress');
    }
};
