<?php

declare(strict_types=1);

namespace Exclie\DataExport;

use Exclie\DataExport\Contracts\ExportProfile;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class DataExportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/data-export.php', 'data-export');

        // Redactor no es autowireable (recibe el array de claves) — se arma desde config.
        $this->app->singleton(\Exclie\DataExport\Services\Redactor::class,
            fn () => \Exclie\DataExport\Services\Redactor::fromConfig());

        // Cada aplicación amarra su propio perfil en su AppServiceProvider:
        //   $this->app->bind(ExportProfile::class, ExclieExportProfile::class);
        // bindIf y NO bind: este provider puede registrarse después del de la app, y un
        // bind normal pisaría el perfil ya declarado (nos pasó en la primera prueba).
        $this->app->bindIf(ExportProfile::class, function () {
            throw new RuntimeException(
                'No hay ExportProfile registrado. Cada aplicación debe declarar qué exporta '
                .'y cómo lo acota al titular. Ver README → "Uso: la aplicación declara su perfil".'
            );
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/data-export.php' => config_path('data-export.php'),
            ], 'data-export-config');

            $this->commands([
                \Exclie\DataExport\Console\PurgeExpiredExports::class,
            ]);
        }

        // El schedule de data-export:purge lo declara la app en routes/console.php
        // (Console\Kernel es código muerto en este proyecto).
    }
}
