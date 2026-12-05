<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de vulneraciones de seguridad de datos personales (LFPDPPP DOF 20-mar-2025, art. 19). Solo tablas nuevas,
 * idempotente. Procedimiento: docs/compliance/vulneraciones-procedimiento.md.
 *
 * Un incidente nunca guarda datos de una persona concreta: solo cuentas (cuántos titulares), categorías de datos y
 * establecimientos. Nada se borra: la bitácora (security_incident_events) es de solo inserción y los avisos quedan
 * congelados al generarse; solo se les agrega una vez cuándo y por qué medio se enviaron. Las llaves hacia
 * security_incidents son RESTRICT: ni un DELETE directo en la base se lleva la bitácora o los avisos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('security_incidents')) {
            Schema::create('security_incidents', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('folio', 20)->nullable()->unique();
                $table->string('title', 160);
                $table->string('type', 30);
                $table->string('status', 20)->default('open');
                $table->dateTime('detected_at');
                $table->dateTime('occurred_at')->nullable();
                $table->text('description');
                $table->json('data_categories')->nullable();
                $table->unsignedInteger('affected_staff_count')->nullable();
                $table->boolean('counts_are_estimates')->default(true);
                $table->text('containment_measures')->nullable();
                // Lo que lee el titular en el aviso: resumen en lenguaje llano y qué puede hacer para defenderse.
                $table->text('holder_summary')->nullable();
                $table->text('holder_recommendations')->nullable();
                // ¿Afecta de forma significativa los derechos patrimoniales o morales? pending | yes | no.
                $table->string('significance', 10)->default('pending');
                $table->json('significance_factors')->nullable();
                $table->text('significance_reason')->nullable();
                $table->dateTime('significance_decided_at')->nullable();
                $table->foreignId('significance_decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('post_review')->nullable();
                $table->dateTime('closed_at')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'detected_at']);
            });
        }

        // Establecimientos afectados y cuántos de sus pacientes (solo la cuenta, nunca quiénes).
        if (! Schema::hasTable('security_incident_organizations')) {
            Schema::create('security_incident_organizations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('security_incident_id')->constrained()->restrictOnDelete();
                // El nombre se congela: si el establecimiento desaparece, el registro conserva a quién afectó.
                $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
                $table->string('organization_name', 255);
                $table->unsignedInteger('affected_patients_count')->nullable();
                // Quitar un establecimiento de la lista no borra la fila: se marca aquí y la bitácora guarda el antes.
                $table->dateTime('removed_at')->nullable();
                $table->timestamps();
                $table->unique(['security_incident_id', 'organization_id'], 'sio_incident_org_unique');
            });
        }

        // Bitácora del propio incidente, de solo inserción (alta, cambios campo por campo, estado, valoración, avisos).
        if (! Schema::hasTable('security_incident_events')) {
            Schema::create('security_incident_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('security_incident_id')->constrained()->restrictOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('event', 30);
                $table->json('changes')->nullable();
                $table->text('note')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['security_incident_id', 'id'], 'sie_incident_idx');
            });
        }

        // Avisos generados (a pacientes o al establecimiento). El texto queda congelado; el envío lo hace una persona.
        if (! Schema::hasTable('security_incident_notices')) {
            Schema::create('security_incident_notices', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('security_incident_id')->constrained()->restrictOnDelete();
                $table->string('audience', 20);
                $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
                // Quién debe enviarlo: el establecimiento (responsable del expediente) o Exclie.
                $table->string('sender_party', 20);
                $table->string('recipient_label', 255);
                $table->string('contact', 160);
                $table->longText('body');
                $table->char('body_sha256', 64);
                $table->char('template_sha256', 64);
                $table->foreignId('generated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('sent_at')->nullable();
                $table->string('sent_channel', 20)->nullable();
                $table->unsignedInteger('sent_recipients_count')->nullable();
                $table->text('sent_note')->nullable();
                $table->foreignId('sent_recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('sent_recorded_at')->nullable();
                $table->timestamps();
                $table->index(['security_incident_id', 'audience'], 'sin_incident_audience_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('security_incident_notices');
        Schema::dropIfExists('security_incident_events');
        Schema::dropIfExists('security_incident_organizations');
        Schema::dropIfExists('security_incidents');
    }
};
