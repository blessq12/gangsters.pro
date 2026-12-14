<?php

namespace App\Application\Catalog\Support;

use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Общая нормализация path/focus и запись файла для SaveProduct и image UC.
 */
final class CatalogImageWriteHelper
{
    public function __construct(
        private readonly CatalogImageStorage $storage,
    ) {}

    public function storeUploaded(int $productId, UploadedFile $file): string
    {
        return $this->storeUnderPrefix('catalog/items/'.$productId, $file);
    }

    public function storeSetUploaded(int $setId, UploadedFile $file): string
    {
        return $this->storeUnderPrefix('catalog/sets/'.$setId, $file);
    }

    private function storeUnderPrefix(string $prefix, UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $basename = Str::uuid()->toString().'.'.$extension;
        $path = $prefix.'/'.$basename;
        $this->storage->put($path, $file->getContent());

        return $path;
    }

    /**
     * @return array{0: float|null, 1: float|null}
     */
    public function focusPair(?float $focusX, ?float $focusY): array
    {
        if ($focusX === null && $focusY === null) {
            return [null, null];
        }

        // ProductImage валидирует пару и диапазон 0..100.
        $image = new ProductImage(path: 'tmp', sortOrder: 0, focusX: $focusX, focusY: $focusY);

        return $image->rawFocusPair();
    }
}
