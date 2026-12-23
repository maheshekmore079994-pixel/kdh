<?php

namespace App\Models;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $job_number
 * @property int $customer_id
 * @property int|null $service_id
 * @property int|null $service_variant_id
 * @property string $title
 * @property string|null $description
 * @property numeric-string $quantity
 * @property numeric-string $unit_price
 * @property numeric-string $total_amount
 * @property int|null $assigned_to
 * @property \DateTimeInterface $received_at
 * @property \DateTimeInterface|null $expected_at
 * @property \DateTimeInterface|null $delivered_at
 * @property JobStatus $status
 * @property string|null $notes
 * @property list<array{label: string, returned: bool}>|null $checklist
 * @property int|null $invoice_id
 * @property int $created_by
 * @property-read Service|null $service
 * @property-read Invoice|null $invoice
 */
class ServiceJob extends Model
{
    use SoftDeletes;

    protected $table = 'service_jobs';

    protected $fillable = [
        'job_number', 'customer_id', 'service_id', 'service_variant_id', 'title', 'description', 'quantity',
        'unit_price', 'total_amount', 'assigned_to', 'received_at', 'expected_at', 'delivered_at', 'status',
        'notes', 'checklist', 'invoice_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'received_at' => 'datetime',
            'expected_at' => 'datetime',
            'delivered_at' => 'datetime',
            'status' => JobStatus::class,
            'checklist' => 'array',
        ];
    }

    /** Documents the customer handed over that have not been returned yet. */
    public function unreturnedDocuments(): int
    {
        return count(array_filter($this->checklist ?? [], fn (array $item) => ! ($item['returned'] ?? false)));
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<ServiceVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ServiceVariant::class, 'service_variant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return HasMany<JobStatusHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(JobStatusHistory::class)->orderBy('id');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function paymentStatus(): ?PaymentStatus
    {
        if (! $this->invoice) {
            return null;
        }

        return PaymentStatus::fromAmounts($this->invoice->paid_amount, $this->invoice->total);
    }

    /**
     * @param  Builder<ServiceJob>  $query
     * @return Builder<ServiceJob>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('job_number', 'like', "%{$term}%")
            ->orWhere('title', 'like', "%{$term}%")
            ->orWhereHas('customer', fn (Builder $c) => $c
                ->where('name', 'like', "%{$term}%")
                ->orWhere('mobile', 'like', "%{$term}%")));
    }
}
