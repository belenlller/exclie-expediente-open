<?php

namespace Tests\Unit;

use App\Models\QuestionnaireInvitation;
use Tests\TestCase;

/**
 * Lógica de estado del enlace (sin DB): usabilidad, estado derivado, aperturas restantes.
 */
class QuestionnaireInvitationTest extends TestCase
{
    private function make(array $attrs = []): QuestionnaireInvitation
    {
        return new QuestionnaireInvitation(array_merge([
            'status' => QuestionnaireInvitation::STATUS_PENDING,
            'expires_at' => now()->addDays(3),
            'max_opens' => 3,
            'opens_count' => 0,
        ], $attrs));
    }

    public function test_pendiente_vigente_es_usable(): void
    {
        $inv = $this->make();
        $this->assertTrue($inv->isUsable());
        $this->assertSame(QuestionnaireInvitation::STATUS_PENDING, $inv->computedStatus());
        $this->assertSame(3, $inv->remainingOpens());
    }

    public function test_caducada_por_fecha_no_es_usable_y_estado_derivado_expired(): void
    {
        $inv = $this->make(['expires_at' => now()->subMinute()]);
        $this->assertFalse($inv->isUsable());
        $this->assertSame(QuestionnaireInvitation::STATUS_EXPIRED, $inv->computedStatus());
    }

    public function test_aperturas_agotadas_no_es_usable_y_estado_derivado_expired(): void
    {
        $inv = $this->make(['opens_count' => 3, 'status' => QuestionnaireInvitation::STATUS_IN_PROGRESS]);
        $this->assertFalse($inv->isUsable());
        $this->assertSame(0, $inv->remainingOpens());
        $this->assertSame(QuestionnaireInvitation::STATUS_EXPIRED, $inv->computedStatus());
    }

    public function test_revocada_no_es_usable(): void
    {
        $inv = $this->make(['status' => QuestionnaireInvitation::STATUS_REVOKED]);
        $this->assertFalse($inv->isUsable());
        $this->assertSame(QuestionnaireInvitation::STATUS_REVOKED, $inv->computedStatus());
    }

    public function test_enviada_no_es_usable_y_gana_sobre_caducidad(): void
    {
        // Aunque esté caducada por fecha, si ya se envió el estado debe ser submitted.
        $inv = $this->make([
            'status' => QuestionnaireInvitation::STATUS_SUBMITTED,
            'expires_at' => now()->subDay(),
        ]);
        $this->assertFalse($inv->isUsable());
        $this->assertSame(QuestionnaireInvitation::STATUS_SUBMITTED, $inv->computedStatus());
    }

    public function test_en_progreso_con_aperturas_restantes_es_usable(): void
    {
        $inv = $this->make(['status' => QuestionnaireInvitation::STATUS_IN_PROGRESS, 'opens_count' => 1]);
        $this->assertTrue($inv->isUsable());
        $this->assertSame(2, $inv->remainingOpens());
        $this->assertSame(QuestionnaireInvitation::STATUS_IN_PROGRESS, $inv->computedStatus());
    }
}
