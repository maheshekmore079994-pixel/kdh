<?php

namespace App\Services;

use App\Models\Service;
use App\Models\ServiceCategory;

class ScanPrintPricing
{
    /** @return array{bw: ?int, colour: ?int} Rates in paise per page. */
    public function rates(): array
    {
        $category = ServiceCategory::query()->where('slug', 'xerox-printing')->where('is_active', true)->first();

        if ($category === null) {
            return ['bw' => null, 'colour' => null];
        }

        $services = $category->services()->get();
        $bw = $services->firstWhere('code', 'KDH-RC-004');
        $bwMatches = $services->where('name', 'Black & white printing')->values();
        $colourMatches = $services->where('name', 'Colour printing')->values();

        return [
            'bw' => $this->paise($bw ?? ($bwMatches->count() === 1 ? $bwMatches->first() : null)),
            'colour' => $this->paise($colourMatches->count() === 1 ? $colourMatches->first() : null),
        ];
    }

    private function paise(?Service $service): ?int
    {
        if ($service === null || ! $service->is_active || $service->unit !== 'page' || $service->default_price === null) {
            return null;
        }

        $price = (string) $service->default_price;

        if (! is_numeric($price) || bccomp($price, '0.01', 2) < 0 || bccomp($price, '1000.00', 2) > 0) {
            return null;
        }

        return (int) bcmul($price, '100', 0);
    }
}
