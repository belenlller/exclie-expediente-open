<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal del paciente y privacidad (Cumplimiento 2026, Fase 3 — LFPDPPP DOF 20-mar-2025). Solo tablas nuevas,
 * idempotente: documentos legales versionados y su aceptación, consentimientos expresos y revocables con bitácora,
 * solicitudes ARCO con folio y plazos, y las copias del expediente que pide el paciente.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Metadatos de versión; el texto vive en resources/views/legal/*.blade.php (el hash es del archivo fuente).
        if (! Schema::hasTable('legal_documents')) {
            Schema::create('legal_documents', function (Blueprint $table) {
                $table->id();
                $table->string('type', 40);
                $table->string('version', 20);
                $table->string('title');
                $table->string('view', 120);
                $table->char('content_sha256', 64);
                $table->date('effective_from');
                $table->boolean('requires_acceptance')->default(false);
                $table->timestamps();
                $table->unique(['type', 'version']);
            });
        }

        if (! Schema::hasTable('legal_acceptances')) {
            Schema::create('legal_acceptances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('legal_document_id')->constrained('legal_documents');
                $table->string('type', 40);
                $table->string('version', 20);
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
                $table->string('channel', 20);
                $table->dateTime('accepted_at');
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'type']);
                $table->index(['patient_id', 'type']);
            });
        }

        // Estado vigente por finalidad (una fila por expediente y finalidad).
        if (! Schema::hasTable('patient_consents')) {
            Schema::create('patient_consents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
                $table->string('purpose', 30);
                $table->string('status', 12);
                $table->string('version', 20);
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->dateTime('decided_at');
                $table->timestamps();
                $table->unique(['patient_id', 'purpose']);
            });
        }

        // Bitácora append-only de cada otorgamiento, revocación u oposición.
        if (! Schema::hasTable('patient_consent_events')) {
            Schema::create('patient_consent_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
                $table->string('purpose', 30);
                $table->string('status', 12);
                $table->string('previous_status', 12)->nullable();
                $table->string('version', 20);
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('channel', 20);
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['patient_id', 'purpose', 'created_at'], 'pce_patient_purpose_idx');
            });
        }

        if (! Schema::hasTable('arco_requests')) {
            Schema::create('arco_requests', function (Blueprint $table) {
                $table->id();
                $table->string('folio', 20)->nullable()->unique();
                $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
                $table->foreignId('requester_user_id')->nullable()->constrained('users')->nullOnDelete();
                // Médico titular (responsable del tratamiento) que debe responder.
                $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('right', 20);
                $table->text('description');
                $table->json('meta')->nullable();
                $table->string('status', 20)->default('received');
                $table->dateTime('received_at');
                $table->date('response_due_on');
                $table->boolean('extended')->default(false);
                $table->text('extension_reason')->nullable();
                $table->dateTime('responded_at')->nullable();
                $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('resolution', 20)->nullable();
                $table->text('response_text')->nullable();
                $table->date('effective_due_on')->nullable();
                $table->dateTime('effective_at')->nullable();
                $table->timestamps();
                $table->index(['responsible_user_id', 'status']);
                $table->index(['patient_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('arco_request_events')) {
            Schema::create('arco_request_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('arco_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('event', 30);
                $table->text('note')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('patient_record_exports')) {
            Schema::create('patient_record_exports', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('status', 12)->default('pending');
                $table->string('disk', 20)->nullable();
                $table->string('path')->nullable();
                $table->unsignedBigInteger('size_bytes')->nullable();
                $table->text('error')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('downloaded_at')->nullable();
                $table->timestamps();
                $table->index(['patient_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_record_exports');
        Schema::dropIfExists('arco_request_events');
        Schema::dropIfExists('arco_requests');
        Schema::dropIfExists('patient_consent_events');
        Schema::dropIfExists('patient_consents');
        Schema::dropIfExists('legal_acceptances');
        Schema::dropIfExists('legal_documents');
    }
};
