<?php

namespace App\Application\Client\Command;

use App\Application\Client\DTO\ToggleFavoriteDto;
use App\Application\Client\Presenter\ClientPresenter;
use App\Domain\Supporting\Client\Repository\ClientRepository;

final class ToggleClientFavoriteUseCase
{
    public function __construct(
        private readonly ClientRepository $clients,
        private readonly ClientPresenter $presenter,
    ) {}

    /**
     * @return array{product_id: int, name: ?string, price_kopecks: ?int, added: bool, favorites: list<array{product_id: int}>}
     */
    public function execute(int $clientId, ToggleFavoriteDto $dto): array
    {
        $client = $this->clients->findById($clientId);
        if ($client === null) {
            throw new \InvalidArgumentException('Клиент не найден.');
        }

        $wasFavorite = in_array($dto->productId, $client->favoriteProductIds(), true);
        $client->toggleFavoriteProductId($dto->productId);
        $this->clients->save($client);

        $added = ! $wasFavorite;
        $presented = $this->presenter->present($client);

        return [
            'product_id' => $dto->productId,
            'name' => $dto->name,
            'price_kopecks' => $dto->priceKopecks,
            'added' => $added,
            'favorites' => $presented['favorites'],
        ];
    }
}
