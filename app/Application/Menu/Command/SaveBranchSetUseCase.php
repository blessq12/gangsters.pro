<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\DTO\SaveBranchSetDto;
use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Port\MenuCatalogLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;
use Illuminate\Support\Str;

/**
 * Catalog Set (состав) + BranchSetOffer (price/availability) + tag assigns.
 */
final class SaveBranchSetUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly MenuCatalogLookupPort $catalog,
        private readonly SetRepository $sets,
        private readonly BranchSetOfferRepository $offers,
        private readonly BranchEntryTagRepository $entryTags,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(SaveBranchSetDto $dto): array
    {
        $this->branches->assertBranchExists($dto->branchId);

        $name = trim($dto->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Нужно название набора.');
        }

        $status = SetStatus::tryFrom($dto->status);
        if ($status === null) {
            throw new \InvalidArgumentException('Некорректный статус набора.');
        }

        if ($dto->lines === []) {
            throw new \InvalidArgumentException('В наборе должна быть хотя бы одна позиция.');
        }

        $lines = [];
        foreach ($dto->lines as $line) {
            $productId = (int) $line['catalog_item_id'];
            if (! $this->catalog->productExists($productId)) {
                throw new \InvalidArgumentException('Товар каталога не найден: '.$productId.'.');
            }
            $sizeCode = isset($line['size_code']) ? trim((string) $line['size_code']) : '';
            $sizeCode = $sizeCode !== '' ? $sizeCode : null;
            $sizeCodes = $this->catalog->activeSizeCodes($productId);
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
            $lines[] = new SetLine($productId, (int) $line['quantity'], $sizeCode);
        }

        $description = $dto->description !== null ? trim($dto->description) : '';
        $slug = trim((string) $dto->slug);
        if ($slug === '') {
            $slug = Str::slug($name);
            if ($slug === '') {
                $slug = 'set';
            }
        }

        if ($dto->id === null) {
            $set = Set::create(
                name: $name,
                slug: $this->uniqueSlug($slug),
                description: $description !== '' ? $description : null,
                status: $status,
                lines: $lines,
            );
            $this->sets->save($set);
        } else {
            $existing = $this->sets->findById($dto->id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Набор не найден.');
            }
            $set = Set::restore(
                id: $existing->id(),
                name: $name,
                slug: $this->uniqueSlug($slug, $existing->id()),
                description: $description !== '' ? $description : null,
                status: $status,
                lines: $lines,
            );
            $this->sets->save($set);
        }

        $offer = new BranchSetOffer(
            branchId: $dto->branchId,
            setId: $set->id(),
            isAvailable: $dto->isAvailable,
            priceKopecks: $dto->priceKopecks,
        );
        $this->offers->save($offer);

        $this->entryTags->syncEntryTags(
            $dto->branchId,
            BranchMenuEntryKind::Set,
            $set->id(),
            $dto->tagIds,
        );

        $savedOffer = $this->offers->find($dto->branchId, $set->id());
        if ($savedOffer === null) {
            throw new \RuntimeException('Не удалось прочитать оффер набора.');
        }

        return $this->presenter->set(
            $set,
            $savedOffer,
            $this->entryTags->findTagIdsForEntry($dto->branchId, BranchMenuEntryKind::Set, $set->id()),
        );
    }

    private function uniqueSlug(string $slug, ?int $exceptId = null): string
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
