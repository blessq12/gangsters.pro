<?php

namespace App\Infrastructure\Catalog\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManagerStatic as Image;
use InvalidArgumentException;
use Throwable;

/**
 * Sync-генерация thumb/medium рядом с оригиналом (path не меняется).
 */
final class ProductImageVariantGenerator
{
    /**
     * @return array{thumb: ?string, medium: ?string}
     */
    public function generate(string $disk, string $originalPath, bool $force = false): array
    {
        $originalPath = CatalogStoredImagePath::normalize($originalPath) ?? '';
        if ($originalPath === '') {
            return ['thumb' => null, 'medium' => null];
        }

        $filesystem = Storage::disk($disk);
        if (! $filesystem->exists($originalPath)) {
            Log::warning('ProductImageVariantGenerator: оригинал не найден', [
                'disk' => $disk,
                'path' => $originalPath,
            ]);

            return ['thumb' => null, 'medium' => null];
        }

        $absolute = $filesystem->path($originalPath);

        try {
            return [
                'thumb' => $this->writeVariantFromFile(
                    $filesystem,
                    $absolute,
                    $this->variantPath($originalPath, 'thumb'),
                    (int) config('catalog.image_variants.thumb.width', 240),
                    $force,
                ),
                'medium' => $this->writeVariantFromFile(
                    $filesystem,
                    $absolute,
                    $this->variantPath($originalPath, 'medium'),
                    (int) config('catalog.image_variants.medium.width', 640),
                    $force,
                ),
            ];
        } catch (Throwable $e) {
            Log::error('ProductImageVariantGenerator: сбой генерации', [
                'disk' => $disk,
                'path' => $originalPath,
                'error' => $e->getMessage(),
            ]);

            return ['thumb' => null, 'medium' => null];
        }
    }

    /**
     * @param  list<string|null>  $paths
     */
    public function deletePaths(string $disk, array $paths): void
    {
        $filesystem = Storage::disk($disk);
        $unique = [];

        foreach ($paths as $path) {
            $normalized = CatalogStoredImagePath::normalize($path);
            if ($normalized === null || $normalized === '') {
                continue;
            }
            $unique[$normalized] = true;
        }

        foreach (array_keys($unique) as $path) {
            if ($filesystem->exists($path)) {
                $filesystem->delete($path);
            }
        }
    }

    public function variantPath(string $originalPath, string $size): string
    {
        $suffix = match ($size) {
            'thumb' => (string) config('catalog.image_variants.thumb.suffix', '_w240'),
            'medium' => (string) config('catalog.image_variants.medium.suffix', '_w640'),
            default => throw new InvalidArgumentException("Неизвестный size варианта: {$size}"),
        };

        $dirname = trim(str_replace('\\', '/', dirname($originalPath)), '.');
        $basename = pathinfo($originalPath, PATHINFO_FILENAME);
        $format = (string) config('catalog.image_variants.format', 'webp');
        $filename = $basename.$suffix.'.'.$format;

        if ($dirname === '' || $dirname === '/') {
            return $filename;
        }

        return $dirname.'/'.$filename;
    }

    private function writeVariantFromFile(
        Filesystem $filesystem,
        string $absoluteOriginal,
        string $targetPath,
        int $width,
        bool $force,
    ): ?string {
        if ($width <= 0) {
            return null;
        }

        if (! $force && $filesystem->exists($targetPath)) {
            return $targetPath;
        }

        $variant = Image::make($absoluteOriginal);
        $variant->resize($width, null, function ($constraint): void {
            $constraint->aspectRatio();
            $constraint->upsize();
        });

        $format = (string) config('catalog.image_variants.format', 'webp');
        $quality = (int) config('catalog.image_variants.quality', 65);
        $encoded = (string) $variant->encode($format, $quality);

        $filesystem->put($targetPath, $encoded);

        return $targetPath;
    }
}
