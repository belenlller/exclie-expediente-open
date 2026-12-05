<?php

// Mensajes de autenticación en español (2026-11-02). Antes caían al inglés del framework («These credentials do not
// match our records.») porque APP_LOCALE=es y no existía este archivo.
return [
    'failed' => 'Estas credenciales no coinciden con nuestros registros.',
    'password' => 'La contraseña es incorrecta.',
    'throttle' => 'Demasiados intentos de inicio de sesión. Intenta de nuevo en :seconds segundos.',
];
