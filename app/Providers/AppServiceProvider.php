<?php

namespace App\Providers;

use App\Domain\AiProxy\Services\AiProxyService;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Billing\Services\AiCreditService;
use App\Domain\Clinical\Events\PatientAccessGranted;
use App\Domain\Clinical\Events\PatientAccessRevoked;
use App\Domain\Clinical\Events\PatientCreated;
use App\Listeners\LogPatientAccessChange;
use App\Listeners\LogUserAuthActivity;
use App\Listeners\SharePatientWithTeamMembers;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use App\Models\DermatomeAssessment;
use App\Models\DoctorResource;
use App\Policies\DermatomeAssessmentPolicy;
use App\Policies\DoctorResourcePolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Los listeners de la app se registran una sola vez, a mano, en boot() (Event::listen). El descubrimiento
        // automático de Laravel (métodos handle* de app/Listeners) los registraba por segunda vez y cada evento corría su
        // listener dos veces: filas dobles en user_login_logs y patient_access_logs (2026-11-25). Se apaga aquí, antes
        // de que el EventServiceProvider del framework haga el descubrimiento al arrancar. Un listener nuevo se registra
        // en boot(); EventosUnaSolaVezTest falla si queda sin registrar o repetido.
        \Illuminate\Foundation\Support\Providers\EventServiceProvider::disableEventDiscovery();

        // Perfil de exportación de datos: qué exporta Exclie y cómo lo acota al titular.
        // Ver packages/exclie/laravel-data-export/README.md.
        $this->app->bind(
            \Exclie\DataExport\Contracts\ExportProfile::class,
            \App\Export\ExclieExportProfile::class,
        );

        // Custodia de la e.firma: Cloud KMS en PROD, KEK local en dev/tests (config/signing.php).
        $this->app->bind(
            \App\Domain\Signing\Contracts\KeyCustodian::class,
            fn () => config('signing.custodian') === 'kms'
                ? new \App\Domain\Signing\Services\KmsKeyCustodian
                : new \App\Domain\Signing\Services\LocalKeyCustodian,
        );

        $this->app->singleton(AiProxyService::class, function ($app) {
            return new AiProxyService(
                creditService: $app->make(AiCreditService::class),
            );
        });

        $this->app->singleton(AiUsageTracker::class, function ($app) {
            return new AiUsageTracker(
                creditService: $app->make(AiCreditService::class),
            );
        });

        // El colector de violaciones CSP escribe en su canal dedicado `csp`
        // (config/logging.php) en lugar del log general. Binding contextual: el
        // controlador solo declara Psr\Log\LoggerInterface (DI puro, testeable
        // sin boot) y aquí se le inyecta el canal correcto.
        $this->app->when(\App\Http\Controllers\Security\CspReportController::class)
            ->needs(\Psr\Log\LoggerInterface::class)
            ->give(fn () => \Illuminate\Support\Facades\Log::channel('csp'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fechas clínicas SIEMPRE en español, sin depender de APP_LOCALE del .env.
        // Laravel propaga app.locale a Carbon, así que un .env con APP_LOCALE=en dejaría
        // recetas y órdenes con "18 DE AUGUST DE 2026" (es lo que le pasó al sistema
        // legacy). El middleware DetectPublicLocale sigue mandando en la landing pública,
        // porque corre después del boot.
        \Carbon\Carbon::setLocale('es');

        // Cada mensaje de validación, completo en un solo idioma (en español es el validador de Laravel tal cual).
        $this->callAfterResolving('validator', fn (\Illuminate\Validation\Factory $fabrica) => $fabrica->resolver(
            fn ($traductor, array $datos, array $reglas, array $mensajes, array $nombres) => new \App\Support\ValidadorEnUnIdioma($traductor, $datos, $reglas, $mensajes, $nombres),
        ));

        // Fuera de producción, asignar un atributo que no está en $fillable LANZA en vez de
        // descartarse en silencio. Así cazamos en la suite los update() que responden éxito
        // sin guardar nada (familia H-012/H-013/H-014/H-015). En PROD no se lanza (no tumbar
        // flujos de médicos con descartes aún no cazados): el descarte se conserva pero queda
        // un warning en laravel.log con modelo + nombres de atributo, sin valores (H-017).
        \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes();
        if ($this->app->isProduction()) {
            \Illuminate\Database\Eloquent\Model::handleDiscardedAttributeViolationUsing(new \App\Logging\DiscardedAttributeReporter);
        }

        // Páginas de demostración de la edición de Japón (routes/demo-japon.php), por cuenta y dirección.
        RateLimiter::for('demo-japon-consulta', fn (Request $r): Limit => Limit::perMinute(60)->by($r->user()?->getAuthIdentifier().'|'.$r->ip()));

        // Explicit policy binding to avoid environment differences in policy discovery.
        Gate::policy(DoctorResource::class, DoctorResourcePolicy::class);
        Gate::policy(DermatomeAssessment::class, DermatomeAssessmentPolicy::class);
        Gate::policy(\App\Models\SecurityIncident::class, \App\Policies\SecurityIncidentPolicy::class);
        Gate::policy(\App\Models\Patient::class, \App\Policies\PatientPolicy::class);

        // Claude vía Vertex AI Model Garden (billing de Google Cloud).
        // Reusa el provider/gateway oficial de Anthropic con transporte Vertex.
        $this->app->make(\Laravel\Ai\AiManager::class)->extend('vertex-anthropic', function ($app, array $config) {
            return new \Laravel\Ai\Providers\AnthropicProvider(
                new \App\Ai\Vertex\VertexAnthropicGateway($app['events']),
                $config,
                $app->make(\Illuminate\Contracts\Events\Dispatcher::class),
            );
        });

        // Gemini de laravel/ai sobre Vertex AI (PHI dentro del contrato de
        // Google Cloud). Es el driver por defecto del provider 'gemini'.
        $this->app->make(\Laravel\Ai\AiManager::class)->extend('vertex-gemini', function ($app, array $config) {
            return new \Laravel\Ai\Providers\GeminiProvider(
                new \App\Ai\Vertex\VertexGeminiGateway($app['events']),
                $config,
                $app->make(\Illuminate\Contracts\Events\Dispatcher::class),
            );
        });

        // Patient access audit trail
        Event::listen(PatientAccessGranted::class, [LogPatientAccessChange::class, 'handleGranted']);
        Event::listen(PatientAccessRevoked::class, [LogPatientAccessChange::class, 'handleRevoked']);

        // Equipo médico: compartir paciente nuevo con miembros del equipo
        Event::listen(PatientCreated::class, [SharePatientWithTeamMembers::class, 'handle']);

        // Auth activity tracking (logins, logouts, intentos fallidos)
        Event::listen(Login::class, [LogUserAuthActivity::class, 'handleLogin']);
        Event::listen(Logout::class, [LogUserAuthActivity::class, 'handleLogout']);
        Event::listen(Failed::class, [LogUserAuthActivity::class, 'handleFailed']);
        // Intentos rechazados por el bloqueo de 5 intentos (seguimiento 2, 2026-11-25). Ver logLockout.
        Event::listen(Lockout::class, [LogUserAuthActivity::class, 'logLockout']);

        if (app()->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Gate::define('manage-widgets', function ($user): bool {
            return (bool) ($user?->is_admin);
        });

        // Cerrar sesión cierra la ventana de firma de la e.firma.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($event) {
            if ($event->user instanceof \App\Models\User) {
                app(\App\Domain\Signing\Services\UnlockVault::class)->lock($event->user, 'logout');
            }
        });

        Gate::define('use-signed-documents', fn ($user): bool => \App\Domain\Signing\Services\ComplianceRollout::enabledFor($user));

        // IA clínica por rol (revisión de acceso a la IA, 2026-11-28): reglas y medición en ClinicalAiAccess.
        Gate::define('ia-clinica', fn ($user) => \App\Domain\Clinical\Services\ClinicalAiAccess::clinical($user));
        Gate::define('ia-medico', fn ($user) => \App\Domain\Clinical\Services\ClinicalAiAccess::doctor($user));

        Gate::define('access-clinical', function ($user): bool {
            if (! $user) {
                return false;
            }

            if ((bool) $user->is_admin) {
                return true;
            }

            // Un paciente (sin ningún rol clínico) nunca entra al entorno
            // clínico, aunque sea miembro de una organización (sandbox demo,
            // invitaciones antiguas). Registro separado médico/paciente, 2026-10-02.
            if ($user->isPatientOnly()) {
                return false;
            }

            if (! $user->current_organization_id) {
                return false;
            }

            // Membership check (simple, apto para hosting compartido; no full RBAC yet).
            return $user->organizations()
                ->whereKey($user->current_organization_id)
                ->exists();
        });

        Vite::prefetch(concurrency: 3);
    }
}
