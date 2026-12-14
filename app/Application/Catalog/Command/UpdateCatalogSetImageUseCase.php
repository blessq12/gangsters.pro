<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;

final class UpdateCatalogSetImageUseCase
{
    public function __construct(
        private readonly SetImageRepository $images,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{id: int, url: string, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function execute(
        int $setId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array {
        return $this->presenter->adminImage(
            $this->images->update($setId, $imageId, $focusX, $focusY, $sortOrder),
        );
    }
}
