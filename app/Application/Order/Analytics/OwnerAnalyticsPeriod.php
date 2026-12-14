<?php

namespace App\Application\Order\Analytics;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Закрытые срезы периода owner-аналитики в timezone приложения.
 *
 * Strategy: один ключ среза → интервал [from, to].
 */
final class OwnerAnalyticsPeriod
{
    public const YESTERDAY = 'yesterday';

    public const LAST_WEEK = 'last_week';

    public const LAST_MONTH = 'last_month';

    public const QUARTER = 'quarter';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [
            self::YESTERDAY,
            self::LAST_WEEK,
            self::LAST_MONTH,
            self::QUARTER,
        ];
    }

    public static function isValid(string $key): bool
    {
        return in_array($key, self::keys(), true);
    }

    /**
     * @return array{key: string, from: DateTimeImmutable, to: DateTimeImmutable}
     */
    public static function resolve(
        string $key,
        ?DateTimeImmutable $now = null,
        ?DateTimeZone $timezone = null,
    ): array {
        if (! self::isValid($key)) {
            throw new InvalidArgumentException('Неизвестный срез периода аналитики: '.$key);
        }

        $tz = $timezone ?? new DateTimeZone('UTC');
        $nowLocal = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
        $todayStart = $nowLocal->setTime(0, 0, 0);

        return match ($key) {
            self::YESTERDAY => self::yesterday($todayStart),
            self::LAST_WEEK => self::lastWeek($todayStart),
            self::LAST_MONTH => self::lastMonth($todayStart),
            self::QUARTER => self::lastQuarter($todayStart),
            default => throw new InvalidArgumentException('Неизвестный срез периода аналитики: '.$key),
        };
    }

    /**
     * @return array{key: string, from: DateTimeImmutable, to: DateTimeImmutable}
     */
    private static function yesterday(DateTimeImmutable $todayStart): array
    {
        $from = $todayStart->sub(new DateInterval('P1D'));
        $to = $from->setTime(23, 59, 59);

        return ['key' => self::YESTERDAY, 'from' => $from, 'to' => $to];
    }

    /**
     * Прошлая ISO-неделя (пн–вс).
     *
     * @return array{key: string, from: DateTimeImmutable, to: DateTimeImmutable}
     */
    private static function lastWeek(DateTimeImmutable $todayStart): array
    {
        $weekday = (int) $todayStart->format('N'); // 1=Mon … 7=Sun
        $thisMonday = $todayStart->sub(new DateInterval('P'.($weekday - 1).'D'));
        $from = $thisMonday->sub(new DateInterval('P7D'));
        $to = $from->add(new DateInterval('P6D'))->setTime(23, 59, 59);

        return ['key' => self::LAST_WEEK, 'from' => $from, 'to' => $to];
    }

    /**
     * @return array{key: string, from: DateTimeImmutable, to: DateTimeImmutable}
     */
    private static function lastMonth(DateTimeImmutable $todayStart): array
    {
        $firstThisMonth = $todayStart->setDate(
            (int) $todayStart->format('Y'),
            (int) $todayStart->format('m'),
            1,
        );
        $to = $firstThisMonth->sub(new DateInterval('P1D'))->setTime(23, 59, 59);
        $from = $to->setDate((int) $to->format('Y'), (int) $to->format('m'), 1)->setTime(0, 0, 0);

        return ['key' => self::LAST_MONTH, 'from' => $from, 'to' => $to];
    }

    /**
     * Предыдущий календарный квартал.
     *
     * @return array{key: string, from: DateTimeImmutable, to: DateTimeImmutable}
     */
    private static function lastQuarter(DateTimeImmutable $todayStart): array
    {
        $month = (int) $todayStart->format('m');
        $year = (int) $todayStart->format('Y');
        $currentQuarter = (int) ceil($month / 3);
        $prevQuarter = $currentQuarter - 1;
        if ($prevQuarter < 1) {
            $prevQuarter = 4;
            $year--;
        }
        $startMonth = ($prevQuarter - 1) * 3 + 1;
        $from = $todayStart->setDate($year, $startMonth, 1)->setTime(0, 0, 0);
        $endMonth = $startMonth + 2;
        $lastDay = (int) $from->setDate($year, $endMonth, 1)->format('t');
        $to = $from->setDate($year, $endMonth, $lastDay)->setTime(23, 59, 59);

        return ['key' => self::QUARTER, 'from' => $from, 'to' => $to];
    }
}
