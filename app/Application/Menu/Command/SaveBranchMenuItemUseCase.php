<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\DTO\SaveBranchMenuItemDto;
use App\Application\Menu\Presenter\BranchMenuPresenter;
use App\Domain\Supporting\Menu\Entity\BranchMenuItem;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Port\MenuCatalogLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;

/**
 * Upsert позиции меню филиала: доступность и продажная цена (по size_code).
 */
final class SaveBranchMenuItemUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly MenuCatalogLookupPort $catalog,
        private readonly BranchMenuRepository $menu,
        private readonly BranchMenuPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(SaveBranchMenuItemDto $dto): array
    {
        $this->branches->assertBranchExists($dto->branchId);

        if (! $this->catalog->productExists($dto->catalogItemId)) {
            throw new \InvalidArgumentException('Товар каталога не найден.');
        }

        $sizeCode = $dto->sizeCode !== null ? trim($dto->sizeCode) : null;
        $sizeCode = $sizeCode !== '' ? $sizeCode : null;
        $sizeCodes = $this->catalog->activeSizeCodes($dto->catalogItemId);

        if ($sizeCodes !== []) {
            if ($sizeCode === null || ! in_array($sizeCode, $sizeCodes, true)) {
                throw new \InvalidArgumentException('Нужен size_code из сетки товара.');
            }
        } elseif ($sizeCode !== null) {
            throw new \InvalidArgumentException('У товара нет сетки размеров — size_code запрещён.');
        }

        $saved = $this->menu->upsert(new BranchMenuItem(
            branchId: $dto->branchId,
            catalogItemId: $dto->catalogItemId,
            isAvailable: $dto->isAvailable,
            priceKopecks: $dto->priceKopecks,
            id: null,
            sizeCode: $sizeCode,
        ));

        return $this->presenter->item($saved);
    }
}
