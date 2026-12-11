<?php

namespace App\Application\Production\Query;

use App\Application\Analytics\SlaPresenter;
use App\Application\Production\Presenter\KitchenTicketPresenter;
use App\Application\Shared\PageParams;
use App\Domain\Core\Production\Port\ProductionOrderSnapshotPort;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;

final class ListQueueUseCase
{
    public function __construct(
        private readonly KitchenTicketRepository $tickets,
        private readonly ProductionOrderSnapshotPort $orders,
        private readonly KitchenTicketPresenter $presenter,
        private readonly SlaPresenter $slaPresenter,
    ) {}

    /**
     * @return array{
     *   pool: array{items: list<array<string, mixed>>, total: int, offset: int, limit: int},
     *   mine: list<array<string, mixed>>
     * }
     */
    public function execute(
        int $branchId,
        int $employeeId,
        int $offset = 0,
        int $limit = PageParams::DEFAULT_LIMIT,
        string $scope = 'active',
    ): array {
        ['offset' => $offset, 'limit' => $limit] = PageParams::normalize($offset, $limit);
        // active (default) = queued+started; queued = только ещё не взятые.
        $activeScope = $scope !== 'queued';

        $poolTickets = $activeScope
            ? $this->tickets->listActiveByBranchPage($branchId, $offset, $limit)
            : $this->tickets->listQueuedByBranchPage($branchId, $offset, $limit);
        $mineTickets = $employeeId > 0
            ? $this->tickets->listMineStartedByBranch($branchId, $employeeId)
            : [];

        $orderIds = [];
        foreach ($poolTickets as $ticket) {
            $orderIds[] = $ticket->orderId();
        }
        foreach ($mineTickets as $ticket) {
            $orderIds[] = $ticket->orderId();
        }
        $uniqueOrderIds = array_values(array_unique($orderIds));
        $snapshots = $this->orders->findMany($uniqueOrderIds);
        $releasedAtByOrderId = $this->slaPresenter->preloadReleasedAt($uniqueOrderIds);

        $poolItems = [];
        foreach ($poolTickets as $ticket) {
            $orderId = $ticket->orderId();
            $poolItems[] = $this->presenter->present(
                $ticket,
                $snapshots[$orderId] ?? null,
                $releasedAtByOrderId[$orderId] ?? null,
            );
        }

        $mineItems = [];
        foreach ($mineTickets as $ticket) {
            $orderId = $ticket->orderId();
            $mineItems[] = $this->presenter->present(
                $ticket,
                $snapshots[$orderId] ?? null,
                $releasedAtByOrderId[$orderId] ?? null,
            );
        }

        return [
            'pool' => PageParams::wrap(
                $poolItems,
                $activeScope
                    ? $this->tickets->countActiveByBranch($branchId)
                    : $this->tickets->countQueuedByBranch($branchId),
                $offset,
                $limit,
            ),
            'mine' => $mineItems,
            'scope' => $activeScope ? 'active' : 'queued',
        ];
    }
}
