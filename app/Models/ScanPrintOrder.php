<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_token
 * @property string|null $guest_reference
 * @property string|null $pickup_name
 * @property string|null $path
 * @property string|null $mime
 * @property int $pages
 * @property int $first_page
 * @property int $last_page
 * @property int $copies
 * @property string $colour
 * @property int $unit_paise
 * @property int $amount_paise
 * @property string $payment_method
 * @property string $payment_status
 * @property string $print_status
 * @property string|null $payment_reference
 * @property int $print_attempts
 * @property int|null $printing_by
 * @property Carbon $expires_at
 * @property Carbon|null $purged_at
 * @property int|null $invoice_id
 * @property-read Invoice|null $invoice
 * @property-read Collection<int, ScanPrintPart> $parts
 */
class ScanPrintOrder extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['public_token', 'path', 'payment_reference', 'guest_reference', 'pickup_name'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'purged_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function available(): bool
    {
        return $this->path !== null && $this->expires_at->isFuture() && $this->purged_at === null;
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return HasMany<ScanPrintPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(ScanPrintPart::class)->orderBy('position');
    }
}
