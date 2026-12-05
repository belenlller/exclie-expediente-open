<?php

namespace App\Http\Controllers;

use App\Models\ShortLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ShortLinkController extends Controller
{
    public function redirect(Request $request, string $slug): RedirectResponse|Response
    {
        $link = ShortLink::where('slug', $slug)->first();

        if (! $link) {
            return response()->view('short-links.error', [
                'title' => 'Enlace no encontrado',
                'subtitle' => 'El enlace que intentas abrir no existe o fue eliminado.',
                'icon' => 'mdi-link-off',
            ], 404);
        }

        if ($link->isExpired()) {
            return response()->view('short-links.error', [
                'title' => 'Este enlace ha expirado',
                'subtitle' => 'Por seguridad, los enlaces a documentos médicos solo duran un tiempo limitado. Contacta a tu médico para recibir uno nuevo.',
                'icon' => 'mdi-clock-alert-outline',
            ], 410);
        }

        // Record click (fail-safe — never block the redirect).
        try {
            $link->recordClick();
        } catch (\Throwable $e) {
            // Ignore: analytics shouldn't break the user flow.
        }

        return redirect()->away($link->target_url, 302);
    }
}
