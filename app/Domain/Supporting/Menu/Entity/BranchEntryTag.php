<?php

namespace App\Domain\Supporting\Menu\Entity;

use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;

/**
 * Назначение глобального тега (Catalog\Tag) на entry на филиале.
 */
final class BranchEntryTag
{
    public function __construct(
        private readonly int $branchId,
        private readonly int $tagId,
        private readonly BranchMenuEntryKind $entryKind,
        private readonly int $entryId,
        private readonly ?int $id = null,
    ) {
        if ($this->branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }
        if ($this->tagId < 1) {
            throw new \InvalidArgumentException('tag_id должен быть положительным.');
        }
        if ($this->entryId < 1) {
            throw new \InvalidArgumentException('entry_id должен быть положительным.');
        }
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function branchId(): int
    {
        return $this->branchId;
    }

    public function tagId(): int
    {
        return $this->tagId;
    }

    public function entryKind(): BranchMenuEntryKind
    {
        return $this->entryKind;
    }

    public function entryId(): int
    {
        return $this->entryId;
    }
}
