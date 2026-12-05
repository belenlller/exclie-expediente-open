<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\LinkGoogleAccountNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Login con Google (2026-10-02):
 * - el login solo pide openid/email/profile (Calendar va aparte, solo médicos);
 * - correo existente sin Google ligado → exige vincular (H-006);
 * - correo nuevo → elegir perfil antes de crear la cuenta (H-005).
 */
class GoogleAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Administrador', 'Super Admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        Organization::create(['name' => 'Clínica grande', 'slug' => 'clinica-grande', 'status' => 'active']);
    }

    private function fakeGoogleUser(string $id, string $email, string $name = 'Persona Google', bool $verified = true): SocialiteUser
    {
        $user = (new SocialiteUser)
            ->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verified, 'name' => $name])
            ->map(['id' => $id, 'email' => $email, 'name' => $name, 'avatar' => 'https://example.com/a.png']);
        $user->token = 'access-token-'.$id;
        $user->refreshToken = 'refresh-token-'.$id;
        $user->expiresIn = 3600;

        return $user;
    }

    private function mockGoogleCallback(SocialiteUser $googleUser): void
    {
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    private function scopesFromRedirect(string $location): array
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return [preg_split('/[\s+]+/', (string) ($query['scope'] ?? '')), $query];
    }

    public function test_google_login_only_requests_identity_scopes_not_calendar(): void
    {
        $response = $this->get('/auth/google');
        $response->assertRedirect();

        [$scopes, $query] = $this->scopesFromRedirect($response->headers->get('Location'));

        $this->assertEqualsCanonicalizing(['openid', 'email', 'profile'], $scopes);
        $this->assertStringNotContainsString('calendar', $query['scope']);
        $this->assertArrayNotHasKey('access_type', $query);
        $this->assertSame('login', session(GoogleAuthController::INTENT_SESSION_KEY));
    }

    public function test_calendar_scopes_are_requested_only_when_a_doctor_connects_the_agenda(): void
    {
        $org = Organization::create(['name' => 'Consultorio', 'slug' => 'consultorio-cal', 'status' => 'active']);
        $doctor = User::factory()->create(['current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $doctor->assignRole('Médico');
        $doctor->organizations()->attach($org->id, ['role' => 'member']);

        $response = $this->actingAs($doctor)->get('/auth/google/connect');
        [$scopes, $query] = $this->scopesFromRedirect($response->headers->get('Location'));

        $this->assertContains('https://www.googleapis.com/auth/calendar.events', $scopes);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('true', $query['include_granted_scopes']);

        // Un paciente no puede conectar agenda.
        $patient = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'password_changed_at' => now()]);
        $patient->assignRole('Paciente');
        $this->actingAs($patient)->get('/auth/google/connect')->assertForbidden();
    }

    public function test_calendar_callback_stores_tokens_for_the_authenticated_doctor(): void
    {
        $org = Organization::create(['name' => 'Consultorio', 'slug' => 'consultorio-cb', 'status' => 'active']);
        $doctor = User::factory()->create(['current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $doctor->assignRole('Médico');
        $doctor->organizations()->attach($org->id, ['role' => 'member']);

        $this->mockGoogleCallback($this->fakeGoogleUser('g-cal-1', $doctor->email));

        $this->actingAs($doctor)
            ->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'calendar'])
            ->get('/auth/google/callback?code=abc&state=x')
            ->assertRedirect(route('v2.profile.edit'));

        $doctor->refresh();
        $this->assertSame('g-cal-1', $doctor->google_id);
        $this->assertSame('access-token-g-cal-1', $doctor->google_token);
        $this->assertSame('refresh-token-g-cal-1', $doctor->google_refresh_token);
        $this->assertTrue($doctor->google_calendar_enabled);
    }

    public function test_new_email_is_not_created_until_profile_is_chosen(): void
    {
        $this->mockGoogleCallback($this->fakeGoogleUser('g-new-1', 'nuevo.medico@gmail.com', 'Carlos Nuevo Ruiz'));

        $this->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'login'])
            ->get('/auth/google/callback?code=abc&state=x')
            ->assertRedirect(route('auth.google.register'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'nuevo.medico@gmail.com']);

        $this->get('/auth/google/registro')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Auth/GoogleRegister', false)
                ->where('google.email', 'nuevo.medico@gmail.com'));

        // Sin perfil / sin aviso: no crea nada.
        $this->post('/auth/google/registro', [])->assertSessionHasErrors(['perfil', 'acepta_aviso']);
        $this->assertDatabaseMissing('users', ['email' => 'nuevo.medico@gmail.com']);

        $this->post('/auth/google/registro', ['perfil' => 'medico', 'acepta_aviso' => '1'])
            ->assertRedirect(route('v2.onboarding.index'));

        $user = User::where('email', 'nuevo.medico@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-new-1', $user->google_id);
        $this->assertSame('google', $user->registered_via);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('Médico'));
        $this->assertNotSame(1, (int) $user->current_organization_id);
        $this->assertSame(Organization::KIND_CLINIC, Organization::find($user->current_organization_id)->kind);
        // El login no guarda tokens de Calendar.
        $this->assertNull($user->google_token);
    }

    public function test_new_email_can_register_as_patient_via_google(): void
    {
        $this->mockGoogleCallback($this->fakeGoogleUser('g-pac-1', 'paciente.nuevo@gmail.com'));

        $this->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'login'])
            ->get('/auth/google/callback?code=abc&state=x');

        $this->post('/auth/google/registro', ['perfil' => 'paciente', 'acepta_aviso' => '1'])
            ->assertRedirect(route('v2.portal.intake'));

        $user = User::where('email', 'paciente.nuevo@gmail.com')->firstOrFail();
        $this->assertTrue($user->isPatientOnly());
        $this->assertSame(Organization::KIND_PATIENT_PERSONAL, Organization::find($user->current_organization_id)->kind);
    }

    public function test_existing_email_without_google_must_confirm_with_password_before_linking(): void
    {
        $existing = User::factory()->create([
            'email' => 'medica.marzo@example.com',
            'password' => Hash::make('secreta-123'),
            'is_active' => true,
            'is_onboarding_complete' => true,
        ]);
        $existing->assignRole('Médico');

        $this->mockGoogleCallback($this->fakeGoogleUser('g-exist-1', 'Medica.Marzo@example.com'));

        $this->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'login'])
            ->get('/auth/google/callback?code=abc&state=x')
            ->assertRedirect(route('auth.google.link'));

        // H-006: NO entra directo ni se liga solo.
        $this->assertGuest();
        $this->assertNull($existing->fresh()->google_id);

        $this->get('/auth/google/vincular')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('V2/Auth/GoogleLink', false));

        $this->post('/auth/google/vincular', ['password' => 'incorrecta'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($existing->fresh()->google_id);

        $this->post('/auth/google/vincular', ['password' => 'secreta-123'])->assertRedirect();
        $this->assertAuthenticatedAs($existing);
        $this->assertSame('g-exist-1', $existing->fresh()->google_id);
    }

    public function test_existing_email_can_link_through_signed_email_link(): void
    {
        Notification::fake();

        $existing = User::factory()->create([
            'email' => 'sin.password@example.com',
            'is_active' => true,
            'is_onboarding_complete' => true,
        ]);
        $existing->assignRole('Médico');

        $this->mockGoogleCallback($this->fakeGoogleUser('g-mail-1', 'sin.password@example.com'));
        $this->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'login'])
            ->get('/auth/google/callback?code=abc&state=x');

        $this->post('/auth/google/vincular/correo')->assertRedirect();

        $url = null;
        Notification::assertSentTo($existing, LinkGoogleAccountNotification::class, function ($notification) use (&$url, $existing) {
            $url = $notification->toMail($existing)->actionUrl;

            return true;
        });
        $this->assertNull($existing->fresh()->google_id);

        // Enlace manipulado: rechazado.
        $this->get($url.'x')->assertForbidden();

        $this->get($url)->assertRedirect();
        $this->assertAuthenticatedAs($existing);
        $this->assertSame('g-mail-1', $existing->fresh()->google_id);

        // Un solo uso.
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_known_google_id_logs_in_directly(): void
    {
        $user = User::factory()->create(['is_active' => true, 'is_onboarding_complete' => true]);
        $user->forceFill(['google_id' => 'g-known-1'])->save();
        $user->assignRole('Médico');

        $this->mockGoogleCallback($this->fakeGoogleUser('g-known-1', $user->email));

        $this->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'login'])
            ->get('/auth/google/callback?code=abc&state=x')
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
        // El login no toca tokens de Calendar.
        $this->assertNull($user->fresh()->google_token);
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        $this->mockGoogleCallback($this->fakeGoogleUser('g-unv-1', 'unverified@example.com', 'X', false));

        $this->withSession([GoogleAuthController::INTENT_SESSION_KEY => 'login'])
            ->get('/auth/google/callback?code=abc&state=x')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'unverified@example.com']);
    }
}
