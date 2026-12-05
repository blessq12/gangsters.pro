<?php

namespace Tests\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderFormationFacts;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderAdminEditTest extends TestCase
{
    public function test_правка_клиента_и_оплаты_в_любом_статусе(): void
    {
        $order = $this->order(OrderStatus::InTransit);
        $order->replaceClient(new OrderClientSnapshot(2, 'Борис', '+79991112233'));
        $order->replacePaymentTerms('card_courier', 5000);

        $this->assertSame('Борис', $order->client()->name());
        $this->assertSame('card_courier', $order->paymentMethod());
        $this->assertSame(5000, $order->changeFromRubles());
    }

    public function test_замена_линий_пишет_order_lines_changed(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $order->replaceLines([
            new OrderLine(9, 'Новый ролл', 60000, 2, OrderLineType::Regular),
        ]);

        $this->assertSame(9, $order->lines()[0]->productId());
        $events = $order->pullDomainEvents();
        $this->assertInstanceOf(OrderLinesChanged::class, $events[0]);
        $this->assertSame(42, $events[0]->orderId);
        $this->assertSame(9, $events[0]->productionLines[0]['product_id']);
        $this->assertSame(120000, $events[0]->grandTotalKopecks);
    }

    public function test_delivered_нельзя_редактировать(): void
    {
        $order = $this->order(OrderStatus::Delivered);

        $this->expectException(\InvalidArgumentException::class);
        $order->replaceClient(new OrderClientSnapshot(2, 'Борис', '+79991112233'));
    }

    public function test_recalculate_на_confirmed_пишет_order_lines_changed(): void
    {
        $order = $this->order(OrderStatus::Confirmed);
        $order->recalculate(
            rules: $this->rules(),
            facts: new OrderFormationFacts(
                complements: [],
                giftCandidates: [['product_id' => 20, 'name' => 'Подарок']],
                gift: ['product_id' => 20, 'name' => 'Подарок'],
                rollsPerUnitByLineId: [1 => 1],
            ),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
            baseLines: [new OrderLine(1, 'Ролл', 50000, 2, OrderLineType::Regular)],
        );

        $types = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value.':'.$line->productId(),
            $order->lines(),
        );
        $this->assertSame(['regular:1', 'gift:20'], $types);

        $events = $order->pullDomainEvents();
        $this->assertInstanceOf(OrderLinesChanged::class, $events[0]);
        $this->assertSame(100000, $events[0]->grandTotalKopecks);
    }

    public function test_recalculate_на_preparing_запрещён(): void
    {
        $order = $this->order(OrderStatus::Preparing);

        $this->expectException(\InvalidArgumentException::class);
        $order->recalculate(
            rules: $this->rules(),
            facts: OrderFormationFacts::empty(),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
        );
    }

    public function test_отмена_несёт_контракт(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $order->cancel();

        $events = $order->pullDomainEvents();
        $cancelled = null;
        foreach ($events as $event) {
            if ($event instanceof OrderCancelled) {
                $cancelled = $event;
                break;
            }
        }
        $this->assertInstanceOf(OrderCancelled::class, $cancelled);
        $this->assertSame('preparing', $cancelled->fromStatus);
        $this->assertSame(50000, $cancelled->amountKopecks);
        $this->assertSame('cash', $cancelled->paymentMethod);
    }

    public function test_синк_статуса_по_кухне(): void
    {
        $order = $this->order(OrderStatus::Packed);
        $order->syncStatusFromKitchenProgress(allDone: false, allPacked: false);
        $this->assertSame(OrderStatus::Preparing, $order->status());

        $order->syncStatusFromKitchenProgress(allDone: true, allPacked: false);
        $this->assertSame(OrderStatus::Ready, $order->status());

        $order->syncStatusFromKitchenProgress(allDone: true, allPacked: true);
        $this->assertSame(OrderStatus::Packed, $order->status());
    }

    public function test_правка_слота_предзаказа(): void
    {
        $order = $this->order(OrderStatus::Confirmed);
        $slot = new DateTimeImmutable('2026-12-01 18:30:00');
        $order->replaceScheduledAt($slot);

        $this->assertSame($slot->format(DATE_ATOM), $order->scheduledAt()?->format(DATE_ATOM));

        $order->replaceScheduledAt(null);
        $this->assertNull($order->scheduledAt());
    }

    private function order(OrderStatus $status): Order
    {
        return Order::restore(
            id: 42,
            source: 'backoffice',
            checkoutId: null,
            partnerCode: null,
            externalOrderId: null,
            status: $status,
            lines: [new OrderLine(1, 'Ролл', 50000, 1, OrderLineType::Regular)],
            client: new OrderClientSnapshot(1, 'Анна', '+79990000000'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-11-25 12:00:00'),
            branchId: 2,
            paymentId: 1,
            paymentMethod: 'cash',
            changeFromRubles: null,
        );
    }

    private function rules(): OrderCommercialRules
    {
        return new OrderCommercialRules(
            id: 1,
            branchId: 2,
            giftRules: [[
                'order_channel' => 'pickup',
                'min_order_amount_kopecks' => 10000,
                'benefit_type' => 'gift',
                'is_active' => true,
                'allowed_weekdays' => [],
            ]],
            deliveryBenefit: [
                'free_delivery_threshold_kopecks' => 0,
                'outside_zone_surcharge_kopecks' => 0,
                'below_threshold_fee_mode' => 'base_tariff',
                'in_zone_at_threshold_fee_mode' => 'free',
                'outside_zone_at_threshold_fee_mode' => 'base_tariff',
                'is_active' => false,
            ],
            complementSetBenefit: [
                'units_per_set' => 4,
                'max_sets' => 0,
                'is_active' => false,
            ],
        );
    }
}
