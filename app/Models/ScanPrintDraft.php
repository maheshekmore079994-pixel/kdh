<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $order_token
 * @property string $path
 * @property string $sha256
 * @property int $pages
 * @property int $copies
 * @property string $colour
 * @property int $unit_paise
 * @property Carbon $expires_at
 * @property Carbon $created_at
 */
class ScanPrintDraft extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['order_token', 'path', 'sha256'];

    /** @return HasMany<ScanPrintPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(ScanPrintPart::class)->orderBy('position');
    }

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'pages' => 'integer', 'copies' => 'integer', 'unit_paise' => 'integer'];
    }
}
