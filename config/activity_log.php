<?php

use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderAdminEdited;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPickedUp;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Domain\Supporting\Payment\Event\PaymentPaid;
use App\Domain\Supporting\Payment\Event\PaymentRefunded;
use App\Infrastructure\Shared\ActivityLog\Listener\RecordActivityOnDomainEvent;

/**
 * Shared ActivityLog: domain event → RecordActivityOnDomainEvent (Observer).
 *
 * @return array{listen: array<class-string, list<class-string>>}
 */
return [
    'listen' => [
        OrderPlaced::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderConfirmed::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderStatusChanged::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderLinesChanged::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderAdminEdited::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderCancelled::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderPickedUp::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderNoteAdded::class => [
            RecordActivityOnDomainEvent::class,
        ],
        KitchenTicketStarted::class => [
            RecordActivityOnDomainEvent::class,
        ],
        KitchenTicketCompleted::class => [
            RecordActivityOnDomainEvent::class,
        ],
        OrderAddedToRoute::class => [
            RecordActivityOnDomainEvent::class,
        ],
        RouteSheetTaken::class => [
            RecordActivityOnDomainEvent::class,
        ],
        RouteStopSettled::class => [
            RecordActivityOnDomainEvent::class,
        ],
        PaymentPaid::class => [
            RecordActivityOnDomainEvent::class,
        ],
        PaymentRefunded::class => [
            RecordActivityOnDomainEvent::class,
        ],
    ],
];
