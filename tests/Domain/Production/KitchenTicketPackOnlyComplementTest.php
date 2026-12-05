<?php

namespace Tests\Domain\Production;

use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Enum\KitchenTicketLineStatus;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\IdentityKitchenTicketProductionLinesExpander;

final class KitchenTicketPackOnlyComplementTest extends TestCase
{
    public function test_production_expand_пропускает_complement(): void
    {
        $expander = new IdentityKitchenTicketProductionLinesExpander;
        $lines = $expander->expand(1, [
            [
                'product_id' => 11,
                'name' => 'Ролл',
                'quantity' => 2,
                'is_hot' => false,
                'line_type' => OrderLineType::Regular->value,
            ],
            [
                'product_id' => 93,
                'name' => 'Соус',
                'quantity' => 2,
                'line_type' => OrderLineType::Complement->value,
            ],
        ]);

        $this->assertCount(1, $lines);
        $this->assertSame(11, $lines[0]->productId());
        $this->assertFalse($lines[0]->isPackOnly());
    }

    public function test_pack_only_complements_сразу_done_и_пакуются_без_кухни(): void
    {
        $expander = new IdentityKitchenTicketProductionLinesExpander;
        $cook = KitchenTicketLine::snapshot(11, 'Ролл', 1);
        $cook->assignId(101);
        $packOnly = $expander->packOnlyComplements([
            [
                'product_id' => 93,
                'name' => 'Соус',
                'quantity' => 2,
                'line_type' => OrderLineType::Complement->value,
            ],
        ]);
        $this->assertCount(1, $packOnly);
        $this->assertTrue($packOnly[0]->isPackOnly());
        $this->assertSame(KitchenTicketLineStatus::Done, $packOnly[0]->status());
        $packOnly[0]->assignId(102);

        $ticket = KitchenTicket::queue(10, 2, [$cook, $packOnly[0]]);
        $ticket->assignId(5);

        // Комплектные pack без ожидания кухни.
        $ticket->markLinePacked(102, 7);
        $this->assertTrue($ticket->lineById(102)->isPacked());
        $this->assertFalse($ticket->allActiveLinesPacked());

        $ticket->markLineStartWork(101, 77, 2);
        $ticket->markLineDone(101, 77, 2);
        $ticket->markLinePacked(101, 7);
        $this->assertTrue($ticket->allActiveLinesPacked());
    }

    public function test_кухня_не_берёт_pack_only_в_работу(): void
    {
        $line = KitchenTicketLine::packOnlyComplement(93, 'Соус', 1);
        $this->expectException(\LogicException::class);
        $line->startWork(1);
    }

}
