<?php

namespace App\Enums;

use App\Support\Money;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::Partial => 'Partially paid',
            self::Paid => 'Paid',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unpaid => 'red',
            self::Partial => 'amber',
            self::Paid => 'green',
        };
    }

    public static function fromAmounts(string $paid, string $total): self
    {
        if (Money::cmp($paid, '0') <= 0) {
            return self::Unpaid;
        }

        return Money::cmp($paid, $total) >= 0 ? self::Paid : self::Partial;
    }
}
