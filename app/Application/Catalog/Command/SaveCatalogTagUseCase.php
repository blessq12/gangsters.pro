<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Catalog\SystemTagCodes;

final class SaveCatalogTagUseCase
{
    public function __construct(
        private readonly TagRepository $tags,
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        ?int $id,
        string $code,
        string $label,
        string $color,
        bool $isActive,
        int $sortOrder,
    ): array {
        $code = trim($code);
        $label = trim($label);
        $color = trim($color);
        if ($code === '') {
            throw new \InvalidArgumentException('Нужен код тега.');
        }
        if ($label === '') {
            throw new \InvalidArgumentException('Нужна подпись тега.');
        }
        if ($color === '') {
            throw new \InvalidArgumentException('Нужен цвет тега.');
        }

        if ($id === null) {
            if ($this->tags->findByCode($code) !== null) {
                throw new \InvalidArgumentException('Тег с таким code уже есть.');
            }
            $tag = Tag::create($code, $label, $color, $isActive, $sortOrder);
        } else {
            $existing = $this->tags->findById($id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Тег не найден.');
            }
            if (SystemTagCodes::isSystem($existing->code()) && $existing->code() !== $code) {
                throw new \InvalidArgumentException('Код системного тега менять нельзя.');
            }
            $owner = $this->tags->findByCode($code);
            if ($owner !== null && $owner->id() !== $id) {
                throw new \InvalidArgumentException('Тег с таким code уже есть.');
            }
            $tag = Tag::restore($id, $code, $label, $color, $isActive, $sortOrder);
        }
        $this->tags->save($tag);

        return $this->presenter->tag($tag);
    }
}
