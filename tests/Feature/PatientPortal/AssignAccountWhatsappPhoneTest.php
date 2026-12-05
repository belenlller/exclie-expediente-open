<?php

namespace Tests\Feature\PatientPortal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * El enlace de WhatsApp de «Asignar cuenta» anteponía 521 al celular tal como se capturó: "+52 614…" daba
 * wa.me/521+52614… y el mensaje con el enlace de activación iba a un número que no existe (2026-11-09).
 */
class AssignAccountWhatsappPhoneTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
    }

    public static function celulares(): array
    {
        return [
            '10 dígitos' => ['6141234567'],
            'con espacios' => ['614 123 4567'],
            'con guiones y paréntesis' => ['(614) 123-4567'],
            '+52' => ['+52 614 123 4567'],
            '52 sin +' => ['52 614 123 4567'],
            '+52 1' => ['+52 1 614 123 4567'],
            '521 pegado' => ['5216141234567'],
            '044' => ['044 614 123 4567'],
        ];
    }

    #[DataProvider('celulares')]
    public function test_el_enlace_de_whatsapp_lleva_521_mas_los_10_digitos(string $celular): void
    {
        $this->patient->forceFill(['mobile_phone' => $celular, 'email' => 'paciente.wa@example.com'])->save();

        $url = $this->actingAs($this->doctor)
            ->postJson("/clinical/patients/{$this->patient->id}/assign-account")
            ->assertOk()
            ->json('whatsapp_url');

        $this->assertStringStartsWith('https://wa.me/5216141234567?text=', $url);
    }

    public function test_un_celular_que_no_es_de_mexico_abre_whatsapp_sin_destinatario(): void
    {
        $this->patient->forceFill(['mobile_phone' => '+1 915 555 1234', 'email' => 'paciente.wa@example.com'])->save();

        $response = $this->actingAs($this->doctor)
            ->postJson("/clinical/patients/{$this->patient->id}/assign-account")
            ->assertOk();

        $this->assertStringStartsWith('https://wa.me/?text=', $response->json('whatsapp_url'));
        $this->assertStringContainsString('/portal/activar/', $response->json('credentials.activation_url'));
    }
}
