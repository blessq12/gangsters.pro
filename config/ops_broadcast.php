<?php

use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPickedUp;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketLineDone;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Infrastructure\Broadcasting\Listener\BroadcastOpsOnDomainEvent;

/**
 * Матрица ops-notify: доменное событие → broadcast listener.
 * Отдельно от write-матрицы domain_events (SRP).
 *
 * @return array{
 *     listen: array<class-string, list<class-string>>
 * }
 */
return [
    'listen' => [
        OrderPlaced::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        OrderConfirmed::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        OrderLinesChanged::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        KitchenTicketStarted::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        KitchenTicketLineDone::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        KitchenTicketCompleted::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        KitchenTicketLinePacked::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        OrderAddedToRoute::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        RouteSheetTaken::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        RouteStopSettled::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        OrderCancelled::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        OrderPickedUp::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
        OrderNoteAdded::class => [
            BroadcastOpsOnDomainEvent::class,
        ],
    ],
];
