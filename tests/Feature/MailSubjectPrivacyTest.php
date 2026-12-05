<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\PatientConsultationAccessRequest;
use App\Models\User;
use App\Notifications\ConsultationAccessApprovedNotification;
use App\Notifications\ConsultationAccessRequestedNotification;
use App\Notifications\PatientCreatedNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

/**
 * El asunto de un correo no lleva nombre ni datos de la persona (recorrido 2026-11-28): el asunto
 * se ve en la bandeja, en las vistas previas del teléfono y en los registros del servidor de correo.
 * El cuerpo sí puede llevarlos. Datos ficticios; no toca la base.
 */
class MailSubjectPrivacyTest extends TestCase
{
    private const NOMBRE = 'Zuleika';

    private const APELLIDO = 'Ficticiaprueba';

    private function patient(): Patient
    {
        $p = new Patient;
        $p->forceFill([
            'id' => 987654, 'first_name' => self::NOMBRE, 'paternal_last_name' => self::APELLIDO,
            'maternal_last_name' => 'Inventada', 'curp' => null,
        ]);

        return $p;
    }

    private function user(string $name): User
    {
        $u = new User;
        $u->forceFill(['id' => 123456, 'name' => $name, 'email' => 'persona@ejemplo.test']);

        return $u;
    }

    private function assertSubjectWithoutPersonalData(MailMessage $mail, array $forbidden): void
    {
        $this->assertNotEmpty($mail->subject);
        foreach ($forbidden as $text) {
            $this->assertStringNotContainsStringIgnoringCase($text, $mail->subject, 'El asunto lleva un dato personal');
        }
    }

    private function body(MailMessage $mail): string
    {
        return implode("\n", array_map('strval', array_merge($mail->introLines, $mail->outroLines)));
    }

    public function test_paciente_registrado_sin_nombre_en_el_asunto(): void
    {
        $mail = (new PatientCreatedNotification($this->patient(), $this->user('Recepción Ficticia')))
            ->toMail($this->user('Dra. Ficticia'));

        $this->assertSubjectWithoutPersonalData($mail, [self::NOMBRE, self::APELLIDO]);
        $this->assertStringContainsString(self::APELLIDO, $this->body($mail), 'El cuerpo sigue igual');
    }

    public function test_solicitud_de_acceso_sin_nombre_en_el_asunto(): void
    {
        $request = new PatientConsultationAccessRequest;
        $request->forceFill(['id' => 555]);

        $mail = (new ConsultationAccessRequestedNotification($this->patient(), $this->user('Dr. Solicitante'), $request))
            ->toMail($this->user('Dra. Titular'));

        $this->assertSubjectWithoutPersonalData($mail, [self::NOMBRE, self::APELLIDO]);
        $this->assertStringContainsString(self::APELLIDO, $this->body($mail));
    }

    public function test_acceso_autorizado_sin_nombre_en_el_asunto(): void
    {
        $mail = (new ConsultationAccessApprovedNotification($this->patient(), $this->user('Dra. Titular')))
            ->toMail($this->user('Dr. Solicitante'));

        $this->assertSubjectWithoutPersonalData($mail, [self::NOMBRE, self::APELLIDO]);
        $this->assertStringContainsString(self::APELLIDO, $this->body($mail));
    }
}
