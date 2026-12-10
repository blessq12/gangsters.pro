<?php

namespace App\Console\Commands;

use App\Application\Order\Command\ReleaseToKitchenUseCase;
use App\Application\Order\DTO\ReleaseToKitchenDto;
use App\Domain\Core\Order\Repository\OrderRepository;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class ReleaseDuePreordersCommand extends Command
{
    protected $signature = 'orders:release-due-preorders';

    protected $description = 'Автовыпуск подтверждённых предзаказов на кухню по окну SLA';

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ReleaseToKitchenUseCase $releaseToKitchen,
        private readonly ?DateTimeImmutable $clock = null,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $now = $this->clock ?? new DateTimeImmutable('now');
        $due = $this->orders->listConfirmedPreordersDueForRelease($now);

        foreach ($due as $order) {
            if (! $order->hasId()) {
                continue;
            }

            try {
                $this->releaseToKitchen->execute(new ReleaseToKitchenDto(
                    orderId: $order->id(),
                    actorEmployeeId: null,
                ));
            } catch (\Throwable $e) {
                Log::error('orders:release-due-preorders failed', [
                    'order_id' => $order->id(),
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }

        return self::SUCCESS;
    }
}
