<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\FilterTagPresenter;
use App\Domain\Supporting\Catalog\Entity\FilterTag;
use App\Domain\Supporting\Catalog\Repository\FilterTagRepository;

final class SaveFilterTagUseCase
{
    public function __construct(
        private readonly FilterTagRepository $tags,
        private readonly FilterTagPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        ?int $id,
        string $name,
        int $sortOrder,
        bool $isActive,
    ): array {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Нужно название тега.');
        }

        $duplicate = $this->tags->findByNameIgnoreCase($name, $id);
        if ($duplicate !== null) {
            throw new \InvalidArgumentException('Тег с таким названием уже есть.');
        }

        if ($id === null) {
            $tag = FilterTag::create($name, $isActive, $sortOrder);
        } else {
            if ($this->tags->findById($id) === null) {
                throw new \InvalidArgumentException('Тег не найден.');
            }
            $tag = FilterTag::restore($id, $name, $isActive, $sortOrder);
        }
        $this->tags->save($tag);

        return $this->presenter->tag($tag);
    }
}
