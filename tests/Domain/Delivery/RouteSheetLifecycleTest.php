<?php

namespace Tests\Domain\Delivery;

use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Delivery\Routing\Entity\RouteSheet;
use App\Domain\Core\Delivery\Routing\Enum\RouteSheetStatus;
use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use PHPUnit\Framework\TestCase;

final class RouteSheetLifecycleTest extends TestCase
{
    public function test_assign_id_пишет_только_order_added_to_route(): void
    {
        $sheet = RouteSheet::release(2, [10, 11]);
        $sheet->assignId(5);
        $classes = array_map(static fn (object $e): string => $e::class, $sheet->pullDomainEvents());

        $this->assertSame(
            [OrderAddedToRoute::class, OrderAddedToRoute::class],
            $classes,
        );
    }

    public function test_assign_courier_оставляет_released_без_route_sheet_taken(): void
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet->pullDomainEvents();

        $assigned = $sheet->assignCourier(7);

        $this->assertSame(RouteSheetStatus::Released, $assigned->status());
        $this->assertSame(7, $assigned->courierId());
        $this->assertSame([], $assigned->pullDomainEvents());
    }

    public function test_assign_courier_нельзя_переназначить_другому(): void
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet = $sheet->assignCourier(7);

        $this->expectException(\InvalidArgumentException::class);
        $sheet->assignCourier(8);
    }

    public function test_take_из_released_в_in_delivery(): void
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet->pullDomainEvents();
        $taken = $sheet->take(7);

        $this->assertSame(RouteSheetStatus::InDelivery, $taken->status());
        $this->assertSame(7, $taken->courierId());
    }

    public function test_take_после_assign_только_назначенный_курьер(): void
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet->pullDomainEvents();
        $sheet = $sheet->assignCourier(7);

        $this->expectException(\InvalidArgumentException::class);
        $sheet->take(8);
    }

    public function test_settle_до_take_запрещён(): void
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet = $sheet->assignCourier(7);

        $this->expectException(\InvalidArgumentException::class);
        $sheet->settle(10, RouteStopOutcome::Delivered, '', 'cash');
    }

    public function test_settle_delivered_требует_payment_method(): void
    {
        $sheet = $this->inDeliverySheet();

        $this->expectException(\InvalidArgumentException::class);
        $sheet->settle(10, RouteStopOutcome::Delivered, '', null);
    }

    public function test_take_событие_с_courier_id(): void
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet->pullDomainEvents();
        $events = $sheet->take(7)->pullDomainEvents();

        $this->assertInstanceOf(RouteSheetTaken::class, $events[0]);
        $this->assertSame(7, $events[0]->courierId);
        $this->assertSame([10], $events[0]->orderIds);
        $this->assertNull($events[0]->actorEmployeeId);
    }

    public function test_try_complete_когда_есть_pending_noop(): void
    {
        $sheet = $this->inDeliverySheet();
        $same = $sheet->tryComplete();

        $this->assertSame(RouteSheetStatus::InDelivery, $same->status());
    }

    public function test_try_complete_когда_все_закрыты(): void
    {
        $sheet = $this->inDeliverySheet();
        $sheet = $sheet->settle(10, RouteStopOutcome::Delivered, '', 'cash');
        $events = $sheet->pullDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(RouteStopSettled::class, $events[0]);

        $done = $sheet->tryComplete();
        $this->assertSame(RouteSheetStatus::Completed, $done->status());
        $this->assertSame([], $done->pullDomainEvents());
    }

    private function inDeliverySheet(): RouteSheet
    {
        $sheet = RouteSheet::release(2, [10]);
        $sheet->assignId(1);
        $sheet->pullDomainEvents();
        $sheet = $sheet->take(7);
        $sheet->pullDomainEvents();

        return $sheet;
    }
}
