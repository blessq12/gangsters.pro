<?php

namespace App\Application\Production\Kitchen\Command;

use App\Application\Production\Kitchen\DTO\ResyncKitchenDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Shared\Transaction\TransactionManager;

final class ResyncKitchenUseCase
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
    public function execute(ResyncKitchenDto $dto): array
    {
        return $this->transaction->run(function () use ($dto): array {
            $view = $this->kitchens->findByOrderId($dto->orderId)
                ?? throw new \InvalidArgumentException('Кухня заказа не найдена.');

            foreach ($dto->drafts as $draft) {
                if (! $draft instanceof WorkUnitDraft) {
                    throw new \InvalidArgumentException('Ожидался WorkUnitDraft.');
                }
            }

            try {
                $view->resyncFromDrafts($dto->drafts);
            } catch (\LogicException|\InvalidArgumentException $e) {
                throw new \InvalidArgumentException($e->getMessage(), 0, $e);
            }

            $this->kitchens->save($view);
            $this->events->publish($view);

            $this->floor->redispatchAllCook($view->branchId());
            $this->floor->refillCutter($view->branchId());

            $fresh = $this->kitchens->findByOrderId($dto->orderId)
                ?? throw new \LogicException('Кухня не найдена после save.');

            return $this->presenter->present($fresh);
        });
    }
}
