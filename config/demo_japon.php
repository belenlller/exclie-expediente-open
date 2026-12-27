<?php

/*
| Páginas de demostración de la edición de Japón: siete soluciones de ejemplo en japonés, inglés y español (/demo-soluciones),
| públicas, con datos ficticios y sin guardar nada. Apagadas por omisión: sin la marca, sus rutas responden 404.
|
| Nadie lee `demo_japon.sitio` directo: se pregunta a App\Domain\Demo\Services\SitioDemoJapon::activo().
| No la enciendas en una instalación que atiende pacientes: son páginas abiertas pensadas para una demostración aparte.
*/
return [
    'sitio' => (bool) env('DEMO_SITIO_JAPON', false),
];
