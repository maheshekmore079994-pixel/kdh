<?php

namespace App\Services;

use App\Models\ScanPrintOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ScanPrintWorkflow
{
    public function transition(ScanPrintOrder $order, User $operator, string $action, ?string $reference = null): void
    {
        DB::transaction(function () use ($order, $operator, $action, $reference): void {
            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);
            $state = $locked->print_status;
            $changes = match ($action) {
                'pay' => $locked->available() && $state === 'queued' && $locked->payment_status === 'pending'
                    ? $this->payment($locked, $operator, $reference) : null,
                'start' => $locked->available() && in_array($state, ['queued', 'failed'], true) && $locked->payment_status === 'paid'
                    && Storage::disk('private')->exists((string) $locked->path)
                    ? ['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $locked->print_attempts + 1] : null,
                'complete', 'fail' => $state === 'printing' && $locked->printing_by === $operator->id
                    ? ['print_status' => $action === 'complete' ? 'completed' : 'failed'] : null,
                'cancel' => in_array($state, ['queued', 'failed'], true) && $locked->payment_status === 'pending'
                    ? ['print_status' => 'cancelled'] : null,
                default => null,
            };

            if ($changes === null) {
                throw ValidationException::withMessages(['order' => 'This action is no longer available for the order. Refresh and check its status.']);
            }

            $locked->update($changes);
            app(AuditService::class)->log('scan-print.'.$action, $locked, [], [
                'payment_status' => $locked->payment_status,
                'print_status' => $locked->print_status,
                'print_attempts' => $locked->print_attempts,
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function payment(ScanPrintOrder $order, User $operator, ?string $reference): array
    {
        $reference = $order->payment_method === 'upi' ? strtoupper(trim((string) $reference)) : null;

        if ($order->payment_method === 'upi' && (! preg_match('/^[A-Z0-9-]{6,100}$/D', (string) $reference)
            || ScanPrintOrder::query()->where('payment_reference', $reference)->exists())) {
            throw ValidationException::withMessages(['reference' => 'Enter a unique verified UPI transaction reference.']);
        }

        return [
            'payment_status' => 'paid',
            'paid_by' => $operator->id,
            'paid_at' => now(),
            'payment_reference' => $reference,
        ];
    }
}
