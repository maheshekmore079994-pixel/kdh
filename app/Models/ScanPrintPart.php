<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property bool $agent_ready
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
 */
class ScanPrintPart extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['path', 'sha256'];

    protected function casts(): array
    {
        return ['agent_ready' => 'boolean', 'pages' => 'integer', 'copies' => 'integer', 'unit_paise' => 'integer', 'position' => 'integer', 'byte_length' => 'integer'];
    }
}
