<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $payment_number
 * @property int $invoice_id
 * @property int|null $customer_id
 * @property numeric-string $amount
 * @property int $payment_method_id
 * @property \DateTimeInterface $paid_at
 * @property string|null $reference
 * @property string|null $notes
 * @property int $received_by
 * @property \DateTimeInterface|null $reversed_at
 * @property int|null $reversed_by
 * @property string|null $reversal_reason
 * @property-read Invoice $invoice
 */
class Payment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'payment_number', 'invoice_id', 'customer_id', 'amount', 'payment_method_id', 'paid_at', 'reference',
        'notes', 'received_by', 'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('reversed_at');
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public function scopeBetween(Builder $query, string|\DateTimeInterface $from, string|\DateTimeInterface $to): Builder
    {
        return $query->whereBetween('paid_at', [$from, $to]);
    }
}
