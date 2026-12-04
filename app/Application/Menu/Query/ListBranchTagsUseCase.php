<?php

namespace App\Application\Menu\Query;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;

/**
 * Словарь тегов сети (глобальный); branch_id — контекст экрана филиала.
 */
final class ListBranchTagsUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly TagRepository $tags,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array{branch_id: int, items: list<array<string, mixed>>}
     */
    public function execute(int $branchId): array
    {
        $this->branches->assertBranchExists($branchId);

        return [
            'branch_id' => $branchId,
            'items' => array_map(
                fn (Tag $tag): array => $this->presenter->tag($tag, $branchId),
                $this->tags->listAll(),
            ),
        ];
    }
}
