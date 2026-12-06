<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $expense_number
 * @property Carbon $expense_date
 * @property int $expense_category_id
 * @property string $description
 * @property numeric-string $amount
 * @property int $payment_method_id
 * @property string|null $vendor
 * @property string|null $notes
 * @property int $created_by
 * @property string|null $deleted_reason
 * @property int|null $deleted_by
 */
class Expense extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'expense_number', 'expense_date', 'expense_category_id', 'description', 'amount', 'payment_method_id',
        'vendor', 'notes', 'created_by', 'deleted_reason', 'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeBetween(Builder $query, string|\DateTimeInterface $from, string|\DateTimeInterface $to): Builder
    {
        return $query->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to);
    }

    /**
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('description', 'like', "%{$term}%")
            ->orWhere('vendor', 'like', "%{$term}%")
            ->orWhere('expense_number', 'like', "%{$term}%"));
    }
}
