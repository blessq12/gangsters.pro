<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\SetPrice;

interface SetPriceRepository
{
    public function find(int $setId): ?SetPrice;

    /**
     * @param  list<int>  $setIds
     * @return array<int, SetPrice>
     */
    public function findBySetIds(array $setIds): array;

    /**
     * @return list<SetPrice>
     */
    public function listAll(): array;

    /**
     * @return list<SetPrice>
     */
    public function listAvailable(): array;

    public function save(SetPrice $price): void;

    public function delete(int $setId): void;
}
