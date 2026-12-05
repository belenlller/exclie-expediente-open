<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * NOTE: This middleware does NOT work for Inertia component remapping.
 *
 * Laravel calls prepareResponse() (which invokes Inertia\Response::toResponse())
 * INSIDE the pipeline — before any middleware can intercept the raw Inertia\Response.
 * By the time this middleware sees $response, it's already an Illuminate\Http\Response.
 *
 * The working solution is in routes/web.php: closures that call the controller,
 * swap $this->component via closure binding on the Inertia\Response object,
 * and THEN return it for Laravel to convert.
 *
 * Kept for reference. Do not apply to routes.
 */
class UseV2Layout
{
    private const VIEW_MAP = [
        'Dashboard' => 'V2/Dashboard',
        'Clinical/Patients/Index' => 'V2/Patients/Index',
        'Clinical/Patients/Create' => 'V2/Patients/Create',
        'Clinical/Patients/Show' => 'V2/Patients/Show',
        'Clinical/Consultations/Index' => 'V2/Consultations/Index',
        'Clinical/Consultations/Create' => 'V2/Consultations/Create',
        'Clinical/Consultations/Show' => 'V2/Consultations/Show',
    ];

    public function handle(Request $request, Closure $next): Response|InertiaResponse
    {
        $response = $next($request);

        // This check always fails — $response is Illuminate\Http\Response, not Inertia\Response
        if ($response instanceof InertiaResponse) {
            $component = (fn () => $this->component)->call($response);

            if (isset(self::VIEW_MAP[$component])) {
                (fn () => $this->component = self::VIEW_MAP[$component])->call($response);
            }
        }

        return $response;
    }
}
