<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $purchase_number
 * @property int $supplier_id
 * @property string|null $supplier_invoice_no
 * @property \DateTimeInterface $purchase_date
 * @property numeric-string $subtotal
 * @property numeric-string $other_charges
 * @property numeric-string $total
 * @property numeric-string $paid_amount
 * @property numeric-string $balance_due
 * @property PurchaseStatus $status
 * @property PaymentStatus $payment_status
 * @property string|null $notes
 * @property \DateTimeInterface|null $posted_at
 * @property int $created_by
 * @property \DateTimeInterface|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 */
class Purchase extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'purchase_number', 'supplier_id', 'supplier_invoice_no', 'purchase_date', 'subtotal', 'other_charges',
        'total', 'paid_amount', 'balance_due', 'status', 'payment_status', 'notes', 'posted_at', 'created_by',
        'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'subtotal' => 'decimal:2',
            'other_charges' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'status' => PurchaseStatus::class,
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderBy('paid_at');
    }

    /** @return MorphMany<StockMovement, $this> */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPosted(): bool
    {
        return $this->status === PurchaseStatus::Posted;
    }

    /**
     * @param  Builder<Purchase>  $query
     * @return Builder<Purchase>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('purchase_number', 'like', "%{$term}%")
            ->orWhere('supplier_invoice_no', 'like', "%{$term}%")
            ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', "%{$term}%")));
    }
}
