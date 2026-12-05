<?php

namespace App\Providers;

use App\Filesystem\LaravelGcsAdapter;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;
use League\Flysystem\GoogleCloudStorage\PortableVisibilityHandler;
use League\Flysystem\GoogleCloudStorage\UniformBucketLevelAccessVisibility;
use League\Flysystem\Visibility;
use Throwable;

class GoogleCloudStorageServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Storage::extend('gcs', function ($app, array $config) {
            $projectId = $config['project_id'] ?? null;
            $bucketName = $config['bucket'] ?? null;

            if (! $projectId) {
                throw new InvalidArgumentException('Missing filesystems.disks.gcs.project_id (GOOGLE_CLOUD_PROJECT_ID).');
            }

            if (! $bucketName) {
                throw new InvalidArgumentException('Missing filesystems.disks.gcs.bucket (GOOGLE_CLOUD_STORAGE_BUCKET).');
            }

            $clientConfig = [
                'projectId' => $projectId,
            ];

            // Optional: Use a service account key file. If omitted, the Google SDK will
            // fall back to Application Default Credentials (ADC), which is ideal on GCE.
            $keyFilePath = $config['key_file_path'] ?? null;
            if (is_string($keyFilePath) && $keyFilePath !== '') {
                $clientConfig['keyFilePath'] = str_starts_with($keyFilePath, '/')
                    ? $keyFilePath
                    : base_path($keyFilePath);
            }

            $storageClient = new StorageClient($clientConfig);
            $bucket = $storageClient->bucket($bucketName);

            $prefix = (string) ($config['path_prefix'] ?? '');

            // Uniform bucket-level access (UBLA) disables object ACLs. The adapter must not
            // attempt to set predefinedAcl or mutate ACLs when UBLA is enabled.
            $ublaConfig = $config['uniform_bucket_level_access'] ?? null;
            $ublaEnabled = null;
            if (is_string($ublaConfig) && $ublaConfig !== '') {
                $ublaEnabled = filter_var($ublaConfig, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
            } elseif (is_bool($ublaConfig)) {
                $ublaEnabled = $ublaConfig;
            }

            if ($ublaEnabled === null) {
                try {
                    $info = $bucket->info();
                    $ublaEnabled = (bool) ($info['iamConfiguration']['uniformBucketLevelAccess']['enabled'] ?? false);
                } catch (Throwable $ignored) {
                    $ublaEnabled = false;
                }
            }

            $visibility = (string) ($config['visibility'] ?? Visibility::PRIVATE);
            if (! in_array($visibility, [Visibility::PUBLIC, Visibility::PRIVATE], true)) {
                $visibility = Visibility::PRIVATE;
            }

            $visibilityHandler = $ublaEnabled
                ? new UniformBucketLevelAccessVisibility
                : new PortableVisibilityHandler;

            $gcsAdapter = new GoogleCloudStorageAdapter(
                bucket: $bucket,
                prefix: $prefix,
                visibilityHandler: $visibilityHandler,
                defaultVisibility: $visibility,
            );

            // Wrap with a Laravel bridge so `url()` and `temporaryUrl()` work.
            $adapter = new LaravelGcsAdapter($gcsAdapter);
            $filesystem = new Filesystem($adapter);

            return new FilesystemAdapter($filesystem, $adapter, $config);
        });
    }
}
