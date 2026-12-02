<?php

namespace App\Application\Production\Kitchen\Command;

use App\Application\Production\Kitchen\DTO\OpenKitchenDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Shared\Transaction\TransactionManager;

/** Открыть кухню заказа из drafts или через KitchenClassifyPort. */
final class OpenKitchenUseCase
{
    public function __construct(
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly ?KitchenClassifyPort $classify,
        private readonly KitchenFloorOrchestrator $floor,
        private readonly OrderKitchenViewPresenter $presenter,
        private readonly DomainEventPublisher $events,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(OpenKitchenDto $dto): array
    {
        return $this->transaction->run(function () use ($dto): array {
            if ($this->kitchens->findByOrderId($dto->orderId) !== null) {
                throw new \InvalidArgumentException('Кухня заказа уже открыта.');
            }

            $drafts = $dto->drafts;
            if ($drafts === null) {
                if ($this->classify === null) {
                    throw new \InvalidArgumentException('Нужны drafts или KitchenClassifyPort.');
                }
                $drafts = $this->classify->expandAndClassify($dto->orderId, $dto->branchId);
            }

            foreach ($drafts as $draft) {
                if (! $draft instanceof WorkUnitDraft) {
                    throw new \InvalidArgumentException('Ожидался WorkUnitDraft.');
                }
            }

            try {
                $view = OrderKitchenView::open($dto->orderId, $dto->branchId, $drafts);
            } catch (\LogicException|\InvalidArgumentException $e) {
                throw new \InvalidArgumentException($e->getMessage(), 0, $e);
            }

            $this->kitchens->save($view);
            $this->events->publish($view);

            $this->floor->redispatchAllCook($dto->branchId);
            $this->floor->refillCutter($dto->branchId);

            $fresh = $this->kitchens->findByOrderId($dto->orderId)
                ?? throw new \LogicException('Кухня не сохранилась.');

            return $this->presenter->present($fresh);
        });
    }
}
