<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Single-use, short-lived administrator pairing code (hash only).
 *
 * @property int $id
 * @property string $code_hash
 * @property string $device_name
 * @property int $created_by
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property string|null $print_device_id
 */
class PrintPairingCode extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
