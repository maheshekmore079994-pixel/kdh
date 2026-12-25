<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only trail of what the device, the server and operators recorded for an attempt.
 *
 * @property int $id
 * @property string $print_attempt_id
 * @property string $state
 * @property string|null $reason
 * @property array<string, mixed>|null $evidence
 * @property string $source
 */
class PrintAttemptEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'created_at' => 'datetime'];
    }
}
