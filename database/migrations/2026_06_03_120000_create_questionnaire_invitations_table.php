<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitación (magic link con caducidad) para que un cuidador/paciente conteste un
 * cuestionario clínico SIN login.
 *
 * Captura-y-firma: el enlace SOLO captura respuestas (borrador). La Consulta clínica
 * firmada nace cuando el médico revisa e importa (consultation_id se llena entonces).
 * El cuidador nunca autora un registro clínico → NOM-004 limpio.
 *
 * Frontera de licencia: aquí solo viven respuestas + cabecera del informante. NADA de
 * puntajes ni recomendaciones (eso es praxis del médico, se captura en la consulta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_invitations', function (Blueprint $table) {
            $table->id();
            // Secreto del enlace: char(64) unguessable, sin PHI en la URL.
            $table->char('token', 64)->unique();

            $table->foreignId('questionnaire_instrument_id')
                ->constrained('questionnaire_instruments');
            $table->foreignId('patient_id')->constrained('patients');
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('created_by_user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            // Se llena cuando el médico importa las respuestas a una consulta firmada.
            $table->foreignId('consultation_id')->nullable()
                ->constrained('consultations')->nullOnDelete();

            // pending | in_progress | submitted | revoked  (expired es derivado de expires_at/opens)
            $table->string('status')->default('pending');
            $table->timestamp('expires_at');

            // Control de aperturas: el paciente puede ENTRAR hasta max_opens veces.
            $table->unsignedTinyInteger('max_opens')->default(3);
            $table->unsignedTinyInteger('opens_count')->default(0);
            $table->timestamp('last_opened_at')->nullable();
            // Sesión de la última apertura: un refresh dentro de la misma sesión no quema intento.
            $table->char('last_open_session', 40)->nullable();

            // Cabecera del informante (la captura el cuidador).
            $table->string('informant_name')->nullable();
            $table->string('informant_relationship')->nullable();
            $table->decimal('subject_age_years', 4, 1)->nullable();

            // Borrador.
            $table->json('start_items')->nullable();   // {subdomain_code: start_item}
            $table->json('responses')->nullable();      // {subdomain_code: {item_number: value}}

            // Trazabilidad NOM-004.
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitted_ip', 45)->nullable();
            $table->string('opened_ip', 45)->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'status']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_invitations');
    }
};
