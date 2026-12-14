<?php

namespace Tests\Domain\Delivery;

use App\Domain\Core\Delivery\Routing\Entity\RouteSheet;
use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use PHPUnit\Framework\TestCase;

final class RouteSheetPhaseMarksTest extends TestCase
{
    public function test_take_settle_complete_fill_phase_marks(): void
    {
        $sheet = RouteSheet::release(2, [10, 11]);
        $sheet->assignId(5);
        $sheet = $sheet->assignCourier(7)->take(7);

        $this->assertTrue($sheet->phaseMarks()->has('taken'));

        $sheet = $sheet->settle(10, RouteStopOutcome::Delivered, '', paymentMethod: 'cash');
        $settledStop = null;
        foreach ($sheet->stops() as $candidate) {
            if ($candidate->orderId() === 10) {
                $settledStop = $candidate;
            }
        }
        $this->assertNotNull($settledStop);
        $this->assertTrue($settledStop->phaseMarks()->has('settled'));
        $settledAt = $settledStop->phaseMarks()->toArray()['settled'];

        // Write-once: restoring settled stop keeps first stamp.
        $again = $settledStop->withOutcome(RouteStopOutcome::Delivered, '', $settledStop->phaseMarks()->get('settled'));
        $this->assertSame($settledAt, $again->phaseMarks()->toArray()['settled']);

        $sheet = $sheet->settle(11, RouteStopOutcome::WrittenOff, 'no_answer');
        $sheet = $sheet->complete();
        $this->assertTrue($sheet->phaseMarks()->has('completed'));
        $this->assertTrue($sheet->phaseMarks()->has('taken'));
    }
}
