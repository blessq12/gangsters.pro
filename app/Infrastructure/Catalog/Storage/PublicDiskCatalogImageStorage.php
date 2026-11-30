<?php

namespace App\Infrastructure\Catalog\Storage;

use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use Illuminate\Support\Facades\Storage;

final class PublicDiskCatalogImageStorage implements CatalogImageStorage
{
    private const DISK = 'public';

    public function put(string $path, string $contents): void
    {
        Storage::disk(self::DISK)->put($path, $contents);
    }

    public function delete(string $path): void
    {
        if ($path === '') {
            return;
        }

        if (Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function exists(string $path): bool
    {
        if ($path === '') {
            return false;
        }

        return Storage::disk(self::DISK)->exists($path);
    }

    public function publicUrl(string $path): string
    {
        if ($path === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        return Storage::disk(self::DISK)->url(ltrim($path, '/'));
    }
}
