<?php

namespace App\Application\Order\DTO;

final readonly class CreateOrderDto
{
    /**
     * @param  string|null  $rulesVersion  версия контекста, по которой фронт считал корзину
     * @param  int|null  $expectedTotalKopecks  итог, который видел клиент
     * @param  int|null  $actorEmployeeId  сотрудник BO (suppress self toast/push); public = null
     * @param  string|null  $clientOrderNote  комментарий клиента → ORD_order_notes (source=client)
     */
    public function __construct(
        public string $clientRequestId,
        public QuoteOrderDto $checkout,
        public ?string $rulesVersion = null,
        public ?int $expectedTotalKopecks = null,
        public ?int $actorEmployeeId = null,
        public ?string $clientOrderNote = null,
    ) {}
}
