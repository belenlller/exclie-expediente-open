<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Mi copia» del médico: bitácora y estado de cada copia completa y cifrada del expediente.
 *
 * La fila se escribe antes de generar nada y nunca se borra: si el proceso falla a la mitad queda constancia de quién
 * la pidió, desde dónde y qué alcance tuvo. La contraseña del paquete NO vive aquí (ni en ninguna tabla).
 * Solo aditiva: tabla nueva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('full_record_exports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // Sin llave foránea a propósito: la limpieza de las demostraciones borra usuarios en duro y una FK la
            // rompería. La fila es bitácora y sobrevive al usuario (índice abajo).
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('scope', 20);
            $table->string('status', 20)->index();
            $table->string('phase', 20)->nullable();
            $table->unsignedTinyInteger('progress')->default(0);

            // Copia por partes cuando no cabe en un paquete: bloques consecutivos de pacientes (en orden de id).
            $table->unsignedSmallInteger('part')->default(1);
            $table->unsignedSmallInteger('parts_total')->default(1);
            $table->unsignedBigInteger('part_first_patient_id')->nullable();
            $table->unsignedBigInteger('part_last_patient_id')->nullable();

            $table->unsignedInteger('patients_total')->default(0);
            $table->unsignedInteger('patients_done')->default(0);
            $table->unsignedBigInteger('records_total')->default(0);
            $table->unsignedInteger('files_total')->default(0);
            $table->unsignedInteger('files_missing')->default(0);
            $table->unsignedBigInteger('estimated_bytes')->default(0);
            $table->unsignedBigInteger('bytes_total')->default(0);

            $table->string('encryption', 20)->default('aes-256');
            $table->string('format_version', 10);
            $table->string('path', 500)->nullable();

            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->unsignedInteger('downloads_count')->default(0);
            $table->timestamp('first_downloaded_at')->nullable();
            $table->timestamp('last_downloaded_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->string('purge_reason', 20)->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('error', 500)->nullable();

            $table->string('consent_version', 20);
            $table->timestamp('consented_at');
            $table->string('requested_ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('full_record_exports');
    }
};
