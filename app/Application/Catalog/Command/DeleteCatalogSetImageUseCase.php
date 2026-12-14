<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;

final class DeleteCatalogSetImageUseCase
{
    public function __construct(
        private readonly SetImageRepository $images,
        private readonly CatalogImageStorage $storage,
    ) {}

    public function execute(int $setId, int $imageId): array
    {
        $list = $this->images->listBySetId($setId);
        $path = null;
        foreach ($list as $row) {
            if ((int) $row['id'] === $imageId) {
                $path = (string) $row['path'];
                break;
            }
        }
        $this->images->delete($setId, $imageId);
        if ($path !== null) {
            $this->storage->delete($path);
        }

        return ['ok' => true];
    }
}
