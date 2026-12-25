<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One automatic print attempt of one artifact (scan_print_parts row) by one device.
 *
 * @property string $id
 * @property string $print_device_id
 * @property int $scan_print_order_id
 * @property int $scan_print_part_id
 * @property string $artifact_id
 * @property string $state
 * @property string|null $reason
 * @property Carbon $claimed_at
 * @property Carbon|null $authorized_at
 * @property Carbon|null $start_before
 * @property Carbon|null $reported_at
 * @property int|null $spooler_job_id
 * @property int|null $spooler_status
 * @property int|null $engine_exit_code
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_note
 * @property-read PrintDevice $device
 * @property-read ScanPrintPart $part
 * @property-read ScanPrintOrder $order
 */
class PrintAttempt extends Model
{
    use HasUuids;

    public const CLAIMED = 'claimed';

    public const AUTHORIZED = 'submission_authorized';

    public const SPOOL_SUBMITTED = 'spool_submitted';

    public const PRINTED = 'spooler_reported_printed';

    public const FAILED = 'failed_before_submission';

    public const AMBIGUOUS = 'ambiguous';

    public const RESOLVED_COMPLETED = 'operator_resolved_completed';

    public const RESOLVED_RETRY = 'operator_resolved_retry';

    public const TERMINAL = [self::PRINTED, self::FAILED, self::RESOLVED_COMPLETED, self::RESOLVED_RETRY];

    /** States in which the device may still download the artifact. */
    public const DOWNLOADABLE = [self::CLAIMED, self::AUTHORIZED];

    /** States an operator may settle by hand (printer inspected). */
    public const OPERATOR_RESOLVABLE = [self::AUTHORIZED, self::SPOOL_SUBMITTED, self::AMBIGUOUS];

    public const FAILURE_REASONS = ['printer_not_ready', 'mapping_invalid', 'digest_mismatch', 'expired_without_invocation', 'download_failed', 'engine_unavailable', 'authorization_not_granted', 'no_invocation_proven'];

    public const AMBIGUOUS_REASONS = ['crash_after_marker', 'engine_timeout', 'engine_error_after_invocation', 'spooler_job_unattributed', 'spooler_job_disappeared', 'printer_error', 'authorization_uncertain', 'other_uncertain'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'authorized_at' => 'datetime',
            'start_before' => 'datetime',
            'reported_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PrintDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(PrintDevice::class, 'print_device_id');
    }

    /** @return BelongsTo<ScanPrintPart, $this> */
    public function part(): BelongsTo
    {
        return $this->belongsTo(ScanPrintPart::class, 'scan_print_part_id');
    }

    /** @return BelongsTo<ScanPrintOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ScanPrintOrder::class, 'scan_print_order_id');
    }

    /** @return HasMany<PrintAttemptEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PrintAttemptEvent::class)->orderBy('id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->state, self::TERMINAL, true);
    }

    /** Human label for the operator queue. */
    public function label(): string
    {
        return match ($this->state) {
            self::CLAIMED => __('Sent to the shop printer'),
            self::AUTHORIZED => __('Printing automatically…'),
            self::SPOOL_SUBMITTED => __('In the printer queue'),
            self::PRINTED => __('Printer reports printed'),
            self::FAILED => __('Automatic print did not start'),
            self::AMBIGUOUS => __('Outcome unknown · check the printer'),
            self::RESOLVED_COMPLETED => __('Confirmed printed by operator'),
            self::RESOLVED_RETRY => __('Retry authorised by operator'),
            default => $this->state,
        };
    }

    public function reasonLabel(): ?string
    {
        if ($this->reason === null) {
            return null;
        }
        $text = match ($this->reason) {
            'printer_not_ready' => 'printer not ready (offline, paper, toner or door)',
            'mapping_invalid' => 'printer mapping changed on the shop PC; re-approve it in the agent',
            'digest_mismatch' => 'downloaded file did not match',
            'expired_without_invocation' => 'authorisation expired before printing',
            'download_failed' => 'download failed',
            'engine_unavailable' => 'print engine (SumatraPDF) unavailable on the shop PC',
            'authorization_not_granted' => 'server refused the print authorisation',
            'no_invocation_proven' => 'agent closed the attempt without printing',
            'crash_after_marker' => 'agent restarted while printing',
            'engine_timeout' => 'print engine timed out',
            'engine_error_after_invocation' => 'print engine reported an error',
            'spooler_job_unattributed' => 'no matching job seen in the Windows print queue',
            'spooler_job_disappeared' => 'job left the print queue without a printed signal',
            'printer_error' => 'printer reported an error on the job',
            'authorization_uncertain' => 'agent lost track of an authorised print',
            default => str_replace('_', ' ', $this->reason),
        };
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }
}
