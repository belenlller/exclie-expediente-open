<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\GoogleCloudStorageServiceProvider::class,
    // Paquete interno (packages/) cargado por PSR-4 de la app, sin composer require:
    // así el deploy es un rsync + dump-autoload, sin operaciones de red en prod.
    Exclie\DataExport\DataExportServiceProvider::class,
];
