<?php

namespace Tests\Feature\Security;

use App\Models\Organization;
use App\Models\User;
use App\Models\UserLoginLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento 2 de la revisión de seguridad (2026-11-25): tras 5 intentos fallidos el login se bloquea (LoginRequest
 * dispara Lockout) y los intentos siguientes ni siquiera llegan a Auth::attempt, así que no quedaban en
 * user_login_logs: un ataque que seguía contra la cuenta bloqueada no dejaba rastro en la bitácora de accesos. Ahora
 * cada intento rechazado por el bloqueo agrega una fila 'failed', con los mismos campos que un fallo normal (el ENUM de
 * status no tiene 'lockout'; agregarlo sería cambiar la columna).
 *
 * Las cuentas van por diferencia: hasta el 2026-11-25 cada fallo normal dejaba dos filas, porque LogUserAuthActivity se
 * registraba por el descubrimiento de eventos y por AppServiceProvider (arreglado; ver EventosUnaSolaVezTest). Datos
 * ficticios.
 */
class BloqueoDeLoginEnBitacoraTest extends TestCase
{
    use RefreshDatabase;

    private const CORREO = 'bloqueo-login@example.test';

    private function medico(): User
    {
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $u = User::factory()->create(['email' => self::CORREO, 'password' => Hash::make('Clave-de-prueba-1'),
            'is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $org->id]);
        $u->assignRole('Médico');

        return $u;
    }

    private function fallidas(): int
    {
        return UserLoginLog::query()->where('status', 'failed')->count();
    }

    public function test_cada_intento_rechazado_por_el_bloqueo_agrega_una_fila_a_la_bitacora_de_accesos(): void
    {
        $u = $this->medico();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => self::CORREO, 'password' => 'Clave-equivocada-'.$i])->assertSessionHasErrors('email');
        }
        $antes = $this->fallidas();
        $this->assertGreaterThan(0, $antes);

        // Bloqueado: ni con la clave correcta entra, y cada intento queda registrado.
        $this->post('/login', ['email' => self::CORREO, 'password' => 'Clave-de-prueba-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame($antes + 1, $this->fallidas());

        $ultimo = UserLoginLog::query()->orderByDesc('id')->first();
        $this->assertSame($u->id, (int) $ultimo->user_id);
        $this->assertSame(self::CORREO, $ultimo->email_attempted, 'mismo campo que un fallo normal');
        $this->assertSame('127.0.0.1', $ultimo->ip_address);
        $this->assertNotNull($ultimo->occurred_at);

        $this->post('/login', ['email' => self::CORREO, 'password' => 'Otra-clave'])->assertSessionHasErrors('email');
        $this->assertSame($antes + 2, $this->fallidas());
        $this->assertSame(0, UserLoginLog::query()->where('status', 'success')->count());
    }

    public function test_el_bloqueo_de_un_correo_que_no_existe_queda_sin_usuario(): void
    {
        $this->medico();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'no-existe@example.test', 'password' => 'Clave-'.$i]);
        }
        $antes = $this->fallidas();

        $this->post('/login', ['email' => 'no-existe@example.test', 'password' => 'Clave-5'])->assertSessionHasErrors('email');

        $this->assertSame($antes + 1, $this->fallidas());
        $ultimo = UserLoginLog::query()->orderByDesc('id')->first();
        $this->assertNull($ultimo->user_id);
        $this->assertSame('no-existe@example.test', $ultimo->email_attempted);
    }
}
