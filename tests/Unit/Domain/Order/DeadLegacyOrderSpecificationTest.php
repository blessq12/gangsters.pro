<?php

namespace Tests\Unit\Domain\Order;

use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Specification\DeadLegacyOrderSpecification;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DeadLegacyOrderSpecificationTest extends TestCase
{
    private DateTimeImmutable $before;

    protected function setUp(): void
    {
        $this->before = new DateTimeImmutable('2026-06-01 00:00:00');
    }

    public function test_preorder_waiting_не_кандидат_даже_без_связанных(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        foreach ([OrderStatus::Preorder, OrderStatus::ConfirmedPreorder] as $status) {
            $this->assertFalse(
                $spec->isSatisfiedBy($this->row($status->value)),
                $status->value.' должен быть waiting guard',
            );
        }
    }

    public function test_new_без_связанных_и_старый_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertTrue($spec->isSatisfiedBy($this->row(OrderStatus::New->value)));
    }

    public function test_new_со_связанными_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::New->value,
            hasTicket: true,
        )));
        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::New->value,
            hasPayment: true,
        )));
    }

    public function test_new_свежий_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::New->value,
            createdAt: new DateTimeImmutable('2026-06-01 00:00:00'),
        )));
    }

    public function test_confirmed_без_связанных_и_старый_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertTrue($spec->isSatisfiedBy($this->row(OrderStatus::Confirmed->value)));
    }

    public function test_preparing_без_связанных_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertTrue($spec->isSatisfiedBy($this->row(OrderStatus::Preparing->value)));
    }

    public function test_confirmed_с_тикетом_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::Confirmed->value,
            hasTicket: true,
        )));
    }

    public function test_ready_с_cancelled_тикетом_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::Ready->value,
            hasTicket: true,
        )));
    }

    public function test_заказ_на_route_stop_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::AssignedToRoute->value,
            hasRouteStop: true,
        )));
    }

    public function test_заказ_с_payment_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::Confirmed->value,
            hasPayment: true,
        )));
    }

    public function test_свежий_created_at_не_кандидат(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before);

        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::Confirmed->value,
            createdAt: new DateTimeImmutable('2026-06-01 00:00:00'),
        )));
        $this->assertFalse($spec->isSatisfiedBy($this->row(
            OrderStatus::Confirmed->value,
            createdAt: new DateTimeImmutable('2026-07-01 00:00:00'),
        )));
    }

    public function test_status_whitelist_сужает_past_статусы(): void
    {
        $spec = new DeadLegacyOrderSpecification(
            $this->before,
            statusWhitelist: [OrderStatus::Preparing->value],
        );

        $this->assertTrue($spec->isSatisfiedBy($this->row(OrderStatus::Preparing->value)));
        $this->assertFalse($spec->isSatisfiedBy($this->row(OrderStatus::Confirmed->value)));
    }

    public function test_branch_фильтр(): void
    {
        $spec = new DeadLegacyOrderSpecification($this->before, branchId: 2);

        $this->assertTrue($spec->isSatisfiedBy($this->row(OrderStatus::Confirmed->value, branchId: 2)));
        $this->assertFalse($spec->isSatisfiedBy($this->row(OrderStatus::Confirmed->value, branchId: 1)));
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
    private function row(
        string $status,
        ?DateTimeImmutable $createdAt = null,
        ?int $branchId = 1,
        bool $hasTicket = false,
        bool $hasRouteStop = false,
        bool $hasPayment = false,
    ): array {
        return [
            'order_id' => 1,
            'status' => $status,
            'created_at' => $createdAt ?? new DateTimeImmutable('2026-05-01 12:00:00'),
            'branch_id' => $branchId,
            'has_ticket' => $hasTicket,
            'has_route_stop' => $hasRouteStop,
            'has_payment' => $hasPayment,
        ];
    }
}
