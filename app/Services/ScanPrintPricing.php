<?php

namespace App\Services;

use App\Models\Service;
use App\Models\ServiceCategory;

/**
 * Scan & Print charges exactly what the catalogue says for per-page printing. Nothing here is a price:
 * admins change rates in Services & prices and new orders pick them up immediately.
 */
class ScanPrintPricing
{
    /** @return array{bw: ?int, colour: ?int} Rates in paise per page. */
    public function rates(): array
    {
        $services = $this->services();

        return [
            'bw' => $this->paise($services['bw']),
            'colour' => $this->paise($services['colour']),
        ];
    }

    /** @return array{bw: ?Service, colour: ?Service} The catalogue rows the rates come from (billable services). */
    public function services(): array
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
            'bw' => $this->usable($bw ?? ($bwMatches->count() === 1 ? $bwMatches->first() : null)),
            'colour' => $this->usable($colourMatches->count() === 1 ? $colourMatches->first() : null),
        ];
    }

    public function serviceFor(string $colour): ?Service
    {
        return $this->services()[$colour === 'colour' ? 'colour' : 'bw'];
    }

    private function usable(?Service $service): ?Service
    {
        return $this->paise($service) === null ? null : $service;
    }

    private function paise(?Service $service): ?int
    {
        if ($service === null || ! $service->is_active || $service->unit !== 'page' || $service->default_price === null) {
            return null;
        }

        $price = (string) $service->default_price;

        if (bccomp($price, '0.01', 2) < 0 || bccomp($price, '1000.00', 2) > 0) {
            return null;
        }

        return (int) bcmul($price, '100', 0);
    }
}
