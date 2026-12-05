<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Verifica que las rutas legacy v1 aceptan filenames con caracteres
 * hispanos (acentos, ñ, ü), espacios y paréntesis. Antes del fix,
 * el regex `where('filename', ...)` rechazaba estos chars y devolvía
 * 404 a nivel de routing — antes incluso de tocar el controlador.
 *
 * Solo valida el matching del RouteCollection, no dispatch ni auth.
 */
class LegacyAssetRouteTest extends TestCase
{
    public function test_patient_legacy_route_accepts_hispanic_chars(): void
    {
        $cases = [
            'Paciente Ficticio Ñandú_Ejemplar_682b5d3d8f925',
            'RODILLA IZQ. LAT.',
            '0001 (1)(10).jpg',
            'RESÚMEN_clínico.pdf',
            'paciente_ñoño.jpg',
        ];

        foreach ($cases as $filename) {
            $encoded = rawurlencode($filename);
            $request = Request::create("/clinical/patients/5669/legacy/files/{$encoded}", 'GET');
            $route = app('router')->getRoutes()->match($request);

            $this->assertNotNull(
                $route,
                "Filename rechazado por router (patients.legacy.file): {$filename}"
            );
            $this->assertSame('clinical.patients.legacy.file', $route->getName());
        }
    }

    public function test_consultation_legacy_image_route_accepts_special_chars(): void
    {
        $cases = [
            '6DCD00E6-CFAD-4191-92BF-CD4ABF7BF78F',
            'imagen con espacios.jpg',
            'foto (copia).png',
            'álgo_acentuado.jpeg',
        ];

        foreach ($cases as $filename) {
            $encoded = rawurlencode($filename);
            $request = Request::create("/clinical/consultations/99440/legacy-image/{$encoded}", 'GET');
            $route = app('router')->getRoutes()->match($request);

            $this->assertNotNull(
                $route,
                "Filename rechazado por router (consultations.legacy-image): {$filename}"
            );
            $this->assertSame('clinical.consultations.legacy-image', $route->getName());
        }
    }
}
