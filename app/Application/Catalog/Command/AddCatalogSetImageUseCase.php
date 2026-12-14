<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Support\CatalogImageWriteHelper;
use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;
use Illuminate\Http\UploadedFile;

final class AddCatalogSetImageUseCase
{
    public function __construct(
        private readonly SetImageRepository $images,
        private readonly CatalogImageWriteHelper $helper,
        private readonly CatalogImageStorage $imageStorage,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{id: int, url: string, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function execute(int $setId, UploadedFile $file, ?float $focusX = null, ?float $focusY = null): array
    {
        $path = $this->helper->storeSetUploaded($setId, $file);

        try {
            [$fx, $fy] = $this->helper->focusPair($focusX, $focusY);

            return $this->presenter->adminImage(
                $this->images->add($setId, $path, $fx, $fy),
            );
        } catch (\Throwable $exception) {
            $this->imageStorage->delete($path);
            throw $exception;
        }
    }
}
