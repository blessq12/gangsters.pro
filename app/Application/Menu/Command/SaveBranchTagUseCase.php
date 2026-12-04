<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\DTO\SaveBranchTagDto;
use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;

/**
 * Словарь тегов сети (Catalog). Назначение на entry — отдельно через BranchEntryTag.
 */
final class SaveBranchTagUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly TagRepository $tags,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(SaveBranchTagDto $dto): array
    {
        $this->branches->assertBranchExists($dto->branchId);

        $code = trim($dto->code);
        $label = trim($dto->label);
        if ($code === '') {
            throw new \InvalidArgumentException('Нужен код тега.');
        }
        if ($label === '') {
            throw new \InvalidArgumentException('Нужна подпись тега.');
        }

        if ($dto->id === null) {
            $existingCode = $this->tags->findByCode($code);
            if ($existingCode !== null) {
                throw new \InvalidArgumentException('Тег с таким code уже есть.');
            }
            $tag = Tag::create(
                code: $code,
                label: $label,
                color: $dto->color,
                isActive: $dto->isActive,
                sortOrder: $dto->sortOrder,
            );
            $this->tags->save($tag);
        } else {
            $existing = $this->tags->findById($dto->id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Тег не найден.');
            }
            $codeOwner = $this->tags->findByCode($code);
            if ($codeOwner !== null && $codeOwner->id() !== $existing->id()) {
                throw new \InvalidArgumentException('Тег с таким code уже есть.');
            }
            $tag = Tag::restore(
                id: $existing->id(),
                code: $code,
                label: $label,
                color: $dto->color,
                isActive: $dto->isActive,
                sortOrder: $dto->sortOrder,
            );
            $this->tags->save($tag);
        }

        return $this->presenter->tag($tag, $dto->branchId);
    }
}
