<?php

namespace App\Enums;

enum PaymentMethodType: string
{
    case Cash = 'cash';
    case Upi = 'upi';
    case Bank = 'bank';
    case Online = 'online';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Upi => 'UPI',
            self::Bank => 'Bank transfer',
            self::Online => __('Online (gateway)'),
            self::Other => 'Other',
        };
    }
}
