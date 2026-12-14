<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPricePresenter;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;

final class SaveItemPriceUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $catalog,
        private readonly ItemPriceRepository $prices,
        private readonly CatalogPricePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        int $productId,
        bool $isAvailable,
        int $priceKopecks,
        ?string $sizeCode,
    ): array {
        $product = $this->catalog->findProductById($productId);
        if (! $product instanceof Product) {
            throw new \InvalidArgumentException('Товар каталога не найден.');
        }

        $normalized = $sizeCode !== null ? trim($sizeCode) : null;
        $normalized = $normalized !== '' ? $normalized : null;
        $sizeCodes = [];
        foreach ($product->sizeGrid() as $size) {
            if ($size->isActive()) {
                $sizeCodes[] = $size->code();
            }
        }

        if ($sizeCodes !== []) {
            if ($normalized === null || ! in_array($normalized, $sizeCodes, true)) {
                throw new \InvalidArgumentException('Нужен size_code из сетки товара.');
            }
        } elseif ($normalized !== null) {
            throw new \InvalidArgumentException('У товара нет сетки размеров — size_code запрещён.');
        }

        $saved = $this->prices->upsert(new ItemPrice(
            productId: $productId,
            isAvailable: $isAvailable,
            priceKopecks: $priceKopecks,
            id: null,
            sizeCode: $normalized,
        ));

        return $this->presenter->itemPrice($saved);
    }
}
