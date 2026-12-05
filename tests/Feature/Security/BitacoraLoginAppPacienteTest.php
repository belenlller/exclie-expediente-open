<?php

namespace Tests\Feature\Security;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserLoginLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento 3 de la revisión de seguridad (2026-11-25): el login de la app del paciente (POST /api/patient/login)
 * no dejaba fila en user_login_logs ni al entrar ni al fallar, porque no pasa por Auth::attempt y no dispara los
 * eventos Login/Failed. Ahora los dispara y los registra el mismo listener que el login web (LogUserAuthActivity):
 * una fila por intento, el correo tal como se tecleó en los fallidos y nunca la contraseña. Datos ficticios.
 */
class BitacoraLoginAppPacienteTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-ficticia-de-la-app-1';

    private const CORREO = 'paciente-app@example.test';

    private User $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $org = Organization::create(['name' => 'Clínica ficticia', 'slug' => 'clinica-'.uniqid(), 'status' => 'active']);
        $this->paciente = User::factory()->create([
            'email' => self::CORREO, 'password' => Hash::make(self::CLAVE), 'is_active' => true, 'password_changed_at' => now(),
        ]);
        $this->paciente->assignRole('Paciente');
        Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $this->paciente->id]);
    }

    private function entrar(string $correo, string $clave): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/patient/login', ['email' => $correo, 'password' => $clave, 'device_name' => 'Teléfono ficticio']);
    }

    private function assertSinClaveEnLaBitacora(string ...$claves): void
    {
        $filas = json_encode(DB::table('user_login_logs')->get()->all());
        foreach ($claves as $clave) {
            $this->assertStringNotContainsString($clave, $filas, 'La contraseña no se guarda en la bitácora');
        }
    }

    public function test_un_login_correcto_deja_una_fila_de_exito(): void
    {
        $this->entrar(self::CORREO, self::CLAVE)->assertOk()->assertJsonStructure(['token']);

        $filas = UserLoginLog::query()->get();
        $this->assertCount(1, $filas, 'una fila por intento');
        $this->assertSame(['user_id' => $this->paciente->id, 'status' => 'success', 'email_attempted' => null],
            ['user_id' => (int) $filas->first()->user_id, 'status' => $filas->first()->status, 'email_attempted' => $filas->first()->email_attempted]);
        $this->assertNotNull($this->paciente->fresh()->last_login_at);
        $this->assertSinClaveEnLaBitacora(self::CLAVE);
    }

    public function test_una_contrasena_equivocada_deja_una_fila_fallida_con_el_correo_tecleado(): void
    {
        $this->entrar(self::CORREO, 'Clave-equivocada-1')->assertStatus(401);

        $filas = UserLoginLog::query()->get();
        $this->assertCount(1, $filas);
        $this->assertSame(['user_id' => $this->paciente->id, 'status' => 'failed', 'email_attempted' => self::CORREO],
            ['user_id' => (int) $filas->first()->user_id, 'status' => $filas->first()->status, 'email_attempted' => $filas->first()->email_attempted]);
        $this->assertSinClaveEnLaBitacora('Clave-equivocada-1');
    }

    public function test_un_correo_que_no_existe_deja_una_fila_fallida_sin_usuario(): void
    {
        $this->entrar('nadie@example.test', 'Clave-equivocada-2')->assertStatus(401);

        $filas = UserLoginLog::query()->get();
        $this->assertCount(1, $filas);
        $this->assertNull($filas->first()->user_id);
        $this->assertSame(['failed', 'nadie@example.test'], [$filas->first()->status, $filas->first()->email_attempted]);
        $this->assertSinClaveEnLaBitacora('Clave-equivocada-2');
    }

    public function test_una_cuenta_clinica_o_desactivada_queda_como_intento_fallido(): void
    {
        $medico = User::factory()->create(['email' => 'medico-app@example.test', 'password' => Hash::make(self::CLAVE), 'is_active' => true]);
        $medico->assignRole('Médico');
        $this->entrar('medico-app@example.test', self::CLAVE)->assertStatus(403);

        $this->paciente->forceFill(['is_active' => false])->save();
        $this->entrar(self::CORREO, self::CLAVE)->assertStatus(403);

        // No se emitió token: no cuentan como entrada, sino como intento rechazado, una fila cada uno.
        $this->assertSame([[$medico->id, 'failed'], [$this->paciente->id, 'failed']],
            UserLoginLog::query()->orderBy('id')->get()->map(fn ($f) => [(int) $f->user_id, $f->status])->all());
        $this->assertSinClaveEnLaBitacora(self::CLAVE);
    }

    public function test_una_peticion_incompleta_no_es_un_intento_y_no_deja_fila(): void
    {
        // Igual que el login web: si la validación rechaza la petición no hubo intento de autenticación.
        $this->postJson('/api/patient/login', ['email' => self::CORREO, 'device_name' => 'Teléfono ficticio'])->assertUnprocessable();

        $this->assertSame(0, UserLoginLog::query()->count());
    }
}
