<?php

namespace App\Application\Production\Kitchen\Command;

use App\Application\Production\Kitchen\DTO\CancelKitchenDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Shared\Transaction\TransactionManager;

final class CancelKitchenUseCase
{
    public function __construct(
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly KitchenFloorOrchestrator $floor,
        private readonly OrderKitchenViewPresenter $presenter,
        private readonly DomainEventPublisher $events,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(CancelKitchenDto $dto): array
    {
        return $this->transaction->run(function () use ($dto): array {
            $view = $this->kitchens->findByOrderId($dto->orderId)
                ?? throw new \InvalidArgumentException('Кухня заказа не найдена.');

            $branchId = $view->branchId();
            $view->cancel();
            $this->kitchens->save($view);
            $this->events->publish($view);

            $this->floor->redispatchAllCook($branchId);
            $this->floor->refillCutter($branchId);

            $fresh = $this->kitchens->findByOrderId($dto->orderId)
                ?? throw new \LogicException('Кухня не найдена после save.');

            return $this->presenter->present($fresh);
        });
    }
}
