<?php

namespace App\Infrastructure\Production\Listener;

use App\Application\Production\Kitchen\Command\ResyncKitchenUseCase;
use App\Application\Production\Kitchen\DTO\ResyncKitchenDto;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Flag ON → classify + ResyncKitchen. Старый ResyncKitchenTicket остаётся (параллельно).
 */
final class ResyncKitchenOnOrderLinesChanged
{
    public function __construct(
        private readonly KitchenToBeFlag $flag,
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly KitchenClassifyPort $classify,
        private readonly ResyncKitchenUseCase $resync,
    ) {}

    public function handle(OrderLinesChanged $event): void
    {
        if (! $this->flag->runsTobeFlow()) {
            return;
        }

        $view = $this->kitchens->findByOrderId($event->orderId);
        if ($view === null || $view->isCancelled()) {
            return;
        }

        try {
            $drafts = $this->classify->expandAndClassify($event->orderId, $view->branchId());
            $this->resync->execute(new ResyncKitchenDto(
                orderId: $event->orderId,
                drafts: $drafts,
            ));
        } catch (\InvalidArgumentException) {
            // classify/resync ошибка — не валим изменение линий заказа
        }
    }
}
