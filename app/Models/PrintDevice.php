<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A shop PC running the KDH Print Agent. Identified by an opaque bearer secret (stored hashed).
 *
 * @property string $id
 * @property string $name
 * @property string $token_hash
 * @property bool $automatic_enabled
 * @property string|null $agent_version
 * @property Carbon|null $last_heartbeat_at
 * @property string|null $last_local_state
 * @property list<string>|null $last_ready_modes
 * @property int|null $enrolled_by
 * @property Carbon $enrolled_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revoke_reason
 */
class PrintDevice extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'automatic_enabled' => 'boolean',
            'last_heartbeat_at' => 'datetime',
            'last_ready_modes' => 'array',
            'enrolled_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return HasMany<PrintAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PrintAttempt::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isOnline(): bool
    {
        return ! $this->isRevoked() && $this->last_heartbeat_at !== null
            && $this->last_heartbeat_at->gt(now()->subSeconds((int) config('print-agent.offline_after_seconds')));
    }

    /** @return list<string> */
    public function readyModes(): array
    {
        return array_values(array_filter((array) ($this->last_ready_modes ?? []), 'is_string'));
    }
}
