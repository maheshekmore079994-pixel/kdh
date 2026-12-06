<?php

namespace App\Models;

use App\Enums\EnquiryStatus;
use Database\Factories\EnquiryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string|null $service_interest
 * @property string $message
 * @property EnquiryStatus $status
 * @property string|null $notes
 * @property int|null $handled_by
 * @property \DateTimeInterface|null $handled_at
 */
class Enquiry extends Model
{
    /** @use HasFactory<EnquiryFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'phone', 'email', 'service_interest', 'message', 'status', 'ip', 'handled_by', 'handled_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => EnquiryStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
