<?php

namespace App\Models;

use App\Enums\ServiceGuideStatus;
use Database\Factories\ServiceGuideFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $service_id
 * @property int|null $verified_by
 * @property string $title
 * @property string $slug
 * @property list<string>|null $aliases
 * @property list<string>|null $search_keywords
 * @property string|null $category
 * @property string $state_scope
 * @property string $summary
 * @property list<string>|null $eligibility
 * @property list<string>|null $documents_required
 * @property list<string>|null $customer_details_required
 * @property list<string>|null $process_steps
 * @property list<array{label: string, url: string}>|null $official_links
 * @property string|null $official_fee
 * @property string|null $notes
 * @property list<string>|null $source_urls
 * @property string|null $search_content
 * @property Carbon|null $last_verified_at
 * @property ServiceGuideStatus $verification_status
 * @property bool $is_active
 */
class ServiceGuide extends Model
{
    /** @use HasFactory<ServiceGuideFactory> */
    use HasFactory;

    protected $fillable = [
        'service_id', 'verified_by', 'title', 'slug', 'aliases', 'search_keywords',
        'category', 'state_scope', 'summary', 'eligibility', 'documents_required',
        'customer_details_required', 'process_steps', 'official_links', 'official_fee',
        'notes', 'source_urls', 'last_verified_at', 'verification_status', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'search_keywords' => 'array',
            'eligibility' => 'array',
            'documents_required' => 'array',
            'customer_details_required' => 'array',
            'process_steps' => 'array',
            'official_links' => 'array',
            'official_fee' => 'decimal:2',
            'source_urls' => 'array',
            'last_verified_at' => 'datetime',
            'verification_status' => ServiceGuideStatus::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $guide): void {
            $guide->search_content = Str::lower(implode(' ', self::flatten([
                $guide->title,
                $guide->aliases,
                $guide->search_keywords,
                $guide->category,
                $guide->state_scope,
                $guide->summary,
                $guide->eligibility,
                $guide->documents_required,
                $guide->customer_details_required,
                $guide->process_steps,
            ])));
        });
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @param  Builder<ServiceGuide>  $query
     * @return Builder<ServiceGuide>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<ServiceGuide>  $query
     * @return Builder<ServiceGuide>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $words = preg_split('/\s+/u', Str::lower(trim((string) $term)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            $query->where('search_content', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query;
    }

    public function firstOfficialUrl(): ?string
    {
        return $this->official_links[0]['url'] ?? null;
    }

    /**
     * @return list<string>
     */
    private static function flatten(mixed $value): array
    {
        if (is_array($value)) {
            return array_merge(...array_map(self::flatten(...), $value));
        }

        return filled($value) ? [(string) $value] : [];
    }
}
