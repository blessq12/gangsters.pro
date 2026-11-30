<?php

namespace App\Domain\Supporting\Catalog\Port;

/**
 * Порт хранения файлов изображений Catalog (Adapter: public disk).
 */
interface CatalogImageStorage
{
    public function put(string $path, string $contents): void;

    public function delete(string $path): void;

    public function exists(string $path): bool;

    public function publicUrl(string $path): string;
}
