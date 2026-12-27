<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica en el servidor el idioma que el usuario eligió en «Idioma y región» (users.preferred_language), para que los
 * mensajes de validación, de inicio de sesión, de contraseñas y de paginación le lleguen en su idioma. La interfaz lo recibe
 * aparte (HandleInertiaRequests comparte locale.language).
 *
 * Solo actúa con los idiomas que tienen archivos propios en lang/<idioma>/ (SERVER_LOCALES). Para todos los demás
 * (es, fr, ko, vacío, invitados) no hace nada: la petición sigue exactamente como antes, con el idioma por omisión de
 * la aplicación.
 *
 * Las fechas de Carbon se quedan como estaban: AppServiceProvider fija Carbon en español para que recetas y órdenes
 * no salgan con meses en otro idioma, y App::setLocale() lo movería (el proveedor de Carbon escucha LocaleUpdated).
 *
 * Al terminar la petición (terminate, después de mandar la respuesta, también la que va en flujo) regresa el idioma de
 * la aplicación y `app.locale` a lo que eran antes: en un proceso que atiende varias
 * peticiones (Octane, colas, pruebas) la siguiente no arrastra el idioma de esta. Con PHP-FPM cada petición ya empezaba
 * de cero.
 */
class ApplyUserLocale
{
    /** Idiomas con lang/<idioma>/{validation,auth,passwords,pagination}.php en este repositorio. */
    public const SERVER_LOCALES = ['en', 'ja'];

    /** Atributo de la petición con el idioma que había antes de cambiarlo (para terminate). */
    private const IDIOMA_ANTERIOR = 'apply_user_locale.anterior';

    /**
     * Idiomas que una pantalla de acceso (sin sesión) puede pedir con el encabezado IDIOMA_DE_ACCESO: los que tienen esas
     * pantallas traducidas (resources/js/i18n/idiomaDeAcceso.js). Así el error de contraseña y los avisos del segundo paso
     * salen en el idioma en que se ve la pantalla.
     */
    public const IDIOMAS_DE_ACCESO = ['ja'];

    public const ENCABEZADO_DE_ACCESO = 'X-Idioma-Acceso';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $language = $usuario?->preferred_language;
        if ($usuario === null) {
            // Sin sesión: solo si la pantalla de acceso lo pide y es uno de sus idiomas. Sin encabezado, como siempre.
            $pedido = $request->header(self::ENCABEZADO_DE_ACCESO);
            $language = in_array($pedido, self::IDIOMAS_DE_ACCESO, true) ? $pedido : null;
        }

        if (is_string($language) && in_array($language, self::SERVER_LOCALES, true)) {
            $request->attributes->set(self::IDIOMA_ANTERIOR, ['app' => App::getLocale(), 'config' => config('app.locale')]);
            $carbonLocale = Carbon::getLocale();
            App::setLocale($language);
            Carbon::setLocale($carbonLocale);
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $anterior = $request->attributes->get(self::IDIOMA_ANTERIOR);
        if (! is_array($anterior) || ! is_string($anterior['app'] ?? null)) {
            return;
        }

        $carbonLocale = Carbon::getLocale();
        App::setLocale($anterior['app']);
        config(['app.locale' => $anterior['config']]);
        Carbon::setLocale($carbonLocale);
        $request->attributes->remove(self::IDIOMA_ANTERIOR);
    }
}
