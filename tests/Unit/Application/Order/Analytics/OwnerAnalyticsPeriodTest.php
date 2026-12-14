<?php

namespace Tests\Unit\Application\Order\Analytics;

use App\Application\Order\Analytics\OwnerAnalyticsPeriod;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OwnerAnalyticsPeriodTest extends TestCase
{
    private DateTimeZone $tz;

    protected function setUp(): void
    {
        $this->tz = new DateTimeZone('Asia/Tomsk');
    }

    public function test_yesterday(): void
    {
        $now = new DateTimeImmutable('2026-12-14 16:22:00', $this->tz);
        $period = OwnerAnalyticsPeriod::resolve(OwnerAnalyticsPeriod::YESTERDAY, $now, $this->tz);

        $this->assertSame('yesterday', $period['key']);
        $this->assertSame('2026-12-13 00:00:00', $period['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 23:59:59', $period['to']->format('Y-m-d H:i:s'));
    }

    public function test_last_week_iso_monday_sunday(): void
    {
        // 2026-12-14 — понедельник → прошлая неделя 7–13 декабря
        $now = new DateTimeImmutable('2026-12-14 10:00:00', $this->tz);
        $period = OwnerAnalyticsPeriod::resolve(OwnerAnalyticsPeriod::LAST_WEEK, $now, $this->tz);

        $this->assertSame('2026-12-07 00:00:00', $period['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 23:59:59', $period['to']->format('Y-m-d H:i:s'));
    }

    public function test_last_month(): void
    {
        $now = new DateTimeImmutable('2026-12-14 10:00:00', $this->tz);
        $period = OwnerAnalyticsPeriod::resolve(OwnerAnalyticsPeriod::LAST_MONTH, $now, $this->tz);

        $this->assertSame('2026-11-01 00:00:00', $period['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 23:59:59', $period['to']->format('Y-m-d H:i:s'));
    }

    public function test_previous_quarter_from_q4(): void
    {
        $now = new DateTimeImmutable('2026-12-14 10:00:00', $this->tz);
        $period = OwnerAnalyticsPeriod::resolve(OwnerAnalyticsPeriod::QUARTER, $now, $this->tz);

        $this->assertSame('2026-07-01 00:00:00', $period['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-30 23:59:59', $period['to']->format('Y-m-d H:i:s'));
    }

    public function test_previous_quarter_wraps_year(): void
    {
        $now = new DateTimeImmutable('2026-02-10 10:00:00', $this->tz);
        $period = OwnerAnalyticsPeriod::resolve(OwnerAnalyticsPeriod::QUARTER, $now, $this->tz);

        $this->assertSame('2025-10-01 00:00:00', $period['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2025-12-31 23:59:59', $period['to']->format('Y-m-d H:i:s'));
    }

    public function test_invalid_key(): void
    {
        $this->expectException(InvalidArgumentException::class);
        OwnerAnalyticsPeriod::resolve('today', new DateTimeImmutable('now', $this->tz), $this->tz);
    }
}
