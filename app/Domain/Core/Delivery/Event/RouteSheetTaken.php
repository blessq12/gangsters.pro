<?php

namespace App\Domain\Core\Delivery\Event;

final readonly class RouteSheetTaken
{
    /**
     * @param  list<int>  $orderIds
     * @param  int|null  $actorEmployeeId  кто назначил/взял (admin ≠ courier-получатель)
     */
    public function __construct(
        public int $routeSheetId,
        public array $orderIds,
        public int $courierId,
        public ?int $actorEmployeeId = null,
    ) {}
}
