<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos clínicos emitidos con e.firma (Cumplimiento 2026, Fase 2). Solo tablas nuevas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signing_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('sat_efirma');
            $table->string('serial_number', 64);
            $table->text('issuer_dn');
            $table->string('subject_rfc', 13);
            $table->string('subject_curp', 18)->nullable();
            $table->string('subject_name')->nullable();
            $table->dateTime('valid_from');
            $table->dateTime('valid_to');
            $table->binary('cer_der');
            $table->char('cer_sha256', 64);
            // .key tal como la entregó el SAT (PKCS#8 cifrada con la contraseña del médico) dentro de un sobre
            // XChaCha20-Poly1305 cuya llave (DEK) va envuelta por Cloud KMS. Exclie no puede usarla sin la contraseña.
            $table->binary('key_ciphertext');
            $table->binary('key_nonce');
            $table->binary('dek_wrapped');
            $table->string('kek_ref');
            $table->string('revocation_status', 12)->default('unknown');
            $table->dateTime('revocation_checked_at')->nullable();
            $table->string('status', 12)->default('active');
            $table->string('consent_version', 20);
            $table->dateTime('consent_accepted_at');
            $table->string('consent_ip', 45)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('signing_unlocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('certificate_id')->constrained('signing_certificates')->cascadeOnDelete();
            $table->char('session_hash', 64);
            $table->binary('sealed_key');
            $table->binary('nonce');
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('document_folio_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('series', 10);
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'series']);
        });

        Schema::create('issued_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('verification_token', 32)->unique();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('issuer_user_id')->constrained('users');
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->nullableMorphs('source');
            $table->string('series', 10);
            $table->unsignedBigInteger('folio');
            $table->string('folio_display', 40);
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->longText('snapshot');
            $table->longText('canonical_string');
            $table->char('content_sha256', 64);
            $table->text('signature');
            $table->string('signature_alg', 30)->default('RSA-SHA256-PKCS1v15');
            $table->foreignId('certificate_id')->constrained('signing_certificates');
            $table->string('certificate_serial', 64);
            $table->dateTime('issued_at');
            $table->string('status', 12)->default('issued');
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->text('cancellation_signature')->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained('issued_documents')->nullOnDelete();
            $table->foreignId('replaced_by_id')->nullable()->constrained('issued_documents')->nullOnDelete();
            $table->boolean('patient_visible')->default(true);
            $table->string('pdf_path')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->dateTime('pdf_rendered_at')->nullable();
            // Constancia de conservación NOM-151 (PSC), futura.
            $table->string('nom151_status', 20)->nullable();
            $table->string('nom151_provider', 40)->nullable();
            $table->binary('nom151_receipt')->nullable();
            $table->dateTime('nom151_at')->nullable();
            $table->timestamps();
            $table->unique(['issuer_user_id', 'series', 'folio']);
            $table->index(['patient_id', 'type']);
        });

        Schema::create('signing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('certificate_id')->nullable()->constrained('signing_certificates')->nullOnDelete();
            $table->uuid('unlock_id')->nullable();
            $table->foreignId('issued_document_id')->nullable()->constrained('issued_documents')->nullOnDelete();
            $table->string('event', 30);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signing_events');
        Schema::dropIfExists('issued_documents');
        Schema::dropIfExists('document_folio_counters');
        Schema::dropIfExists('signing_unlocks');
        Schema::dropIfExists('signing_certificates');
    }
};
