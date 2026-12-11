<?php

namespace App\Application\Order\Command;

use App\Application\Order\DTO\OwnerForceCloseOrdersDto;
use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Shared\Transaction\TransactionManager;

/**
 * Owner bulk cleanup: new|confirmed без kitchen ticket → delivered|cancelled.
 */
final class OwnerForceCloseOrdersUseCase
{
    public const MAX_BATCH = 50;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly KitchenTicketRepository $tickets,
        private readonly OrderNoteRepository $notes,
        private readonly AdminOrderPresenter $presenter,
        private readonly DomainEventPublisher $events,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array{
     *     closed: list<array<string, mixed>>,
     *     skipped: list<array{order_id: int, reason: string}>,
     *     closed_count: int,
     *     skipped_count: int
     * }
     */
    public function execute(OwnerForceCloseOrdersDto $dto): array
    {
        $outcome = trim($dto->outcome);
        if (
            $outcome !== OrderStatus::Delivered->value
            && $outcome !== OrderStatus::Cancelled->value
        ) {
            throw new \InvalidArgumentException(
                'outcome должен быть delivered или cancelled.',
            );
        }

        $reason = trim($dto->reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new \InvalidArgumentException(
                'Укажи причину force-close (1…1000 символов).',
            );
        }

        $ids = [];
        foreach ($dto->orderIds as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            throw new \InvalidArgumentException('Нужен хотя бы один order_id.');
        }
        if (count($ids) > self::MAX_BATCH) {
            throw new \InvalidArgumentException(
                'Не больше '.self::MAX_BATCH.' заказов за раз.',
            );
        }

        $closed = [];
        $skipped = [];

        foreach ($ids as $orderId) {
            $result = $this->transaction->run(
                function () use ($orderId, $outcome, $reason, $dto): array {
                    $order = $this->orders->findByIdForUpdate($orderId);
                    if (! $order instanceof Order) {
                        return ['skip' => 'Заказ не найден.'];
                    }

                    $status = $order->status();
                    if (
                        $status !== OrderStatus::New
                        && $status !== OrderStatus::Confirmed
                    ) {
                        return [
                            'skip' => sprintf(
                                'Статус «%s» вне allowlist (new|confirmed).',
                                $status->value,
                            ),
                        ];
                    }

                    if ($this->tickets->findByOrderId($orderId) !== null) {
                        return ['skip' => 'Есть kitchen ticket — force-close запрещён.'];
                    }

                    $noteBody = sprintf(
                        'Owner force-close → %s. Причина: %s',
                        $outcome,
                        $reason,
                    );
                    $this->notes->add($orderId, $noteBody, $dto->actorEmployeeId);

                    $order->ownerForceClose($outcome);
                    $this->orders->save($order);
                    $this->events->publish($order);

                    return [
                        'closed' => $this->presenter->present(
                            $this->orders->findById($orderId) ?? $order,
                        ),
                    ];
                },
            );

            if (isset($result['closed']) && is_array($result['closed'])) {
                $closed[] = $result['closed'];
            } else {
                $skipped[] = [
                    'order_id' => $orderId,
                    'reason' => (string) ($result['skip'] ?? 'Пропущен.'),
                ];
            }
        }

        return [
            'closed' => $closed,
            'skipped' => $skipped,
            'closed_count' => count($closed),
            'skipped_count' => count($skipped),
        ];
    }
}
