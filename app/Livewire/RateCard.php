<?php

namespace App\Livewire;

use App\Models\ServiceCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Read-only price list for the counter: every active service with its variants, searchable, printable.
 * Prices come only from the catalogue; a service without a configured price shows "Price at counter".
 */
#[Title('Rate card')]
class RateCard extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    public function render(): View
    {
        $term = trim($this->search);

        $categories = ServiceCategory::query()->active()
            ->with(['services' => fn ($q) => $q->active()->orderBy('sort_order')->orderBy('name')->with(['variants' => fn ($v) => $v->where('is_active', true)->orderBy('sort_order')->orderBy('name')])])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(function (ServiceCategory $category) use ($term): ServiceCategory {
                if ($term !== '') {
                    $category->setRelation('services', $category->services->filter(fn ($service) => str_contains(mb_strtolower($service->name.' '.$service->code.' '.$service->description.' '.$category->name), mb_strtolower($term))
                        || $service->variants->contains(fn ($variant) => str_contains(mb_strtolower($variant->name), mb_strtolower($term))))->values());
                }

                return $category;
            })
            ->filter(fn (ServiceCategory $category) => $category->services->isNotEmpty())->values();

        return view('livewire.rate-card', [
            'categories' => $categories,
            'counts' => $this->counts($categories),
        ]);
    }

    /**
     * @param  Collection<int, ServiceCategory>  $categories
     * @return array{services: int, unpriced: int}
     */
    private function counts(Collection $categories): array
    {
        $services = $categories->flatMap->services;

        return [
            'services' => $services->count(),
            'unpriced' => $services->filter(fn ($service) => $service->default_price === null && $service->variants->isEmpty())->count(),
        ];
    }
}
