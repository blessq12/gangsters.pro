<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\FilterTagPresenter;
use App\Domain\Supporting\Catalog\Repository\FilterTagRepository;

final class ListFilterTagsUseCase
{
    public function __construct(
        private readonly FilterTagRepository $tags,
        private readonly FilterTagPresenter $presenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function execute(): array
    {
        $items = [];
        foreach ($this->tags->listAll() as $tag) {
            $items[] = $this->presenter->tag($tag);
        }

        return ['items' => $items];
    }
}
