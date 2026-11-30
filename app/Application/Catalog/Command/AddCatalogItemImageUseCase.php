<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Support\CatalogImageWriteHelper;
use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use Illuminate\Http\UploadedFile;

final class AddCatalogItemImageUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly CatalogImageWriteHelper $images,
        private readonly CatalogImageStorage $imageStorage,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{id: int, url: string, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function execute(int $itemId, UploadedFile $file, ?float $focusX = null, ?float $focusY = null): array
    {
        $path = $this->images->storeUploaded($itemId, $file);

        try {
            [$fx, $fy] = $this->images->focusPair($focusX, $focusY);

            return $this->presenter->adminImage(
                $this->items->addItemImage($itemId, $path, $fx, $fy),
            );
        } catch (\Throwable $exception) {
            $this->imageStorage->delete($path);
            throw $exception;
        }
    }
}
