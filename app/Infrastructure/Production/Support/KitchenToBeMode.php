<?php

namespace App\Infrastructure\Production\Support;

/** Режимы cutover кухни to-be (шаг 13). Default = Off. */
enum KitchenToBeMode: string
{
    case Off = 'off';
    case Parallel = 'parallel';
    case Instead = 'instead';

    public static function normalize(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? self::Parallel : self::Off;
        }

        $raw = strtolower(trim((string) $value));
        if ($raw === '1' || $raw === 'true' || $raw === 'on' || $raw === 'yes') {
            return self::Parallel;
        }
        if ($raw === '0' || $raw === 'false' || $raw === 'off' || $raw === '') {
            return self::Off;
        }

        return self::tryFrom($raw) ?? self::Off;
    }
}
