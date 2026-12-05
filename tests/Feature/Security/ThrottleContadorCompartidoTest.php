<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use App\Http\Controllers\PatientPortal\PortalActivationController;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\Feature\Compliance\EfirmaTestContext;
use Tests\TestCase;

/**
 * Un `throttle:N,M` sin tercer parámetro arma su llave solo con el usuario (o con dominio e IP sin sesión), no con la
 * ruta (vendor ThrottleRequests::handle y resolveRequestSignature). Así, todas las rutas con throttle sin nombre
 * compartían un contador y la primera que sumaba fijaba su vigencia. Estas pruebas reproducen el efecto de punta a
 * punta (2026-11-25). Datos ficticios, sin red.
 */
class ThrottleContadorCompartidoTest extends TestCase
{
    use EfirmaTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('Paciente', 'web');
    }

    /** a) Sin sesión, misma IP: el borrador del cuestionario público no debe agotar el login de la app ni la activación. */
    public function test_a_sin_sesion_el_borrador_del_cuestionario_no_agota_otros_limites_de_la_misma_ip(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);
        $org = Organization::factory()->create();
        $medico = User::factory()->create(['current_organization_id' => $org->id]);
        $menor = Patient::factory()->create(['organization_id' => $org->id, 'birth_state_id' => null, 'birth_date' => '2018-01-01']);
        $invitacion = app(CreateQuestionnaireInvitationAction::class)->execute($menor, 'demo_adaptativo', 5, $medico);

        $usuarioApp = User::factory()->create([
            'email' => 'app.ficticia@example.test', 'password' => bcrypt('Clave-Ficticia-1'),
            'is_active' => true, 'password_changed_at' => now(),
        ]);
        $usuarioApp->assignRole('Paciente');
        Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $usuarioApp->id]);

        $porActivar = User::factory()->create(['email' => 'activar.ficticia@example.test', 'password_changed_at' => null]);
        $porActivar->assignRole('Paciente');
        $enlaceActivacion = URL::temporarySignedRoute('portal.activate', now()->addHours(72), [
            'user' => $porActivar->id,
            'token' => Password::broker(PortalActivationController::BROKER)->createToken($porActivar),
        ]);

        // 10 guardados del borrador: muy por debajo de su propio límite (60 por minuto).
        for ($i = 1; $i <= 10; $i++) {
            $this->postJson("/q/{$invitacion->token}/draft", [
                'responses' => ['REC' => [3 => 2]],
                'informant_name' => 'Informante Ficticio',
            ])->assertOk();
        }

        $login = $this->postJson('/api/patient/login', [
            'email' => 'app.ficticia@example.test', 'password' => 'Clave-Ficticia-1', 'device_name' => 'Equipo de prueba',
        ]);
        $activacion = $this->get($enlaceActivacion);

        $this->assertSame(
            ['login de la app (5/min)' => 200, 'activación del portal (10/min)' => 200],
            ['login de la app (5/min)' => $login->status(), 'activación del portal (10/min)' => $activacion->status()],
            'Tras 10 guardados del borrador desde la misma IP, el login de la app y la activación del portal no deben dar 429.'
        );
    }

    /** b) Con sesión, mismo médico: buscar duplicados no debe agotar el desbloqueo de la e.firma. */
    public function test_b_con_sesion_buscar_duplicados_no_agota_el_desbloqueo_de_la_efirma(): void
    {
        $this->setUpEfirma();
        $this->uploadEfirma();
        // La subida usa una ruta por hora; se deja caducar su contador para que b) mida solo duplicados → desbloqueo.
        $this->travel(61)->minutes();

        // 10 búsquedas de duplicados: muy por debajo de su propio límite (60 por minuto).
        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($this->doctor)->postJson(route('v2.patients.check-duplicates'), [
                'first_name' => 'Persona', 'paternal_last_name' => 'Ficticia', 'birth_date' => '1980-01-01',
            ])->assertOk();
        }

        $desbloqueo = $this->actingAs($this->doctor)->postJson(route('v2.settings.efirma.unlock'), ['password' => '12345678a']);

        $this->assertSame(200, $desbloqueo->status(),
            'Tras 10 búsquedas de duplicados, el primer desbloqueo de la e.firma (10/min) no debe dar 429.');
        $desbloqueo->assertJson(['unlocked' => true]);
    }

    /**
     * c) La vigencia: si una ruta por hora suma primero, el contador de una ruta por minuto no debe durar una hora.
     * Desbloqueos espaciados cada 5 minutos (0.2 por minuto contra un límite de 10 por minuto) nunca deben toparse.
     */
    public function test_c_una_ruta_por_hora_no_fija_la_ventana_de_una_ruta_por_minuto(): void
    {
        $this->setUpEfirma();
        $inicio = now()->copy();
        $this->uploadEfirma(); // minuto 0: efirma.store (10 por hora) suma primero.

        $esperado = [];
        $real = [];
        foreach ([5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55, 61] as $minuto) {
            $this->travelTo($inicio->copy()->addMinutes($minuto));
            $res = $this->actingAs($this->doctor)->postJson(route('v2.settings.efirma.unlock'), ['password' => '12345678a']);
            $esperado[] = "min {$minuto}: 200";
            $real[] = "min {$minuto}: {$res->status()}"
                .($res->status() === 429 ? ' (Retry-After '.$res->headers->get('Retry-After').' s)' : '');
        }

        $this->assertSame($esperado, $real,
            'Un desbloqueo cada 5 minutos no debe dar 429: la ventana de 1 minuto no debe heredar la hora de efirma.store.');
    }

    /** c, al revés) Si una ruta por minuto suma primero, un límite por hora no debe reabrirse al minuto. */
    public function test_c_inversa_un_limite_por_hora_no_caduca_al_minuto_si_otra_ruta_abrio_el_contador(): void
    {
        $this->setUpEfirma();
        $inicio = now()->copy();

        // Minuto 0: una búsqueda de duplicados (60 por minuto) suma primero.
        $this->actingAs($this->doctor)->postJson(route('v2.patients.check-duplicates'), [
            'first_name' => 'Persona', 'paternal_last_name' => 'Ficticia', 'birth_date' => '1980-01-01',
        ])->assertOk();

        // Intentos de subir la e.firma con contraseña equivocada (10 por hora) hasta toparse.
        $intentos = 0;
        do {
            $estado = $this->subirEfirmaConClaveEquivocada()->status();
            $intentos++;
        } while ($estado !== 429 && $intentos < 12);
        $this->assertSame(429, $estado, 'El límite de efirma.store debió toparse en el minuto 0.');

        $this->travelTo($inicio->copy()->addMinutes(2));
        $aLosDosMinutos = $this->subirEfirmaConClaveEquivocada();

        $this->assertSame(429, $aLosDosMinutos->status(),
            'A los 2 minutos el límite de 10 subidas por hora de la e.firma debe seguir cerrado.');
    }

    private function subirEfirmaConClaveEquivocada()
    {
        return $this->actingAs($this->doctor)->postJson(route('v2.settings.efirma.store'), [
            'cer' => UploadedFile::fake()->createWithContent('e.cer', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_certificate.cer")),
            'key' => UploadedFile::fake()->createWithContent('e.key', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_private_key.key")),
            'password' => 'clave-equivocada',
            'acepta_custodia' => '1',
        ]);
    }
}
