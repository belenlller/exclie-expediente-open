<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Events\PatientAccessGranted;
use App\Domain\Clinical\Events\PatientAccessRevoked;
use App\Domain\Clinical\Events\PatientCreated;
use App\Domain\Identity\Actions\CreatePatientAction;
use App\Domain\Identity\DTOs\PatientDTO;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Listeners\LogPatientAccessChange;
use App\Listeners\LogUserAuthActivity;
use App\Listeners\SharePatientWithTeamMembers;
use App\Models\DoctorTeamMember;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserLoginLog;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Events\DiscoverEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use ReflectionFunction;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cada listener corre una sola vez por evento (2026-11-25). Los listeners de app/Listeners se registraban dos veces: a
 * mano en AppServiceProvider y por el descubrimiento automático de eventos de Laravel (métodos handle* de esa carpeta).
 * Cada login, logout o intento fallido dejaba dos filas en user_login_logs, y cada concesión de acceso a un paciente
 * dos filas en patient_access_logs; al crear un paciente con equipo, la concesión misma corría dos veces por miembro,
 * así que quedaban cuatro filas por miembro. Datos ficticios.
 */
class EventosUnaSolaVezTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-de-prueba-1';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->org = Organization::create(['name' => 'Clínica ficticia', 'slug' => 'clinica-'.uniqid(), 'status' => 'active']);
    }

    private function medico(string $sufijo): User
    {
        $u = User::factory()->create([
            'email' => "eventos-{$sufijo}@example.test",
            'password' => Hash::make(self::CLAVE),
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function miembroDelEquipoDe(User $principal, string $sufijo): User
    {
        $miembro = $this->medico($sufijo);
        DoctorTeamMember::create([
            'organization_id' => $this->org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_by_user_id' => $principal->id,
        ]);

        return $miembro;
    }

    private function filasDeAcceso(Patient $paciente, string $accion): int
    {
        return DB::table('patient_access_logs')->where('patient_id', $paciente->id)->where('action', $accion)->count();
    }

    // ── Bitácora de accesos al sistema (user_login_logs) ─────────────────────────────────────────────────────────

    public function test_un_login_exitoso_deja_una_sola_fila_en_la_bitacora_de_accesos(): void
    {
        $u = $this->medico('login');

        $this->post('/login', ['email' => $u->email, 'password' => self::CLAVE])->assertRedirect();

        $this->assertAuthenticatedAs($u);
        $this->assertSame(1, UserLoginLog::query()->where('user_id', $u->id)->where('status', 'success')->count());
        $this->assertSame(1, UserLoginLog::query()->count(), 'el login no deja filas de otro tipo');
    }

    public function test_un_logout_deja_una_sola_fila_en_la_bitacora_de_accesos(): void
    {
        $u = $this->medico('logout');
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->actingAs($u)->post('/logout')->assertRedirect('/v2/login');

        $this->assertGuest();
        $this->assertSame(1, UserLoginLog::query()->where('user_id', $u->id)->where('status', 'logout')->count());
    }

    public function test_un_intento_fallido_deja_una_sola_fila_en_la_bitacora_de_accesos(): void
    {
        $u = $this->medico('fallo');

        $this->post('/login', ['email' => $u->email, 'password' => 'Clave-equivocada'])->assertSessionHasErrors('email');

        $this->assertGuest();
        $fallidas = UserLoginLog::query()->where('status', 'failed')->get();
        $this->assertCount(1, $fallidas);
        $this->assertSame($u->id, (int) $fallidas->first()->user_id);
    }

    public function test_un_intento_rechazado_por_el_bloqueo_deja_una_sola_fila(): void
    {
        $u = $this->medico('bloqueo');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'Clave-equivocada-'.$i])->assertSessionHasErrors('email');
        }
        $antes = UserLoginLog::query()->where('status', 'failed')->count();

        // Bloqueado: ni con la clave correcta entra.
        $this->post('/login', ['email' => $u->email, 'password' => self::CLAVE])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame($antes + 1, UserLoginLog::query()->where('status', 'failed')->count());
    }

    // ── Bitácora de acceso a expedientes (patient_access_logs) ───────────────────────────────────────────────────

    public function test_conceder_acceso_a_un_paciente_deja_una_sola_fila(): void
    {
        $titular = $this->medico('titular');
        $invitado = $this->medico('invitado');
        $paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $titular->id]);

        $paciente->grantAccessTo($invitado, 'guest', ['view_all_consultations' => true], 'Nota ficticia', $titular->id);

        $filas = DB::table('patient_access_logs')->where('patient_id', $paciente->id)->get();
        $this->assertCount(1, $filas);
        $this->assertSame('granted', $filas->first()->action);
        $this->assertSame($invitado->id, (int) $filas->first()->doctor_user_id);
        $this->assertSame($titular->id, (int) $filas->first()->action_by_user_id);
    }

    public function test_revocar_acceso_a_un_paciente_deja_una_sola_fila(): void
    {
        $titular = $this->medico('titular-r');
        $invitado = $this->medico('invitado-r');
        $paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $titular->id]);
        $paciente->grantAccessTo($invitado, 'guest', null, null, $titular->id);

        $paciente->revokeAccessFrom($invitado, $titular->id, 'Motivo ficticio');

        $this->assertSame(1, $this->filasDeAcceso($paciente, 'revoked'));
        $this->assertFalse($paciente->doctors()->where('users.id', $invitado->id)->exists());
    }

    public function test_crear_un_paciente_con_equipo_de_tres_concede_tres_veces_y_deja_tres_filas(): void
    {
        $principal = $this->medico('principal');
        $miembros = collect([1, 2, 3])->map(fn (int $i) => $this->miembroDelEquipoDe($principal, "miembro-{$i}"));
        $concesiones = 0;
        Event::listen(PatientAccessGranted::class, function () use (&$concesiones): void {
            $concesiones++;
        });

        $paciente = app(CreatePatientAction::class)->execute(new PatientDTO([
            'first_name' => 'Paciente', 'paternal_last_name' => 'Ficticio', 'maternal_last_name' => 'Prueba',
            'sex' => 'F', 'birth_date' => '1990-01-01',
        ]), $this->org->id, $principal);

        // Una concesión y una fila de bitácora por miembro (antes: 2 concesiones y 4 filas por miembro).
        $this->assertSame(['concesiones' => 3, 'filas_bitacora' => 3, 'pivote' => 3], [
            'concesiones' => $concesiones,
            'filas_bitacora' => $this->filasDeAcceso($paciente, 'granted'),
            'pivote' => DB::table('doctor_patient')->where('patient_id', $paciente->id)
                ->whereIn('user_id', $miembros->pluck('id'))->count(),
        ]);
    }

    // ── Registro de listeners ────────────────────────────────────────────────────────────────────────────────────

    public function test_ningun_listener_esta_registrado_dos_veces_para_el_mismo_evento(): void
    {
        $repetidos = [];
        foreach (Event::getRawListeners() as $evento => $listeners) {
            $cuenta = array_count_values(array_map(fn ($l) => $this->identificar($l), $listeners));
            foreach ($cuenta as $listener => $veces) {
                if ($veces > 1) {
                    $repetidos[] = "{$evento} → {$listener} ({$veces} veces)";
                }
            }
        }

        $this->assertSame([], $repetidos, 'Listener registrado más de una vez para el mismo evento');
    }

    /**
     * Cada método handle* / __invoke de app/Listeners (lo que encontraría el descubrimiento automático) y los que se
     * registran con otro nombre quedan registrados exactamente una vez: ni duplicados ni olvidados.
     */
    public function test_cada_listener_de_la_app_esta_registrado_exactamente_una_vez(): void
    {
        $esperados = [
            PatientAccessGranted::class => [LogPatientAccessChange::class.'@handleGranted'],
            PatientAccessRevoked::class => [LogPatientAccessChange::class.'@handleRevoked'],
            PatientCreated::class => [SharePatientWithTeamMembers::class.'@handle'],
            Login::class => [LogUserAuthActivity::class.'@handleLogin'],
            Logout::class => [LogUserAuthActivity::class.'@handleLogout'],
            Failed::class => [LogUserAuthActivity::class.'@handleFailed'],
            Lockout::class => [LogUserAuthActivity::class.'@logLockout'],
        ];
        foreach (DiscoverEvents::within([app_path('Listeners')], base_path()) as $evento => $listeners) {
            $esperados[$evento] = array_values(array_unique([...($esperados[$evento] ?? []), ...$listeners]));
        }

        $registrados = Event::getRawListeners();
        $mal = [];
        foreach ($esperados as $evento => $listeners) {
            $ids = array_map(fn ($l) => $this->identificar($l), $registrados[$evento] ?? []);
            foreach ($listeners as $listener) {
                $veces = count(array_keys($ids, $listener, true));
                if ($veces !== 1) {
                    $mal[] = "{$evento} → {$listener} ({$veces} veces)";
                }
            }
        }

        $this->assertSame([], $mal, 'Cada listener de app/Listeners debe quedar registrado una sola vez (en AppServiceProvider)');
    }

    /** Clase@método del listener tal como lo resuelve el Dispatcher; los closures, por archivo y línea. */
    private function identificar(mixed $listener): string
    {
        if ($listener instanceof Closure) {
            $r = new ReflectionFunction($listener);

            return 'Closure@'.$r->getFileName().':'.$r->getStartLine();
        }

        if (is_string($listener) || is_array($listener)) {
            [$clase, $metodo] = is_array($listener) ? $listener : Str::parseCallback($listener, 'handle');
            $clase = is_object($clase) ? $clase::class : ltrim((string) $clase, '\\');
            if (class_exists($clase) && ! method_exists($clase, $metodo)) {
                $metodo = '__invoke';
            }

            return $clase.'@'.$metodo;
        }

        return is_object($listener) ? $listener::class.'@__invoke' : get_debug_type($listener);
    }
}
