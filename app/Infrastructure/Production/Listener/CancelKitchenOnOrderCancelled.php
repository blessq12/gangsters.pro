<?php

namespace App\Infrastructure\Production\Listener;

use App\Application\Production\Kitchen\Command\CancelKitchenUseCase;
use App\Application\Production\Kitchen\DTO\CancelKitchenDto;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Flag ON → CancelKitchen. Старый CancelKitchenTicket остаётся (параллельно).
 */
final class CancelKitchenOnOrderCancelled
{
    public function __construct(
        private readonly KitchenToBeFlag $flag,
        private readonly CancelKitchenUseCase $cancel,
    ) {}

    public function handle(OrderCancelled $event): void
    {
        if (! $this->flag->runsTobeFlow()) {
            return;
        }

        try {
            $this->cancel->execute(new CancelKitchenDto(orderId: $event->orderId));
        } catch (\InvalidArgumentException) {
            // кухни to-be нет — ок
        }
    }
}
