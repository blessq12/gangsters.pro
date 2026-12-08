<?php

namespace App\Application\Order\Command;

use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Domain\Core\Order\Repository\OrderRepository;
use DateTimeImmutable;

final class AddOrderNoteUseCase
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderNoteRepository $notes,
    ) {}

    /**
     * @return array{
     *     id: int,
     *     body: string,
     *     author_employee_id: int|null,
     *     author_name: string|null,
     *     author_role: string|null,
     *     source: string,
     *     created_at: string
     * }
     */
    public function execute(int $orderId, string $body, ?int $authorEmployeeId): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null) {
            throw new \InvalidArgumentException('Заказ не найден.');
        }

        $order->assertCanAddNotes();

        $note = $this->notes->add($orderId, $body, $authorEmployeeId);

        $branchId = $order->branchId();
        if ($branchId !== null && $branchId > 0) {
            event(new OrderNoteAdded(
                orderId: $orderId,
                branchId: $branchId,
                note: $note,
                actorEmployeeId: $authorEmployeeId !== null && $authorEmployeeId > 0
                    ? $authorEmployeeId
                    : null,
                occurredAt: new DateTimeImmutable,
            ));
        }

        return $note;
    }
}
