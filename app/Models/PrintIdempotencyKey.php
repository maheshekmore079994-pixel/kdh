<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stored outcome of a mutating device request, keyed by device + endpoint + Idempotency-Key.
 *
 * @property int $id
 * @property string $print_device_id
 * @property string $endpoint
 * @property string $key
 * @property string $body_hash
 * @property int $status
 * @property string|null $response
 */
class PrintIdempotencyKey extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => 'integer', 'created_at' => 'datetime'];
    }
}
