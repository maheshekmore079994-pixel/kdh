<?php

namespace App\Livewire\Knowledge;

use App\Enums\ServiceGuideStatus;
use App\Models\Service;
use App\Models\ServiceGuide;
use App\Services\AuditService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Service Help')]
class Index extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'guide')]
    public ?int $selectedGuideId = null;

    public ?int $editingId = null;

    public ?int $serviceId = null;

    public string $title = '';

    public string $slug = '';

    public string $aliasesText = '';

    public string $keywordsText = '';

    public string $category = '';

    public string $stateScope = 'All India';

    public string $summary = '';

    public string $eligibilityText = '';

    public string $documentsText = '';

    public string $customerDetailsText = '';

    public string $processStepsText = '';

    public string $officialLinksText = '';

    public string $officialFee = '';

    public string $notes = '';

    public string $sourceUrlsText = '';

    public function selectGuide(int $id): void
    {
        $this->accessibleGuides()->findOrFail($id);
        $this->selectedGuideId = $id;
    }

    public function create(): void
    {
        Gate::authorize('settings');
        $this->resetForm();
        Flux::modal('service-guide-form')->show();
    }

    public function edit(int $id): void
    {
        Gate::authorize('settings');
        $guide = ServiceGuide::query()->findOrFail($id);

        $this->editingId = $guide->id;
        $this->serviceId = $guide->service_id;
        $this->title = $guide->title;
        $this->slug = $guide->slug;
        $this->aliasesText = $this->linesToText($guide->aliases);
        $this->keywordsText = $this->linesToText($guide->search_keywords);
        $this->category = (string) $guide->category;
        $this->stateScope = $guide->state_scope;
        $this->summary = $guide->summary;
        $this->eligibilityText = $this->linesToText($guide->eligibility);
        $this->documentsText = $this->linesToText($guide->documents_required);
        $this->customerDetailsText = $this->linesToText($guide->customer_details_required);
        $this->processStepsText = $this->linesToText($guide->process_steps);
        $this->officialLinksText = collect($guide->official_links)
            ->map(fn (array $link): string => $link['label'].' | '.$link['url'])
            ->implode("\n");
        $this->officialFee = $guide->official_fee ?? '';
        $this->notes = (string) $guide->notes;
        $this->sourceUrlsText = $this->linesToText($guide->source_urls);
        $this->resetValidation();

        Flux::modal('service-guide-form')->show();
    }

    public function save(AuditService $audit): void
    {
        Gate::authorize('settings');

        $validated = $this->validate([
            'serviceId' => ['nullable', 'exists:services,id'],
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180', Rule::unique('service_guides', 'slug')->ignore($this->editingId)],
            'aliasesText' => ['nullable', 'string', 'max:3000'],
            'keywordsText' => ['nullable', 'string', 'max:3000'],
            'category' => ['nullable', 'string', 'max:100'],
            'stateScope' => ['required', 'string', 'max:60'],
            'summary' => ['required', 'string', 'max:3000'],
            'eligibilityText' => ['nullable', 'string', 'max:8000'],
            'documentsText' => ['nullable', 'string', 'max:8000'],
            'customerDetailsText' => ['nullable', 'string', 'max:8000'],
            'processStepsText' => ['nullable', 'string', 'max:12000'],
            'officialLinksText' => ['required', 'string', 'max:8000'],
            'officialFee' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'sourceUrlsText' => ['required', 'string', 'max:8000'],
        ]);

        $officialLinks = $this->parseOfficialLinks($validated['officialLinksText']);
        $sourceUrls = $this->parseUrls($validated['sourceUrlsText'], 'sourceUrlsText');

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $guide = $this->editingId
            ? ServiceGuide::query()->findOrFail($this->editingId)
            : new ServiceGuide([
                'verification_status' => ServiceGuideStatus::Draft,
                'is_active' => false,
            ]);

        $guide->fill([
            'service_id' => $validated['serviceId'],
            'title' => trim($validated['title']),
            'slug' => $validated['slug'] ? Str::slug($validated['slug']) : $this->uniqueSlug($validated['title'], $guide->id),
            'aliases' => $this->parseLines($validated['aliasesText']),
            'search_keywords' => $this->parseLines($validated['keywordsText']),
            'category' => filled($validated['category']) ? trim($validated['category']) : null,
            'state_scope' => trim($validated['stateScope']),
            'summary' => trim($validated['summary']),
            'eligibility' => $this->parseLines($validated['eligibilityText']),
            'documents_required' => $this->parseLines($validated['documentsText']),
            'customer_details_required' => $this->parseLines($validated['customerDetailsText']),
            'process_steps' => $this->parseLines($validated['processStepsText']),
            'official_links' => $officialLinks,
            'official_fee' => filled($validated['officialFee']) ? $validated['officialFee'] : null,
            'notes' => filled($validated['notes']) ? trim($validated['notes']) : null,
            'source_urls' => $sourceUrls,
        ]);

        if ($guide->exists) {
            $contentChanged = $guide->isDirty();
            if ($contentChanged && $guide->verification_status === ServiceGuideStatus::Verified) {
                $guide->verification_status = ServiceGuideStatus::NeedsReview;
            }

            $audit->logChanges('service-guide.updated', $guide);
            $guide->save();
        } else {
            $guide->save();
            $audit->log('service-guide.created', $guide, [], ['title' => $guide->title]);
        }

        $this->selectedGuideId = $guide->id;
        Flux::modal('service-guide-form')->close();
        Flux::toast(variant: 'success', text: __('Service guide saved.'));
    }

    public function verify(int $id, AuditService $audit): void
    {
        Gate::authorize('settings');
        $guide = ServiceGuide::query()->findOrFail($id);

        if (empty($guide->source_urls) || empty($guide->official_links)) {
            Flux::toast(variant: 'danger', text: __('Add an official link and source URL before verification.'));

            return;
        }

        $guide->forceFill([
            'verification_status' => ServiceGuideStatus::Verified,
            'last_verified_at' => now(),
            'verified_by' => auth()->id(),
        ]);
        $audit->logChanges('service-guide.verified', $guide);
        $guide->save();

        Flux::toast(variant: 'success', text: __('Guide marked verified.'));
    }

    public function togglePublished(int $id, AuditService $audit): void
    {
        Gate::authorize('settings');
        $guide = ServiceGuide::query()->findOrFail($id);

        if (! $guide->is_active && (
            $guide->verification_status !== ServiceGuideStatus::Verified
            || $guide->last_verified_at === null
            || empty($guide->source_urls)
            || empty($guide->official_links)
        )) {
            Flux::toast(variant: 'danger', text: __('Verify this guide and retain its official sources before publishing.'));

            return;
        }

        $guide->is_active = ! $guide->is_active;
        $audit->logChanges('service-guide.publication.updated', $guide);
        $guide->save();

        Flux::toast(variant: 'success', text: $guide->is_active ? __('Guide published.') : __('Guide unpublished.'));
    }

    public function delete(int $id, AuditService $audit): void
    {
        Gate::authorize('settings');
        $guide = ServiceGuide::query()->findOrFail($id);

        if ($guide->is_active) {
            Flux::toast(variant: 'danger', text: __('Unpublish this guide before deleting it.'));

            return;
        }

        $audit->log('service-guide.deleted', $guide, ['title' => $guide->title, 'slug' => $guide->slug]);
        $guide->delete();
        $this->selectedGuideId = null;

        Flux::toast(variant: 'success', text: __('Guide deleted.'));
    }

    public function render(): View
    {
        $canManage = Gate::allows('settings');
        $guides = $this->accessibleGuides()
            ->with(['service.variants' => fn ($query) => $query->where('is_active', true)])
            ->search($this->search)
            ->orderByDesc('is_active')
            ->orderBy('title')
            ->limit(75)
            ->get();

        $selectedGuide = $this->selectedGuideId
            ? $this->accessibleGuides()
                ->with(['service.variants' => fn ($query) => $query->where('is_active', true), 'verifier'])
                ->find($this->selectedGuideId)
            : $guides->first();

        if ($selectedGuide && $this->selectedGuideId === null) {
            $this->selectedGuideId = $selectedGuide->id;
        }

        return view('livewire.knowledge.index', [
            'guides' => $guides,
            'selectedGuide' => $selectedGuide,
            'canManage' => $canManage,
            'services' => $canManage
                ? Service::query()->with('category')->orderBy('name')->get()
                : collect(),
        ]);
    }

    /** @return Builder<ServiceGuide> */
    private function accessibleGuides(): Builder
    {
        return ServiceGuide::query()->when(! Gate::allows('settings'), fn ($query) => $query->published());
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'serviceId', 'title', 'slug', 'aliasesText', 'keywordsText',
            'category', 'summary', 'eligibilityText', 'documentsText', 'customerDetailsText',
            'processStepsText', 'officialLinksText', 'officialFee', 'notes', 'sourceUrlsText',
        ]);
        $this->stateScope = 'All India';
        $this->resetValidation();
    }

    /** @return list<string> */
    private function parseLines(?string $value): array
    {
        $result = [];

        foreach (preg_split('/\R/u', (string) $value) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && ! in_array($line, $result, true)) {
                $result[] = $line;
            }
        }

        return $result;
    }

    /** @return list<array{label: string, url: string}> */
    private function parseOfficialLinks(string $value): array
    {
        $links = [];
        foreach ($this->parseLines($value) as $line) {
            [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($url === '' || ! $this->validHttpUrl($url)) {
                $this->addError('officialLinksText', __('Use one official link per line as Label | https://example.gov.in/.'));

                return [];
            }

            $links[] = ['label' => $label ?: 'Official portal', 'url' => $url];
        }

        return $links;
    }

    /** @return list<string> */
    private function parseUrls(string $value, string $field): array
    {
        $urls = $this->parseLines($value);
        foreach ($urls as $url) {
            if (! $this->validHttpUrl($url)) {
                $this->addError($field, __('Every source must be a complete http or https URL.'));

                return [];
            }
        }

        return $urls;
    }

    private function validHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    /** @param list<string>|null $lines */
    private function linesToText(?array $lines): string
    {
        return implode("\n", $lines ?? []);
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'service-guide';
        $slug = $base;
        $suffix = 2;

        while (ServiceGuide::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
