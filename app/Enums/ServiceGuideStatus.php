<?php

namespace App\Enums;

enum ServiceGuideStatus: string
{
    case Draft = 'draft';
    case NeedsReview = 'needs_review';
    case Verified = 'verified';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::NeedsReview => 'Needs review',
            self::Verified => 'Verified',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::NeedsReview => 'amber',
            self::Verified => 'green',
        };
    }
}
