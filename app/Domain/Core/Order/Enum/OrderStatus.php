<?php

namespace App\Domain\Core\Order\Enum;

enum OrderStatus: string
{
    case New = 'new';
    case Preorder = 'preorder';
    case ConfirmedPreorder = 'confirmed_preorder';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Packed = 'packed';
    case AssignedToRoute = 'assigned_to_route';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case WrittenOff = 'written_off';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Delivered, self::WrittenOff, self::Cancelled => true,
            self::New,
            self::Preorder,
            self::ConfirmedPreorder,
            self::Confirmed,
            self::Preparing,
            self::Ready,
            self::Packed,
            self::AssignedToRoute,
            self::InTransit => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function terminalValues(): array
    {
        return [
            self::Delivered->value,
            self::WrittenOff->value,
            self::Cancelled->value,
        ];
    }
}
