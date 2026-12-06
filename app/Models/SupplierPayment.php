<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $supplier_id
 * @property int|null $purchase_id
 * @property numeric-string $amount
 * @property int $payment_method_id
 * @property \DateTimeInterface $paid_at
 * @property string|null $reference
 * @property string|null $notes
 * @property int $paid_by
 * @property \DateTimeInterface|null $reversed_at
 * @property int|null $reversed_by
 * @property string|null $reversal_reason
 * @property-read Purchase|null $purchase
 */
class SupplierPayment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'supplier_id', 'purchase_id', 'amount', 'payment_method_id', 'paid_at', 'reference', 'notes', 'paid_by',
        'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @param  Builder<SupplierPayment>  $query
     * @return Builder<SupplierPayment>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('reversed_at');
    }

    /**
     * @param  Builder<SupplierPayment>  $query
     * @return Builder<SupplierPayment>
     */
    public function scopeBetween(Builder $query, string|\DateTimeInterface $from, string|\DateTimeInterface $to): Builder
    {
        return $query->whereBetween('paid_at', [$from, $to]);
    }
}
