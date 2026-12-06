<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string $prefix
 * @property int $padding
 * @property int $next_number
 * @property bool $reset_yearly
 * @property int|null $year
 */
class NumberSequence extends Model
{
    protected $fillable = ['key', 'prefix', 'padding', 'next_number', 'reset_yearly', 'year'];

    protected function casts(): array
    {
        return [
            'padding' => 'integer',
            'next_number' => 'integer',
            'reset_yearly' => 'boolean',
            'year' => 'integer',
        ];
    }
}
