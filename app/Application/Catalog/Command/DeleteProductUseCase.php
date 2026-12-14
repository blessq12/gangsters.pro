<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductRelationRepository;

final class DeleteProductUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly ProductRelationRepository $relations,
    ) {}

    /**
     * @return array{ok: true}
     */
    public function execute(int $id): array
    {
        $this->relations->deleteByProduct($id);
        $this->items->deleteProduct($id);

        return ['ok' => true];
    }
}
