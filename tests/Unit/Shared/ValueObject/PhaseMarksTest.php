<?php

namespace Tests\Unit\Shared\ValueObject;

use App\Shared\ValueObject\PhaseMarks;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PhaseMarksTest extends TestCase
{
    public function test_mark_once_keeps_first_stamp(): void
    {
        $first = new DateTimeImmutable('2026-12-14T10:00:00+07:00');
        $second = new DateTimeImmutable('2026-12-14T11:00:00+07:00');

        $marks = PhaseMarks::empty()
            ->markOnce('preparing', $first)
            ->markOnce('preparing', $second);

        $this->assertTrue($marks->has('preparing'));
        $this->assertSame(
            $first->format(DATE_ATOM),
            $marks->get('preparing')?->format(DATE_ATOM),
        );
        $this->assertSame(
            ['preparing' => $first->format(DATE_ATOM)],
            $marks->toArray(),
        );
    }

    public function test_from_array_ignores_invalid_values(): void
    {
        $marks = PhaseMarks::fromArray([
            'ready' => '2026-12-14T12:00:00+07:00',
            'packed' => 123,
            '' => '2026-12-14T13:00:00+07:00',
        ]);

        $this->assertTrue($marks->has('ready'));
        $this->assertFalse($marks->has('packed'));
        $this->assertCount(1, $marks->toArray());
    }
}
