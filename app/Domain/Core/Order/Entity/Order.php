<?php

namespace App\Domain\Core\Order\Entity;

use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderPickedUp;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\Policy\OrderFormation;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderFormationFacts;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Order\ValueObject\OrderNumber;
use App\Shared\Enum\DeliveryMethod;
use App\Shared\ValueObject\PhaseMarks;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Агрегат заказа: позиции + снимки клиента/доставки + жизненный цикл.
 * branchId — ссылка на Company (филиал); paymentId — ссылка на Payment.
 */
final class Order
{
    /** @var list<object> */
    private array $domainEvents = [];

    /**
     * @param  list<OrderLine>  $lines
     */
    private function __construct(
        private ?int $id,
        private readonly string $source,
        private readonly ?string $checkoutId,
        private readonly ?string $partnerCode,
        private readonly ?string $externalOrderId,
        private OrderStatus $status,
        private array $lines,
        private OrderClientSnapshot $client,
        private OrderDeliveryInfo $delivery,
        private readonly DateTimeImmutable $createdAt,
        private ?int $branchId = null,
        private ?int $paymentId = null,
        private ?string $paymentMethod = null,
        private ?int $changeFromRubles = null,
        private ?DateTimeImmutable $scheduledAt = null,
        private ?DateTimeImmutable $releasedAt = null,
        private PhaseMarks $phaseMarks = new PhaseMarks([]),
        private ?string $cancelReason = null,
        private ?string $writeOffReason = null,
    ) {
        self::assertLines($this->lines);
    }

    /**
     * Создание заказа из базовых billable-позиций; коммерцию дописывает recalculate.
     *
     * @param  list<OrderLine>  $lines
     */
    public static function compose(
        string $checkoutId,
        OrderClientSnapshot $client,
        OrderDeliveryInfo $delivery,
        array $lines,
        DateTimeImmutable $createdAt,
        int $branchId,
        ?DateTimeImmutable $scheduledAt = null,
        string $source = 'site',
        ?string $partnerCode = null,
        ?string $externalOrderId = null,
    ): self {
        if ($checkoutId === '') {
            throw new \InvalidArgumentException('Заказ нельзя создать без ссылки на чекаут.');
        }
        if ($branchId < 1) {
            throw new \InvalidArgumentException('Заказ нельзя создать без филиала.');
        }

        return new self(
            id: null,
            source: $source,
            checkoutId: $checkoutId,
            partnerCode: $partnerCode,
            externalOrderId: $externalOrderId,
            status: $scheduledAt !== null && $scheduledAt > $createdAt
                ? OrderStatus::Preorder
                : OrderStatus::New,
            lines: array_values($lines),
            client: $client,
            delivery: $delivery,
            createdAt: $createdAt,
            branchId: $branchId,
            scheduledAt: $scheduledAt,
        );
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    public static function restore(
        int $id,
        string $source,
        ?string $checkoutId,
        ?string $partnerCode,
        ?string $externalOrderId,
        OrderStatus|string $status,
        array $lines,
        OrderClientSnapshot $client,
        OrderDeliveryInfo $delivery,
        DateTimeImmutable $createdAt,
        ?int $branchId = null,
        ?int $paymentId = null,
        ?string $paymentMethod = null,
        ?int $changeFromRubles = null,
        ?DateTimeImmutable $scheduledAt = null,
        ?DateTimeImmutable $releasedAt = null,
        PhaseMarks|array|null $phaseMarks = null,
        ?string $cancelReason = null,
        ?string $writeOffReason = null,
    ): self {
        return new self(
            id: $id,
            source: $source,
            checkoutId: $checkoutId,
            partnerCode: $partnerCode,
            externalOrderId: $externalOrderId,
            status: self::normalizeStatus($status),
            lines: $lines,
            client: $client,
            delivery: $delivery,
            createdAt: $createdAt,
            branchId: $branchId,
            paymentId: $paymentId,
            paymentMethod: $paymentMethod,
            changeFromRubles: $changeFromRubles,
            scheduledAt: $scheduledAt,
            releasedAt: $releasedAt,
            phaseMarks: $phaseMarks instanceof PhaseMarks
                ? $phaseMarks
                : PhaseMarks::fromArray($phaseMarks),
            cancelReason: self::nullableTrimmed($cancelReason),
            writeOffReason: self::nullableTrimmed($writeOffReason),
        );
    }

    /**
     * Пересчёт выгод по актуальным политикам. Только до старта готовки.
     *
     * @param  list<OrderLine>  $baseLines  только regular|set; null = взять текущие billable
     */
    public function recalculate(
        OrderCommercialRules $rules,
        OrderFormationFacts $facts,
        string $channel,
        DateTimeInterface $at,
        string $timezone,
        ?array $baseLines = null,
        ?OrderDeliveryInfo $delivery = null,
        bool $zoneIsRemote = false,
    ): void {
        $this->assertEditable();

        if (! in_array($this->status, [OrderStatus::New, OrderStatus::Preorder, OrderStatus::Confirmed], true)) {
            throw new \InvalidArgumentException('Пересчёт доступен только до начала готовки.');
        }

        $before = $this->productionLineSnapshots();
        $base = $baseLines ?? array_values(array_filter(
            $this->lines,
            static fn (OrderLine $line): bool => $line->isBillable(),
        ));

        $formed = OrderFormation::apply(
            baseLines: $base,
            delivery: $delivery ?? $this->delivery,
            rules: $rules,
            facts: $facts,
            channel: $channel,
            at: $at,
            timezone: $timezone,
            zoneIsRemote: $zoneIsRemote,
        );

        $this->lines = $formed['lines'];
        $this->delivery = $formed['delivery'];

        if ($this->id !== null && $before !== $this->productionLineSnapshots()) {
            $this->record(new OrderLinesChanged(
                orderId: $this->id,
                productionLines: $this->productionLineSnapshots(),
                packingComplements: $this->packingComplementSnapshots(),
                grandTotalKopecks: $this->grandTotalKopecks(),
            ));
        }
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Заказ ещё не сохранён.');
        }

        return $this->id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id уже назначен.');
        }

