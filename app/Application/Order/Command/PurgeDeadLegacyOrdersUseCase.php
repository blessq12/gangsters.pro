<?php

namespace App\Application\Order\Command;

use App\Application\Order\DTO\PurgeDeadLegacyOrdersDto;
use App\Application\Order\Port\DeadLegacyOrderPurgePort;
use App\Domain\Core\Order\Specification\DeadLegacyOrderSpecification;
use App\Shared\Transaction\TransactionManager;
use Throwable;

/**
 * Снос мёртвых legacy-заказов (DB maintenance, не доменная отмена).
 */
final class PurgeDeadLegacyOrdersUseCase
{
    public function __construct(
        private readonly DeadLegacyOrderPurgePort $purge,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array{
     *     dry_run: bool,
     *     scanned: int,
     *     matched: int,
     *     deleted: int,
     *     skipped: int,
     *     errors: int,
     *     items: list<array{order_id: int, status: string, created_at: string, branch_id: int|null, action: string}>
     * }
     */
    public function execute(PurgeDeadLegacyOrdersDto $dto): array
    {
        $spec = new DeadLegacyOrderSpecification(
            before: $dto->before,
            statusWhitelist: $dto->statusWhitelist,
            branchId: $dto->branchId,
        );

        $candidates = $this->purge->listCandidates(
            before: $dto->before,
            statusWhitelist: $dto->statusWhitelist,
            branchId: $dto->branchId,
            limit: $dto->limit,
        );

        $items = [];
        $matched = 0;
        $deleted = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($candidates as $row) {
            if (! $spec->isSatisfiedBy($row)) {
                $skipped++;
                $items[] = $this->item($row, 'skipped_spec');

                continue;
            }

            $matched++;

            if (! $dto->execute) {
                $items[] = $this->item($row, 'would_delete');

                continue;
            }

            $orderId = (int) $row['order_id'];

            try {
                $this->transaction->run(function () use ($dto, $orderId, $row, &$deleted, &$skipped, &$items): void {
                    if (! $this->purge->stillMatches(
                        orderId: $orderId,
                        before: $dto->before,
                        statusWhitelist: $dto->statusWhitelist,
                        branchId: $dto->branchId,
                    )) {
                        $skipped++;
                        $items[] = $this->item($row, 'skipped_toctou');

                        return;
                    }

                    $this->purge->deleteOrder($orderId);
                    $deleted++;
                    $items[] = $this->item($row, 'deleted');
                });
            } catch (Throwable $e) {
                unset($e);
                $errors++;
                $items[] = $this->item($row, 'error');
            }
        }

        return [
            'dry_run' => ! $dto->execute,
            'scanned' => count($candidates),
            'matched' => $matched,
            'deleted' => $deleted,
            'skipped' => $skipped,
            'errors' => $errors,
            'items' => $items,
        ];
    }

    /**
     * @param  array{
     *     order_id: int,
     *     status: string,
     *     created_at: \DateTimeImmutable,
     *     branch_id: int|null,
     *     has_ticket: bool,
     *     has_route_stop: bool,
     *     has_payment: bool
     * }  $row
     * @return array{order_id: int, status: string, created_at: string, branch_id: int|null, action: string}
     */
    private function item(array $row, string $action): array
    {
        return [
            'order_id' => (int) $row['order_id'],
            'status' => (string) $row['status'],
            'created_at' => $row['created_at']->format(DATE_ATOM),
            'branch_id' => $row['branch_id'] !== null ? (int) $row['branch_id'] : null,
            'action' => $action,
        ];
    }
}
