<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas no deben depender de que exista un build de Vite
        // (public/build/manifest.json): en worktrees limpios o CI no lo hay
        // y toda respuesta Inertia completa (GET) reventaba con 500.
        $this->withoutVite();

        // SGSI A.8.31 (separación de entornos): ninguna prueba sale a la red
        // real. Toda llamada por el cliente Http de Laravel tiene que estar
        // simulada con Http::fake(); si no, la prueba truena aquí en vez de
        // mandar datos a Google, Stripe u otro tercero con la llave del .env.
        \Illuminate\Support\Facades\Http::preventStrayRequests();
    }
}
