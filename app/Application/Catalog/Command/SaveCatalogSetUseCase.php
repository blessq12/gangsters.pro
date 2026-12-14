<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use Illuminate\Support\Str;

/**
 * Справочный набор: имя + состав. Цена — через CAT_set_prices отдельно.
 */
final class SaveCatalogSetUseCase
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly CatalogItemRepository $catalog,
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    /**
     * @param  list<array{catalog_item_id: int, quantity: int, size_code?: string|null}>  $lines
     * @return array<string, mixed>
     */
    public function execute(
        ?int $id,
        string $name,
        ?string $slug,
        ?string $description,
        string $status,
        array $lines,
        bool $isOnVitrine = false,
    ): array {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Нужно название набора.');
        }
        $resolvedStatus = SetStatus::tryFrom($status);
        if ($resolvedStatus === null) {
            throw new \InvalidArgumentException('Некорректный статус набора.');
        }
        if ($lines === []) {
            throw new \InvalidArgumentException('В наборе должна быть хотя бы одна позиция.');
        }

        $setLines = [];
        foreach ($lines as $line) {
            $productId = (int) $line['catalog_item_id'];
            $product = $this->catalog->findProductById($productId);
            if (! $product instanceof Product) {
                throw new \InvalidArgumentException('Товар каталога не найден: '.$productId.'.');
            }
            $sizeCode = isset($line['size_code']) ? trim((string) $line['size_code']) : '';
            $sizeCode = $sizeCode !== '' ? $sizeCode : null;
            $sizeCodes = [];
            foreach ($product->sizeGrid() as $size) {
                if ($size->isActive()) {
                    $sizeCodes[] = $size->code();
                }
            }
            if ($sizeCodes !== []) {
                if ($sizeCode === null || ! in_array($sizeCode, $sizeCodes, true)) {
                    throw new \InvalidArgumentException(
                        'Для товара #'.$productId.' в наборе нужен size_code из сетки.',
                    );
                }
            } elseif ($sizeCode !== null) {
                throw new \InvalidArgumentException(
                    'Товар #'.$productId.' без сетки размеров — size_code запрещён.',
                );
            }
            $setLines[] = new SetLine($productId, (int) $line['quantity'], $sizeCode);
        }

        $slugValue = trim((string) $slug);
        if ($slugValue === '') {
            $slugValue = Str::slug($name);
            if ($slugValue === '') {
                $slugValue = 'set';
            }
        }
        $slugValue = $this->uniqueSlug($slugValue, $id);
        $desc = $description !== null ? trim($description) : '';

        if ($id === null) {
            $set = Set::create(
                $name,
                $slugValue,
                $desc !== '' ? $desc : null,
                $resolvedStatus,
                $setLines,
                $isOnVitrine,
            );
        } else {
            if ($this->sets->findById($id) === null) {
                throw new \InvalidArgumentException('Набор не найден.');
            }
            $set = Set::restore(
                $id,
                $name,
                $slugValue,
                $desc !== '' ? $desc : null,
                $resolvedStatus,
                $setLines,
                $isOnVitrine,
            );
        }
        $this->sets->save($set);

        return $this->presenter->set($set);
    }

    private function uniqueSlug(string $slug, ?int $exceptId): string
    {
        $base = $slug;
        $candidate = $base;
        $suffix = 2;
        while (true) {
            $found = $this->sets->findBySlug($candidate);
            if ($found === null || ($exceptId !== null && $found->id() === $exceptId)) {
                return $candidate;
            }
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }
    }
}
