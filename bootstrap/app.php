<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            require __DIR__.'/../routes/ai.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Keep cookies encrypted (including XSRF-TOKEN). Axios/Inertia will echo XSRF-TOKEN back
        // in the X-XSRF-TOKEN header, and Laravel will decrypt/validate it.
        $middleware->encryptCookies(except: []);

        $middleware->web(
            append: [
                // Idioma del servidor según «Idioma y región» del usuario; solo cambia algo para en y ja.
                \App\Http\Middleware\ApplyUserLocale::class,
                \App\Http\Middleware\HandleInertiaRequests::class,
                \App\Http\Middleware\EnsureOnboardingIsComplete::class,
                \App\Http\Middleware\EnsureUserIsActive::class,
                \App\Http\Middleware\EnsurePasswordChanged::class,
                // Cumplimiento 2026: reaceptación del aviso de privacidad versionado (pacientes del portal nuevo).
                \App\Http\Middleware\EnsureLegalDocumentsAccepted::class,
                // Sandbox demo: expira la sesión y bloquea salidas al mundo real.
                \App\Http\Middleware\DemoSessionGuard::class,
            ],
            // Replace the framework CSRF middleware so we can handle URL-encoded X-XSRF-TOKEN headers.
            // Laravel 13: el grupo web registra PreventRequestForgery (ValidateCsrfToken quedó como alias deprecado);
            // reemplazar la clase vieja dejaría de aplicar nuestras exclusiones (stripe/webhook, pacs/upload).
            replace: [
                \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class => \App\Http\Middleware\VerifyCsrfToken::class,
            ],
        );

        // Cabeceras de seguridad de línea base (control técnico SGSI, §D-2 del
        // Playbook; ISO/IEC 27001 A.8.20/A.8.23). Se registran como middleware
        // GLOBAL —no por grupo— para cubrir TODA respuesta, incluidas las rutas
        // que viven FUERA de los grupos `web`/`api` y que antes salían sin
        // endurecer:
        //   · `/up`  → health check registrado arriba en withRouting(health:).
        //   · `/mcp/{dev,emr,analytics}` → routes/ai.php, cargado en el closure
        //     `then:` (servers laravel-mcp); no recibe middleware de grupo.
        // Antes vivía duplicado en `->web()` + `->api()` y esas dos rutas quedaban
        // sin nosniff/HSTS/Referrer-Policy (seguimiento #4 del anexo SGSI, ciclo
        // 2026-08-29). El middleware es HttpFoundation puro e idempotente
        // (set() sobrescribe) y como global corre en la capa más externa, así que
        // también endurece las respuestas de error.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'ai.balance' => \App\Http\Middleware\CheckAiBalance::class,
            'ensure.patient.access' => \App\Http\Middleware\EnsurePatientAccess::class,
            'public.locale' => \App\Http\Middleware\DetectPublicLocale::class,
            'studio.access' => \App\Http\Middleware\EnsureStudioAccess::class,
            'demo.restricted' => \App\Http\Middleware\BlockDemoUserActions::class,
            'ia.rol' => \App\Http\Middleware\EnsureClinicalAiRole::class,
        ]);

        // El rol de la IA clínica se revisa antes de resolver los modelos de la URL: sin el rol, 403 exista o no el id
        // (revisión de acceso a la IA, 2026-11-28).
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\EnsureClinicalAiRole::class,
        );

        // Páginas de demostración de la edición de Japón: con la marca apagada, 404 antes que nada (sin contar peticiones).
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\EnsureInstalacionDemoJapon::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
