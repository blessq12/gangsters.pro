<?php

namespace App\Application\Menu\Command;

use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;

/**
 * Удаление тега из словаря Catalog (+ все branch assigns).
 */
final class DeleteBranchTagUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly TagRepository $tags,
        private readonly BranchEntryTagRepository $entryTags,
    ) {}

    /**
     * @return array{ok: true}
     */
    public function execute(int $branchId, int $id): array
    {
        $this->branches->assertBranchExists($branchId);

        $this->entryTags->deleteByTagId($id);
        $this->tags->delete($id);

        return ['ok' => true];
    }
}