        if ($id < 1) {
            throw new \InvalidArgumentException('id должен быть положительным.');
        }

        $this->id = $id;
    }

    /**
     * Фиксирует факт оформления после получения id.
     * Условия оплаты запоминаются до OrderConfirmed (Payment создаётся по подтверждению).
     */
    public function markPlaced(
        string $paymentMethod,
        ?int $changeFromRubles = null,
        ?int $actorEmployeeId = null,
    ): void {
        if ($this->id === null) {
            throw new \LogicException('Нельзя зафиксировать оформление без id заказа.');
        }

        if (trim($paymentMethod) === '') {
            throw new \InvalidArgumentException('Способ оплаты обязателен при оформлении.');
        }

        if ($this->branchId === null || $this->branchId < 1) {
            throw new \LogicException('Нельзя зафиксировать оформление без филиала.');
        }

        $this->paymentMethod = $paymentMethod;
        $this->changeFromRubles = $changeFromRubles;

        $this->record(new OrderPlaced(
            orderId: $this->id,
            branchId: $this->branchId,
            status: $this->status->value,
            occurredAt: new DateTimeImmutable,
            actorEmployeeId: $actorEmployeeId !== null && $actorEmployeeId > 0
                ? $actorEmployeeId
                : null,
        ));
    }

    public function paymentMethod(): ?string
    {
        return $this->paymentMethod;
    }

    public function changeFromRubles(): ?int
    {
        return $this->changeFromRubles;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function checkoutId(): ?string
    {
        return $this->checkoutId;
    }

    public function clientRequestId(): ?string
    {
        return $this->checkoutId;
    }

    public function partnerCode(): ?string
    {
        return $this->partnerCode;
    }

    public function externalOrderId(): ?string
    {
        return $this->externalOrderId;
    }

    public function status(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @return list<OrderLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function client(): OrderClientSnapshot
    {
        return $this->client;
    }

    public function delivery(): OrderDeliveryInfo
    {
        return $this->delivery;
    }

    /**
     * Админ-правка клиента. Закрытые заказы нельзя менять.
     */
    public function replaceClient(OrderClientSnapshot $client): void
    {
        $this->assertEditable();
        $this->client = $client;
    }

    /**
     * Админ-правка доставки. Закрытые заказы нельзя менять.
     */
    public function replaceDelivery(OrderDeliveryInfo $delivery): void
    {
        $this->assertEditable();
        $this->delivery = $delivery;
    }

    /**
     * Админ-правка способа оплаты и сдачи. Закрытые заказы нельзя менять.
     */
    public function replacePaymentTerms(string $paymentMethod, ?int $changeFromRubles = null): void
    {
        $this->assertEditable();
        if (trim($paymentMethod) === '') {
            throw new \InvalidArgumentException('Способ оплаты обязателен.');
        }

        $this->paymentMethod = $paymentMethod;
        $this->changeFromRubles = $changeFromRubles;
    }

    /**
     * Админ-правка состава без formation (Preparing+).
     * Пишет OrderLinesChanged; статус кухни сбрасывается как проекция, не коммерция.
     *
     * @param  list<OrderLine>  $lines
     */
    public function replaceLines(array $lines): void
    {
        $this->assertEditable();
        self::assertLines($lines);
        $this->lines = array_values($lines);
        $this->syncStatusFromKitchenProgress(allDone: false, allPacked: false);

        if ($this->id !== null) {
            $this->record(new OrderLinesChanged(
                orderId: $this->id,
                productionLines: $this->productionLineSnapshots(),
                packingComplements: $this->packingComplementSnapshots(),
                grandTotalKopecks: $this->grandTotalKopecks(),
            ));
        }
    }

    /**
     * Проекция статуса по факту кухни/сборки (не коммерция). Не трогает cancelled.
     */
    public function syncStatusFromKitchenProgress(bool $allDone, bool $allPacked): void
    {
        if ($this->status === OrderStatus::Cancelled) {
            return;
        }

        if ($allPacked && $allDone) {
            $this->applyStatus(OrderStatus::Packed);

            return;
        }

        if ($allDone) {
            $this->applyStatus(OrderStatus::Ready);

            return;
        }

        if (in_array($this->status, [
            OrderStatus::New,
            OrderStatus::Preorder,
            OrderStatus::Confirmed,
        ], true)) {
            return;
        }

        $this->applyStatus(OrderStatus::Preparing);
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function paymentId(): ?int
    {
        return $this->paymentId;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function scheduledAt(): ?DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    /**
     * Момент выпуска на кухню (переход в confirmed). Источник live SLA без Analytics.
     */
    public function releasedAt(): ?DateTimeImmutable
    {
        return $this->releasedAt;
    }

    public function phaseMarks(): PhaseMarks
    {
        return $this->phaseMarks;
    }

    public function cancelReason(): ?string
    {
        return $this->cancelReason;
    }

    public function writeOffReason(): ?string
    {
        return $this->writeOffReason;
    }

    /**
     * Слот выполнения/получения. На статусах new|preorder синхронизирует тип:
     * будущее → preorder, иначе ASAP (null + new).
     */
    public function replaceScheduledAt(?DateTimeImmutable $scheduledAt): void
    {
        $this->assertEditable();

        if (! in_array($this->status, [OrderStatus::New, OrderStatus::Preorder], true)) {
            $this->scheduledAt = $scheduledAt;

            return;
        }

        if ($scheduledAt !== null && $scheduledAt > $this->createdAt) {
            $this->scheduledAt = $scheduledAt;
            $this->applyStatus(OrderStatus::Preorder);

            return;
        }

        $this->scheduledAt = null;
        $this->applyStatus(OrderStatus::New);
    }

    public function clientId(): ?int
    {
        return $this->client->clientId();
    }

    public function deliveryMethod(): DeliveryMethod
    {
        return $this->delivery->type();
    }

    /** Сумма billable-позиций без доставки. */
    public function subtotalKopecks(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            if ($line->isBillable()) {
                $total += $line->lineTotalKopecks();
            }
        }

        return $total;
    }

    /** Итого к оплате: billable + fee доставки. */
    public function grandTotalKopecks(): int
    {
        return $this->subtotalKopecks() + $this->delivery->feeKopecks();
    }

    /**
     * Позиции для кухни: regular / set / gift. Complement — только сборка (pack-only).
     *
     * @return list<OrderLine>
     */
    public function productionLines(): array
    {
        return array_values(array_filter(
            $this->lines,
            static fn (OrderLine $line): bool => in_array(
                $line->lineType(),
                [OrderLineType::Regular, OrderLineType::Set, OrderLineType::Gift],
                true,
            ),
        ));
    }

    /**
     * Комплектные для сборки админом (не кухня).
     *
     * @return list<OrderLine>
     */
    public function packingComplementLines(): array
    {
        return array_values(array_filter(
            $this->lines,
            static fn (OrderLine $line): bool => $line->lineType() === OrderLineType::Complement,
        ));
    }

    public function attachPayment(int $paymentId): void
    {
        if ($paymentId < 1) {
            throw new \InvalidArgumentException('paymentId должен быть положительным.');
        }

        if ($this->paymentId !== null && $this->paymentId !== $paymentId) {
            throw new \LogicException('К заказу уже привязан другой платёж.');
        }

        $this->paymentId = $paymentId;
    }

    public function accept(?int $actorEmployeeId = null): void
    {
        $this->transitionFrom(
            [OrderStatus::New],
            OrderStatus::Confirmed,
            'accept',
            $actorEmployeeId,
        );
    }

    public function verifyPreorder(?int $actorEmployeeId = null): void
    {
        if ($this->scheduledAt === null) {
            throw new \InvalidArgumentException(
                'Подтверждение предзаказа требует запланированного времени (scheduledAt).',
            );
        }

        $this->transition(
            OrderStatus::Preorder,
            OrderStatus::ConfirmedPreorder,
            'verifyPreorder',
            $actorEmployeeId,
        );
    }

    public function releaseToKitchen(?int $actorEmployeeId = null): void
    {
        if ($this->status === OrderStatus::Confirmed) {
            return;
        }

        $this->transitionFrom(
            [OrderStatus::ConfirmedPreorder],
            OrderStatus::Confirmed,
            'releaseToKitchen',
            $actorEmployeeId,
        );
        $this->confirm($actorEmployeeId);
    }

    /**
     * Публикует OrderConfirmed после accept (филиал уже на заказе с create).
     * Тикет и платёж создаются слушателями этого события.
     */
    public function confirm(?int $actorEmployeeId = null): void
    {
        if ($this->id === null) {
            throw new \LogicException('Нельзя подтвердить заказ без id.');
        }

        if ($this->status !== OrderStatus::Confirmed) {
            throw new \InvalidArgumentException(
                sprintf('Подтверждение доступно только в статусе «confirmed», сейчас «%s».', $this->status->value),
            );
        }

        if ($this->branchId === null) {
            throw new \InvalidArgumentException('Перед подтверждением нужно назначить филиал.');
        }

        if ($this->paymentMethod === null || trim($this->paymentMethod) === '') {
            throw new \LogicException('Нет условий оплаты для подтверждения заказа.');
        }

        $this->record(new OrderConfirmed(
            orderId: $this->id,
            branchId: $this->branchId,
            amountKopecks: $this->grandTotalKopecks(),
            paymentMethod: $this->paymentMethod,
            changeFromRubles: $this->changeFromRubles,
            productionLines: $this->productionLineSnapshots(),
            packingComplements: $this->packingComplementSnapshots(),
            actorEmployeeId: $actorEmployeeId,
        ));

        // preparing только через KitchenTicketStarted → startPreparing().
    }

    /**
     * @return list<array{product_id: int, name: string, quantity: int, is_hot: bool, line_type: string, size_code: string|null, size_label: string|null}>
     */
    private function productionLineSnapshots(): array
    {
        return $this->lineSnapshots($this->productionLines());
    }

    /**
     * @return list<array{product_id: int, name: string, quantity: int, is_hot: bool, line_type: string, size_code: string|null, size_label: string|null}>
     */
    private function packingComplementSnapshots(): array
    {
        return $this->lineSnapshots($this->packingComplementLines());
    }

    /**
     * @param  list<OrderLine>  $source
     * @return list<array{product_id: int, name: string, quantity: int, is_hot: bool, line_type: string, size_code: string|null, size_label: string|null}>
     */
    private function lineSnapshots(array $source): array
    {
        $lines = [];
        foreach ($source as $line) {
            $lines[] = [
                'product_id' => $line->productId(),
                'name' => $line->name(),
                'quantity' => $line->quantity(),
                'is_hot' => $line->isHot(),
                'line_type' => $line->lineType()->value,
                'size_code' => $line->sizeCode(),
                'size_label' => $line->sizeLabel(),
            ];
        }

        return $lines;
    }

    public function startPreparing(): void
    {
        if ($this->status === OrderStatus::Preparing) {
            return;
        }

        $this->transition(OrderStatus::Confirmed, OrderStatus::Preparing, 'startPreparing');
    }

    public function markReady(): void
    {
        $this->transition(OrderStatus::Preparing, OrderStatus::Ready, 'markReady');
    }

    public function markPacked(): void
    {
        $this->transition(OrderStatus::Ready, OrderStatus::Packed, 'markPacked');
    }

    public function canBeAssignedToRoute(): bool
    {
        return $this->status === OrderStatus::Packed && $this->delivery->isCourier();
    }

    public function assignToRoute(): void
    {
        if (! $this->delivery->isCourier()) {
            throw new \InvalidArgumentException('Заказ на самовывоз нельзя класть в маршрутный лист.');
        }

        $this->transition(OrderStatus::Packed, OrderStatus::AssignedToRoute, 'assignToRoute');
    }

    public function markDeliveredPickup(?int $actorEmployeeId = null): void
    {
        if (! $this->delivery->isPickup()) {
            throw new \InvalidArgumentException('Заказ с доставкой нельзя выдать как самовывоз.');
        }

        if ($this->paymentMethod === null || trim($this->paymentMethod) === '') {
            throw new \LogicException('Нет условий оплаты для выдачи самовывоза.');
        }

        $this->transition(OrderStatus::Packed, OrderStatus::Delivered, 'markDeliveredPickup', $actorEmployeeId);

        if ($this->id !== null) {
            $this->record(new OrderPickedUp(
                orderId: $this->id,
                amountKopecks: $this->grandTotalKopecks(),
                paymentMethod: $this->paymentMethod,
                actorEmployeeId: $actorEmployeeId,
            ));
        }
    }

    public function markInTransit(): void
    {
        $this->transition(OrderStatus::AssignedToRoute, OrderStatus::InTransit, 'markInTransit');
    }

    public function markDelivered(): void
    {
        $this->transition(OrderStatus::InTransit, OrderStatus::Delivered, 'markDelivered');
    }

    public function writeOff(?string $reason = null): void
    {
        $trimmed = self::nullableTrimmed($reason);
        if ($trimmed !== null) {
            $this->writeOffReason ??= $trimmed;
        }

        $this->transitionFrom(
            [OrderStatus::AssignedToRoute, OrderStatus::InTransit],
            OrderStatus::WrittenOff,
            'writeOff',
        );
    }

    public function cancel(?int $actorEmployeeId = null, ?string $reason = null): void
    {
        $allowed = [
            OrderStatus::New,
            OrderStatus::Preorder,
            OrderStatus::ConfirmedPreorder,
            OrderStatus::Confirmed,
            OrderStatus::Preparing,
            OrderStatus::Ready,
            OrderStatus::Packed,
            OrderStatus::AssignedToRoute,
        ];

        if (! in_array($this->status, $allowed, true)) {
            throw new \InvalidArgumentException(
                sprintf('Нельзя отменить заказ в статусе «%s».', $this->status->value),
            );
        }

        $trimmed = self::nullableTrimmed($reason);
        if ($trimmed !== null) {
            $this->cancelReason ??= $trimmed;
        }

        $fromStatus = $this->status->value;
        $amountKopecks = $this->grandTotalKopecks();
        $paymentMethod = $this->paymentMethod;
        $this->applyStatus(OrderStatus::Cancelled, $actorEmployeeId);

        if ($this->id !== null) {
            $this->record(new OrderCancelled(
                orderId: $this->id,
                fromStatus: $fromStatus,
                amountKopecks: $amountKopecks,
                paymentMethod: $paymentMethod,
                actorEmployeeId: $actorEmployeeId,
            ));
        }
    }

    /**
     * @return list<object>
     */
    public function pullDomainEvents(): array
    {
        $events = $this->domainEvents;
        $this->domainEvents = [];

        return $events;
    }

    private function transition(
        OrderStatus $from,
        OrderStatus $to,
        string $action,
        ?int $actorEmployeeId = null,
    ): void {
        $this->transitionFrom([$from], $to, $action, $actorEmployeeId);
    }

    /**
     * @param  list<OrderStatus>  $from
     */
    private function transitionFrom(
        array $from,
        OrderStatus $to,
        string $action,
        ?int $actorEmployeeId = null,
    ): void {
        if (! in_array($this->status, $from, true)) {
            $expected = implode('|', array_map(
                static fn (OrderStatus $status): string => $status->value,
                $from,
            ));

            throw new \InvalidArgumentException(
                sprintf(
                    'Действие «%s» недопустимо из статуса «%s» (ожидался «%s»).',
                    $action,
                    $this->status->value,
                    $expected,
                ),
            );
        }

        $this->applyStatus($to, $actorEmployeeId);
    }

    private function applyStatus(OrderStatus $to, ?int $actorEmployeeId = null): void
    {
        if ($this->status === $to) {
            return;
        }

        $from = $this->status;
        $this->status = $to;
        $occurredAt = new DateTimeImmutable;
        $this->phaseMarks = $this->phaseMarks->markOnce($to->value, $occurredAt);

        if ($to === OrderStatus::Confirmed && $this->releasedAt === null) {
            $this->releasedAt = $occurredAt;
            // Mirror released_at into JSON without new *_at columns.
            $this->phaseMarks = $this->phaseMarks->markOnce('confirmed', $occurredAt);
        }

        if ($this->id === null) {
            return;
        }

        $this->record(new OrderStatusChanged(
            orderId: $this->id,
            clientId: $this->clientId(),
            status: $to->value,
            fromStatus: $from->value,
            number: OrderNumber::format($this->id, $this->createdAt),
            occurredAt: $occurredAt,
            actorEmployeeId: $actorEmployeeId !== null && $actorEmployeeId > 0
                ? $actorEmployeeId
                : null,
        ));
    }

    public function canAddNotes(): bool
    {
        return ! in_array($this->status, [
            OrderStatus::Delivered,
            OrderStatus::WrittenOff,
            OrderStatus::Cancelled,
        ], true);
    }

    public function assertCanAddNotes(): void
    {
        if (! $this->canAddNotes()) {
            throw new \InvalidArgumentException('К закрытому заказу нельзя добавить пометку.');
        }
    }

    private function assertEditable(): void
    {
        if (in_array($this->status, [
            OrderStatus::Delivered,
            OrderStatus::WrittenOff,
            OrderStatus::Cancelled,
        ], true)) {
            throw new \InvalidArgumentException(
                sprintf('Заказ в статусе «%s» нельзя редактировать.', $this->status->value),
            );
        }
    }

    private function record(object $event): void
    {
        $this->domainEvents[] = $event;
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    private static function assertLines(array $lines): void
    {
        if ($lines === []) {
            throw new \InvalidArgumentException('Заказ нельзя создать с пустой корзиной.');
        }

        foreach ($lines as $line) {
            if (! $line instanceof OrderLine) {
                throw new \InvalidArgumentException('Ожидался OrderLine.');
            }
        }
    }

    private static function normalizeStatus(OrderStatus|string $status): OrderStatus
    {
        if ($status instanceof OrderStatus) {
            return $status;
        }

        try {
            return OrderStatus::from($status);
        } catch (\ValueError) {
            throw new \InvalidArgumentException('Недопустимый статус заказа: '.$status);
        }
    }

    private static function nullableTrimmed(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
