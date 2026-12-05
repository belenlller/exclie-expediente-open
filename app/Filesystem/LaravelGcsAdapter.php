<?php

namespace App\Filesystem;

use DateTimeInterface;
use League\Flysystem\Config;
use League\Flysystem\DecoratedAdapter;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\UrlGeneration\TemporaryUrlGenerator;
use RuntimeException;

/**
 * Bridge Flysystem v3 URL generation to Laravel's FilesystemAdapter expectations.
 *
 * Laravel calls `getUrl()` / `getTemporaryUrl()` on the underlying adapter, while the
 * GCS Flysystem adapter implements Flysystem's PublicUrlGenerator/TemporaryUrlGenerator.
 */
final class LaravelGcsAdapter extends DecoratedAdapter
{
    public function getUrl(string $path): string
    {
        if ($this->adapter instanceof PublicUrlGenerator) {
            return $this->adapter->publicUrl($path, new Config);
        }

        throw new RuntimeException('GCS adapter does not support public URL generation.');
    }

    public function getTemporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        if ($this->adapter instanceof TemporaryUrlGenerator) {
            return $this->adapter->temporaryUrl($path, $expiration, new Config($options));
        }

        throw new RuntimeException('GCS adapter does not support temporary URL generation.');
    }
}
