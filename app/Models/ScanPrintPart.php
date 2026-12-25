<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int|null $scan_print_order_id
 * @property int $position
 * @property string $artifact_id
 * @property int $byte_length
 * @property string $orientation
 * @property string|null $path
 * @property string|null $sha256
 * @property int $pages
 * @property int $copies
 * @property string $colour
 * @property int $unit_paise
 * @property string $print_status
 * @property int $print_attempts
 * @property int|null $printing_by
 * @property string|null $print_attempt_id
 * @property-read ScanPrintOrder|null $order
 * @property-read PrintAttempt|null $activeAttempt
 * @property-read PrintAttempt|null $latestAttempt
 */
class ScanPrintPart extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['path', 'sha256'];

    protected function casts(): array
    {
        return ['pages' => 'integer', 'copies' => 'integer', 'unit_paise' => 'integer', 'position' => 'integer', 'byte_length' => 'integer'];
    }

    /** @return BelongsTo<ScanPrintOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ScanPrintOrder::class, 'scan_print_order_id');
    }

    /** The automatic print attempt currently holding this document, if any. */
    /** @return BelongsTo<PrintAttempt, $this> */
    public function activeAttempt(): BelongsTo
    {
        return $this->belongsTo(PrintAttempt::class, 'print_attempt_id');
    }

    /** @return HasMany<PrintAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PrintAttempt::class, 'scan_print_part_id');
    }

    /** @return HasOne<PrintAttempt, $this> */
    public function latestAttempt(): HasOne
    {
        return $this->hasOne(PrintAttempt::class, 'scan_print_part_id')->latestOfMany('claimed_at');
    }

    /** Finalized A4 artifact present: the shop printer agent can print this document. */
    public function automatable(): bool
    {
        return $this->path !== null && $this->sha256 !== null;
    }
}
