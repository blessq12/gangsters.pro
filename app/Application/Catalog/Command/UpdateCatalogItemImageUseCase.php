<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Support\CatalogImageWriteHelper;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;

final class UpdateCatalogItemImageUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly CatalogImageWriteHelper $images,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{id: int, url: string, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function execute(
        int $itemId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array {
        [$fx, $fy] = $this->images->focusPair($focusX, $focusY);

        return $this->presenter->adminImage(
            $this->items->updateItemImage($itemId, $imageId, $fx, $fy, $sortOrder),
        );
    }
}
