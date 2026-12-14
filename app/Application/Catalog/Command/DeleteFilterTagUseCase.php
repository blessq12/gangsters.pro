<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Repository\FilterTagRepository;

final class DeleteFilterTagUseCase
{
    public function __construct(
        private readonly FilterTagRepository $tags,
    ) {}

    public function execute(int $id): void
    {
        if ($this->tags->findById($id) === null) {
            throw new \InvalidArgumentException('Тег не найден.');
        }
        $this->tags->delete($id);
    }
}
