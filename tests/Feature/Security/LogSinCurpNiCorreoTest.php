<?php

namespace Tests\Feature\Security;

use App\Domain\Identity\Services\VerificamexCurpService;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: el inicio de sesión por CURP o por usuario legado y la validación de CURP con
 * Verificamex escribían la CURP y el correo en laravel.log en cada uso. El log solo lleva ids. Datos ficticios.
 */
class LogSinCurpNiCorreoTest extends TestCase
{
    use RefreshDatabase;

    private const CURP = 'XEXX010101HNEXXXA4';

    private const CORREO = 'paciente-log@example.test';

    /** @var list<string> */
    private array $bitacora = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Paciente', 'Médico'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Event::listen(MessageLogged::class, function (MessageLogged $e) {
            $this->bitacora[] = $e->message.' '.json_encode($e->context);
        });
    }

    private function assertBitacoraSin(string ...$datos): void
    {
        $todo = implode("\n", $this->bitacora);
        foreach ($datos as $dato) {
            $this->assertStringNotContainsStringIgnoringCase($dato, $todo, 'Dato personal en el log');
        }
    }

    public function test_el_login_por_curp_no_escribe_la_curp_ni_el_correo(): void
    {
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $u = User::factory()->create(['email' => self::CORREO, 'password' => Hash::make('Clave-de-prueba-1'),
            'current_organization_id' => $org->id]);
        $u->assignRole('Paciente');
        Patient::factory()->create(['organization_id' => $org->id, 'curp' => self::CURP, 'email' => self::CORREO, 'user_id' => $u->id]);

        $this->post('/login', ['email' => self::CURP, 'password' => 'Clave-de-prueba-1'])->assertRedirect();

        $this->assertAuthenticatedAs($u);
        $this->assertStringContainsString('Login via CURP', implode("\n", $this->bitacora), 'el evento se sigue registrando');
        $this->assertBitacoraSin(self::CURP, self::CORREO);
    }

    public function test_el_login_por_usuario_legado_no_escribe_el_usuario_ni_el_correo(): void
    {
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $u = User::factory()->create(['email' => 'medico-log@example.test', 'password' => Hash::make('Clave-de-prueba-1'),
            'legacy_username' => 'usuario.legado.ficticio', 'current_organization_id' => $org->id]);
        $u->assignRole('Médico');

        $this->post('/login', ['email' => 'usuario.legado.ficticio', 'password' => 'Clave-de-prueba-1'])->assertRedirect();

        $this->assertAuthenticatedAs($u);
        $this->assertBitacoraSin('usuario.legado.ficticio', 'medico-log@example.test');
    }

    public function test_el_login_por_correo_no_escribe_el_correo_ni_el_token(): void
    {
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $u = User::factory()->create(['email' => 'medico-correo@example.test', 'password' => Hash::make('Clave-de-prueba-1'),
            'current_organization_id' => $org->id]);
        $u->assignRole('Médico');

        $this->post('/login', ['email' => 'medico-correo@example.test', 'password' => 'Clave-de-prueba-1', '_token' => 'token-csrf-ficticio'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($u);
        $this->assertStringContainsString('"identifier_kind":"correo"', implode("\n", $this->bitacora), 'el intento se sigue registrando');
        $this->assertBitacoraSin('medico-correo@example.test', 'token-csrf-ficticio');
    }

    public function test_la_falla_de_verificamex_no_escribe_la_curp(): void
    {
        Http::fake(fn () => throw new ConnectionException('sin red en pruebas'));

        $r = (new VerificamexCurpService(token: 'token-falso', baseUrl: 'https://verificamex.invalid'))->validate(self::CURP);

        $this->assertSame('error', $r['status']);
        $this->assertStringContainsString('Verificamex CURP validation failed', implode("\n", $this->bitacora));
        $this->assertBitacoraSin(self::CURP);
    }
}
