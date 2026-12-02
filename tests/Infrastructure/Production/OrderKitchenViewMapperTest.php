<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Entity\WorkUnit;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Infrastructure\Production\Mapper\OrderKitchenViewMapper;
use App\Infrastructure\Production\Model\KitchenUnitModel;
use App\Infrastructure\Production\Model\OrderKitchenModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

final class OrderKitchenViewMapperTest extends TestCase
{
    public function test_to_persistence_и_to_domain_roundtrip_атрибутов(): void
    {
        $view = OrderKitchenView::open(
            10,
            2,
            [
                new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
                new WorkUnitDraft(2, 'Суп', WorkUnitClass::Hot),
            ],
            new DateTimeImmutable('2026-12-02 10:00:00'),
        );
        $ord = $view->units()[0]->id();
        $view->assignBatch([$ord], 5, StationCategory::Ordinary, 'batch-1');
        $view->markCooked($ord, 5);
        $view->pullDomainEvents();

        $mapper = new OrderKitchenViewMapper;
        $payload = $mapper->toPersistence($view);

        $this->assertSame(10, $payload['order']['order_id']);
        $this->assertTrue($payload['order']['cutting_gate_open']);
        $this->assertCount(2, $payload['units']);

        $row = new OrderKitchenModel;
        $row->timestamps = false;
        $row->setRawAttributes([
            'id' => 1,
            ...$payload['order'],
        ], true);

        $unitModels = [];
        foreach ($payload['units'] as $unit) {
            $m = new KitchenUnitModel;
            $m->timestamps = false;
            $m->setRawAttributes([
                'id' => count($unitModels) + 1,
                'kitchen_order_id' => 1,
                ...$unit,
            ], true);
            $unitModels[] = $m;
        }
        $row->setRelation('units', new Collection($unitModels));

        $restored = $mapper->toDomain($row);

        $this->assertSame(10, $restored->orderId());
        $this->assertSame(2, $restored->branchId());
        $this->assertTrue($restored->isCuttingGateOpen());
        $this->assertSame(WorkUnitStatus::Cooked, $restored->unitById($ord)->status());
        $this->assertNull($restored->unitById($ord)->stationId());
        $this->assertSame(WorkUnitStatus::Waiting, $restored->units()[1]->status());
        $this->assertSame(WorkUnitClass::Hot, $restored->units()[1]->class());
        $this->assertSame($view->nextUnitSeq(), $restored->nextUnitSeq());
    }

    public function test_restore_work_unit_напрямую(): void
    {
        $unit = WorkUnit::restore(
            'u-1-1',
            9,
            'Ролл',
            WorkUnitClass::Ordinary,
            WorkUnitStatus::Cutting,
            9,
            null,
        );

        $this->assertSame(WorkUnitStatus::Cutting, $unit->status());
        $this->assertSame(9, $unit->stationId());
    }
}
