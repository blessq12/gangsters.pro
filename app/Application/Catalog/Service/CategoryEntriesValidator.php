<?php

namespace App\Application\Catalog\Service;

use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;

final class CategoryEntriesValidator
{
    public function __construct(
        private readonly CatalogItemRepository $catalog,
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $setPrices,
    ) {}

    /**
     * @param  list<array{entry_kind: string, entry_id: int, sort_order: int}>  $items
     */
    public function assertValid(array $items): void
    {
        foreach ($items as $item) {
            $kind = CatalogEntryKind::tryFrom($item['entry_kind']);
            $entryId = $item['entry_id'];

            switch ($kind) {
                case CatalogEntryKind::Product:
                    if ($this->catalog->findProductById($entryId) === null) {
                        throw new \InvalidArgumentException('Товар каталога не найден: '.$entryId.'.');
                    }
                    break;
                case CatalogEntryKind::Set:
                    if ($this->sets->findById($entryId) === null) {
                        throw new \InvalidArgumentException('Набор каталога не найден: '.$entryId.'.');
                    }
                    if ($this->setPrices->find($entryId) === null) {
                        throw new \InvalidArgumentException('Цена набора не найдена: '.$entryId.'.');
                    }
                    break;
                case null:
                    throw new \InvalidArgumentException('Некорректный entry_kind позиции категории.');
                default:
                    /** @var never $kind */
                    throw new \LogicException('Неизвестный вид позиции категории.');
            }
        }
    }
}
