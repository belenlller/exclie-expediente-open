<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // false: la ruta storage/{path} del framework (storage.local) chocaba con storage.protected.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL'), '/').'/storage',
            'visibility' => 'public',
            'throw' => true,
            'report' => true,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        'legacy' => [
            'driver' => 'local',
            'root' => env('LEGACY_PATH', storage_path('app/legacy')),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        // Bucket de assets heredados de v1 (driveg/, archivos/{legacy_id}/, imagenes/pacientes/{legacy_id}/).
        // Lectura via LegacyAssetService → LegacyAssetController, autorizado por usuario+paciente.
        'legacy_v1' => [
            'driver' => 'gcs',
            'project_id' => env('GOOGLE_CLOUD_PROJECT_ID'),
            'key_file_path' => env('GOOGLE_CLOUD_KEY_FILE'),
            'bucket' => env('LEGACY_V1_BUCKET', 'bucket-de-la-instalacion'),
            'path_prefix' => env('LEGACY_V1_PREFIX', 'legacy-v1/'),
            'uniform_bucket_level_access' => env('GOOGLE_CLOUD_STORAGE_UBLA', true),
            'visibility' => null,
            'throw' => false,
            'report' => false,
        ],

        'gcs' => [
            'driver' => 'gcs',
            'project_id' => env('GOOGLE_CLOUD_PROJECT_ID'),
            'bucket' => env('GOOGLE_CLOUD_STORAGE_BUCKET'),
            'key_file_path' => env('GOOGLE_CLOUD_KEY_FILE'),
            'path_prefix' => env('GOOGLE_CLOUD_STORAGE_PATH_PREFIX', ''),
            // If enabled on the bucket, ACL-based visibility is not supported (recommended).
            'uniform_bucket_level_access' => env('GOOGLE_CLOUD_STORAGE_UBLA'),
            // With Uniform Bucket-Level Access enabled, object ACLs are disabled. Avoid visibility/ACL.
            // Rely on IAM + signed URLs instead.
            'visibility' => env('GOOGLE_CLOUD_STORAGE_VISIBILITY') ?: null,
            'throw' => env('GOOGLE_CLOUD_STORAGE_THROW', true),
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    // Sin enlace public/storage: el disco public tiene fotos clínicas y resultados de pacientes y se
    // sirve con sesión por la ruta storage.protected (ProtectedStorageController). No volver a enlazarlo.
    'links' => [],

    // Private storage disk for doctor library files (templates/recommendations).
    // Keep local as default; use DOCTOR_RESOURCES_DISK=gcs explicitly only when gcs adapter is installed.
    'doctor_resources_disk' => env('DOCTOR_RESOURCES_DISK', 'local'),

];
