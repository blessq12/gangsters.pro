<?php

namespace Tests\Application\Order;

use App\Application\Order\Command\PurgeDeadLegacyOrdersUseCase;
use App\Application\Order\DTO\PurgeDeadLegacyOrdersDto;
use App\Console\Commands\PurgeDeadLegacyOrdersCommand;
use App\Domain\Core\Order\Enum\OrderStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\InMemoryDeadLegacyOrderPurgePort;

final class PurgeDeadLegacyOrdersUseCaseTest extends TestCase
{
    private InMemoryDeadLegacyOrderPurgePort $purge;

    private PurgeDeadLegacyOrdersUseCase $useCase;

    private DateTimeImmutable $before;

    protected function setUp(): void
    {
        $this->purge = new InMemoryDeadLegacyOrderPurgePort;
        $this->useCase = new PurgeDeadLegacyOrdersUseCase(
            $this->purge,
            new ImmediateTransactionManager,
        );
        $this->before = new DateTimeImmutable('2026-06-01 00:00:00');
    }

    public function test_dry_run_не_удаляет_и_матчит_только_dead_legacy(): void
    {
        $this->purge->seed($this->order(1, OrderStatus::New->value));
        $this->purge->seed($this->order(2, OrderStatus::Preorder->value));
        $this->purge->seed($this->order(3, OrderStatus::ConfirmedPreorder->value));
        $this->purge->seed($this->order(4, OrderStatus::Confirmed->value));
        $this->purge->seed($this->order(5, OrderStatus::Preparing->value, hasTicket: true));
        $this->purge->seed($this->order(6, OrderStatus::Ready->value));
        $this->purge->seed($this->order(7, OrderStatus::New->value, hasTicket: true));

        $result = $this->useCase->execute(new PurgeDeadLegacyOrdersDto(
            before: $this->before,
            execute: false,
        ));

        $this->assertTrue($result['dry_run']);
        $this->assertSame(3, $result['matched']);
        $this->assertSame(0, $result['deleted']);
        $this->assertTrue($this->purge->exists(1));
        $this->assertTrue($this->purge->exists(4));
        $this->assertTrue($this->purge->exists(6));
        $this->assertTrue($this->purge->exists(7));

        $actions = array_column($result['items'], 'action', 'order_id');
        $this->assertSame('would_delete', $actions[1]);
        $this->assertSame('would_delete', $actions[4]);
        $this->assertSame('would_delete', $actions[6]);
        $this->assertArrayNotHasKey(7, $actions);
    }

    public function test_execute_удаляет_и_повтор_идемпотентен(): void
    {
        $this->purge->seed($this->order(10, OrderStatus::Confirmed->value));
        $this->purge->seed($this->order(11, OrderStatus::New->value));
        $this->purge->seed($this->order(12, OrderStatus::Preorder->value));

        $first = $this->useCase->execute(new PurgeDeadLegacyOrdersDto(
            before: $this->before,
            execute: true,
        ));

        $this->assertSame(2, $first['deleted']);
        $this->assertFalse($this->purge->exists(10));
        $this->assertFalse($this->purge->exists(11));
        $this->assertTrue($this->purge->exists(12));

        $second = $this->useCase->execute(new PurgeDeadLegacyOrdersDto(
            before: $this->before,
            execute: true,
        ));

        $this->assertSame(0, $second['matched']);
        $this->assertSame(0, $second['deleted']);
    }

    public function test_toctou_skip_если_появился_тикет(): void
    {
        $this->purge->seed($this->order(20, OrderStatus::Confirmed->value));

        $port = $this->purge;
        $useCase = new PurgeDeadLegacyOrdersUseCase(
            new class($port) implements \App\Application\Order\Port\DeadLegacyOrderPurgePort {
                public function __construct(private InMemoryDeadLegacyOrderPurgePort $inner) {}

                public function listCandidates(
                    DateTimeImmutable $before,
                    ?array $statusWhitelist,
                    ?int $branchId,
                    ?int $limit,
                ): array {
                    return $this->inner->listCandidates($before, $statusWhitelist, $branchId, $limit);
                }

                public function stillMatches(
                    int $orderId,
                    DateTimeImmutable $before,
                    ?array $statusWhitelist,
                    ?int $branchId,
                ): bool {
                    $this->inner->attachTicket($orderId);

                    return $this->inner->stillMatches($orderId, $before, $statusWhitelist, $branchId);
                }

                public function deleteOrder(int $orderId): void
                {
                    $this->inner->deleteOrder($orderId);
                }
            },
            new ImmediateTransactionManager,
        );

        $result = $useCase->execute(new PurgeDeadLegacyOrdersDto(
            before: $this->before,
            execute: true,
        ));

        $this->assertSame(0, $result['deleted']);
        $this->assertSame(1, $result['skipped']);
        $this->assertTrue($this->purge->exists(20));
    }

    public function test_artisan_signature(): void
    {
        $command = new PurgeDeadLegacyOrdersCommand;
        $this->assertSame('orders:purge-dead-legacy', $command->getName());
    }

    /**
     * @return array{
     *     order_id: int,
     *     status: string,
     *     created_at: DateTimeImmutable,
     *     branch_id: int|null,
     *     has_ticket: bool,
     *     has_route_stop: bool,
     *     has_payment: bool
     * }
     */
    private function order(
        int $id,
        string $status,
        bool $hasTicket = false,
        bool $hasRouteStop = false,
        bool $hasPayment = false,
    ): array {
        return [
            'order_id' => $id,
            'status' => $status,
            'created_at' => new DateTimeImmutable('2026-05-01 10:00:00'),
            'branch_id' => 1,
            'has_ticket' => $hasTicket,
            'has_route_stop' => $hasRouteStop,
            'has_payment' => $hasPayment,
        ];
    }
}
