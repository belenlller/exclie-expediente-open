<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Quién usa la IA clínica y qué ve a través de ella (revisión de acceso a la IA del 2026-11-28).
 *
 * Una función de IA que recibe datos de un paciente exige:
 *  (a) un rol clínico autorizado para esa función, y
 *  (b) que el usuario vea a ese paciente y esas consultas con la misma regla que en pantalla.
 * Lo que la persona no puede leer en el expediente tampoco lo lee por la IA.
 *
 * (a) Dos gates, definidos en AppServiceProvider:
 *  - «ia-clinica»: Médico, Enfermería o Super Admin. Funciones con pantalla (Residente del expediente, médico virtual,
 *    resumen IA de resultados, radiología, informes, dermatomas, fenotipo, resumen de pláticas del MIP, MCP).
 *  - «ia-medico»: solo Médico. Funciones sin pantalla (/medgema/analyze y /api/v2/ai/diagnostico); no se quitan, se
 *    restringen.
 * Asistente y Administrador no son roles clínicos (RolesAndPermissionsSeeder: «NO ver historia clínica completa» y
 * «No médico»). Quien tiene alguno de ellos y además un rol clínico sí pasa. El paciente usa su propio asistente (MIP),
 * que no pasa por aquí. Medición de producción del 2026-11-28 (solo conteos): en toda la historia de ai_usage_logs y
 * agent_conversations la IA clínica solo la usaron usuarios con rol Médico o Super Admin.
 *
 * (b) consultationOwnerFilter: la misma regla del expediente, el Panel y el Mapa clínico
 * (PatientPanelService::canViewAllConsultations): Super Admin, Administrador, quien dio de alta al paciente o un pivote
 * con view_all_consultations ven todas las consultas; los demás, solo las que escribieron.
 */
final class ClinicalAiAccess
{
    public const CLINICAL_ROLES = ['Médico', 'Enfermería', 'Super Admin'];

    public const DOCTOR_ROLES = ['Médico'];

    public const MSG_CLINICAL = 'Las funciones de inteligencia artificial clínica son solo para el personal clínico (medicina y enfermería).';

    public const MSG_DOCTOR = 'Esta función de inteligencia artificial es solo para médicos.';

    public const MSG_TOKEN = 'Las funciones clínicas no aceptan el acceso de la app del paciente; entra con tu cuenta de Exclie en el navegador.';

    /** Habilidad que tendría que traer, escrita tal cual, un token personal que sí pueda usar la IA clínica. */
    public const TOKEN_ABILITY = 'ia-clinica';

    public static function clinical(?User $user): Response
    {
        if ($user !== null && self::viaPatientAppToken($user)) {
            return Response::deny(self::MSG_TOKEN);
        }

        return $user !== null && $user->hasAnyRole(self::CLINICAL_ROLES)
            ? Response::allow()
            : Response::deny(self::MSG_CLINICAL);
    }

    public static function doctor(?User $user): Response
    {
        if ($user !== null && self::viaPatientAppToken($user)) {
            return Response::deny(self::MSG_TOKEN);
        }

        return $user !== null && $user->hasAnyRole(self::DOCTOR_ROLES)
            ? Response::allow()
            : Response::deny(self::MSG_DOCTOR);
    }

    /**
     * ¿La petición llega con un token personal de Sanctum que no fue emitido para la IA clínica? (M1b, 2026-11-29.)
     * Hoy el único emisor de tokens es la app del paciente (PatientAuthController, habilidades ['*']), y una cuenta que
     * es Médico y también Paciente sacaba ahí un token que pasaba el rol. Con sesión web no hay token personal (o es
     * TransientToken), así que el navegador no cambia; con token, solo pasa el que lista TOKEN_ABILITY tal cual: el
     * comodín '*' no cuenta. Los 14 tokens que existen tienen ['*'] y quedan fuera de lo clínico, no de la app.
     */
    private static function viaPatientAppToken(User $user): bool
    {
        $token = $user->currentAccessToken();

        if (! $token instanceof \Laravel\Sanctum\PersonalAccessToken) {
            return false;
        }

        $abilities = $token->getAttribute('abilities');

        return ! (is_array($abilities) && in_array(self::TOKEN_ABILITY, $abilities, true));
    }

    /**
     * null si el usuario ve todas las consultas del paciente; si no, su id: solo ve las que él escribió.
     */
    public function consultationOwnerFilter(Patient $patient, User $user): ?int
    {
        return app(PatientPanelService::class)->canViewAllConsultations($patient, $user) ? null : (int) $user->id;
    }
}
