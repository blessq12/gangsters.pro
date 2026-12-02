<?php

namespace App\Infrastructure\Production\Listener;

use App\Application\Production\Kitchen\Command\OpenKitchenUseCase;
use App\Application\Production\Kitchen\DTO\OpenKitchenDto;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Flag ON → OpenKitchen (classify). Старый CreateKitchenTicket остаётся (параллельно).
 */
final class OpenKitchenOnOrderConfirmed
{
    public function __construct(
        private readonly KitchenToBeFlag $flag,
        private readonly OpenKitchenUseCase $open,
    ) {}

    public function handle(OrderConfirmed $event): void
    {
        if (! $this->flag->runsTobeFlow()) {
            return;
        }

        try {
            $this->open->execute(new OpenKitchenDto(
                orderId: $event->orderId,
                branchId: $event->branchId,
                drafts: null,
            ));
        } catch (\InvalidArgumentException) {
            // уже открыта / classify ошибка — не валим confirm заказа
        }
    }
}
