<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Enum\KitchenTicketStatus;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use PHPUnit\Framework\TestCase;

/**
 * После раскрытия сета write-off идёт по product_id членов, не по id сета.
 */
final class KitchenTicketWriteOffEntryIdsTest extends TestCase
{
    public function test_снимок_для_списания_содержит_только_товары(): void
    {
        $roll = KitchenTicketLine::snapshot(10, 'Ролл', 2, false, 50, 'Комбо', 'set:0:50');
        $roll->assignId(1);
        $soup = KitchenTicketLine::snapshot(11, 'Суп', 1, true, 50, 'Комбо', 'set:0:50');
        $soup->assignId(2);
        $extra = KitchenTicketLine::snapshot(99, 'Соус', 1, false);
        $extra->assignId(3);

        $ticket = KitchenTicket::queue(7, 2, [$roll, $soup, $extra]);
        $ticket->assignId(15);
        $ticket->markLineStartWork(1, 1, 2);
        $ticket->markLineDone(1, 1, 2);
        $ticket->markLineStartWork(2, 1, 2);
        $ticket->markLineDone(2, 1, 2);
        $ticket->markLineStartWork(3, 1, 2);
        $ticket->markLineDone(3, 1, 2);

        $this->assertSame(KitchenTicketStatus::Completed, $ticket->status());

        $entryIds = [];
        foreach ($ticket->lines() as $line) {
            $entryIds[] = $line->productId();
        }

        $this->assertSame([10, 11, 99], $entryIds);
        $this->assertNotContains(50, $entryIds);
    }
}
