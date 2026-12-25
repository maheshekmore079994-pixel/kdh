<?php

namespace App\Livewire\ScanPrint;

use App\Exceptions\DomainException;
use App\Models\PrintAttempt;
use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Models\User;
use App\Services\PrintAgent\PrintAgentService;
use App\Services\ScanPrintPricing;
use App\Services\ScanPrintWorkflow;
use App\Services\SettingsService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Operator queue for customer uploads. Polls for new orders, confirms money received (billing permission),
 * claims a print, and records completion. All state changes go through ScanPrintWorkflow.
 */
#[Title('Scan & Print')]
class Queue extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'active';

    #[Url]
    public string $search = '';

    public ?int $payingId = null;

    public string $reference = '';

    public ?int $previewId = null;

    public int $previewPage = 1;

    public function mount(): void
    {
        Gate::authorize('jobs');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['active', 'to_print', 'done', 'all'], true) ? $tab : 'active';
        $this->resetPage();
    }

    public function startPay(int $id): void
    {
        Gate::authorize('billing');
        $order = ScanPrintOrder::query()->findOrFail($id);
        $this->payingId = $order->id;
        $this->reference = '';
        $this->resetValidation();

        if ($order->payment_method === 'upi') {
            Flux::modal('scan-print-pay')->show();
        } else {
            $this->confirmPay();
        }
    }

    public function confirmPay(): void
    {
        Gate::authorize('billing');
        $order = ScanPrintOrder::query()->findOrFail($this->payingId);

        if ($order->payment_method === 'upi') {
            $this->validate(['reference' => ['required', 'string', 'min:6', 'max:100']], [], ['reference' => __('UPI reference')]);
        }

        if ($this->run($order, 'pay', $order->payment_method === 'upi' ? $this->reference : null)) {
            Flux::modal('scan-print-pay')->close();
            $this->reset(['payingId', 'reference']);
            Flux::toast(variant: 'success', text: __('Payment recorded and billed. The order can be printed now.'));
        }
    }

    public ?int $refundingId = null;

    public string $refundReason = '';

    /** Ask Razorpay whether an online order was paid (closed browser, lost webhook). */
    public function check(int $id): void
    {
        Gate::authorize('jobs');
        $order = ScanPrintOrder::query()->findOrFail($id);

        try {
            $paid = app(ScanPrintWorkflow::class)->reconcileOnline($order);
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: $paid ? 'success' : 'warning', text: $paid ? __('Payment received and billed. The order can be printed now.') : __('No payment found at Razorpay yet.'));
    }

    public function startRefund(int $id): void
    {
        Gate::authorize('billing');
        $this->refundingId = ScanPrintOrder::query()->findOrFail($id)->id;
        $this->refundReason = '';
        $this->resetValidation();
        Flux::modal('scan-print-refund')->show();
    }

    public function confirmRefund(): void
    {
        Gate::authorize('billing');
        $order = ScanPrintOrder::query()->findOrFail($this->refundingId);
        $this->validate(['refundReason' => ['required', 'string', 'min:5', 'max:200']], [], ['refundReason' => __('reason')]);

        try {
            app(ScanPrintWorkflow::class)->refundOnline($order, auth()->user(), $this->refundReason);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: collect($e->errors())->flatten()->first() ?? __('Refund failed.'));

            return;
        }

        Flux::modal('scan-print-refund')->close();
        $this->reset(['refundingId', 'refundReason']);
        Flux::toast(variant: 'success', text: __('Refund issued and the bill reversed.'));
    }

    public function act(int $id, string $action, ?int $partId = null): void
    {
        Gate::authorize('jobs');
        if (! in_array($action, ['start', 'complete', 'fail', 'cancel'], true)) {
            return;
        }
        $order = ScanPrintOrder::query()->findOrFail($id);

        if ($this->run($order, $action, null, $partId)) {
            Flux::toast(variant: 'success', text: match ($action) {
                'start' => __('Print claimed. Open the file and print it.'),
                'complete' => __('Marked as printed. Hand it over against the order number.'),
                'fail' => __('Marked as failed. Retry when the printer is ready.'),
                default => __('Order cancelled.'),
            });
        }
    }

    public ?int $previewPartId = null;

    /** Operator settles an automatic print attempt after looking at the printer: 'completed' or 'retry'. */
    public function resolveAttempt(string $attemptId, string $resolution, PrintAgentService $agent): void
    {
        Gate::authorize('jobs');
        if (! in_array($resolution, ['completed', 'retry'], true)) {
            return;
        }
        $attempt = PrintAttempt::query()->findOrFail($attemptId);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            $agent->resolve($attempt, $user, $resolution);
            Flux::toast(variant: 'success', text: $resolution === 'completed'
                ? __('Marked as printed. Hand it over against the order number.')
                : __('The document goes back to the shop printer for a fresh attempt.'));
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    /** Send a document whose automatic print failed back to the shop printer (no new payment). */
    public function requeue(int $partId, PrintAgentService $agent): void
    {
        Gate::authorize('jobs');
        $part = ScanPrintPart::query()->findOrFail($partId);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            $agent->requeue($part, $user);
            Flux::toast(variant: 'success', text: __('Queued for the shop printer again.'));
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    public function preview(int $id, ?int $partId = null): void
    {
        $order = ScanPrintOrder::query()->findOrFail($id);
        $this->previewId = $order->id;
        $this->previewPartId = $order->colour === 'mixed' ? ($partId ?? $order->parts()->value('id')) : null;
        $this->previewPage = $this->previewPartId ? 1 : $order->first_page;
        Flux::modal('scan-print-preview')->show();
    }

    public function previewStep(int $delta): void
    {
        [$first, $last] = $this->previewRange();
        $this->previewPage = max($first, min($last, $this->previewPage + $delta));
    }

    /** @return array{0: int, 1: int} */
    private function previewRange(): array
    {
        $order = ScanPrintOrder::query()->findOrFail($this->previewId);
        if ($this->previewPartId) {
            $part = $order->parts()->findOrFail($this->previewPartId);

            return [1, $part->pages];
        }

        return [$order->first_page, $order->last_page];
    }

    private function run(ScanPrintOrder $order, string $action, ?string $reference = null, ?int $partId = null): bool
    {
        try {
            app(ScanPrintWorkflow::class)->transition($order, auth()->user(), $action, $reference, $partId);

            return true;
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? __('Order could not be updated.');
            if ($action === 'pay' && isset($e->errors()['reference'])) {
                $this->addError('reference', $message);
            } else {
                Flux::toast(variant: 'danger', text: $message);
            }
        } catch (UniqueConstraintViolationException) {
            $this->addError('reference', __('That transaction reference is already recorded.'));
        }

        return false;
    }

    public function render(SettingsService $settings, ScanPrintPricing $pricing, PrintAgentService $agent): View
    {
        $query = ScanPrintOrder::query()->with(['invoice', 'parts.activeAttempt', 'parts.latestAttempt'])
            ->when($this->tab === 'active', fn ($q) => $q->whereNull('purged_at')->where('expires_at', '>', now())->whereIn('print_status', ['queued', 'failed', 'printing']))
            ->when($this->tab === 'to_print', fn ($q) => $q->whereNull('purged_at')->where('expires_at', '>', now())->where('payment_status', 'paid')->whereIn('print_status', ['queued', 'failed', 'printing']))
            ->when($this->tab === 'done', fn ($q) => $q->where('print_status', 'completed'))
            ->when(trim($this->search) !== '', function ($q) {
                $term = trim($this->search);
                $q->where(fn ($w) => $w->where('id', (int) ltrim($term, '#'))
                    ->orWhere('pickup_name', 'like', "%{$term}%")
                    ->orWhere('guest_reference', 'like', "%{$term}%")
                    ->orWhere('payment_reference', 'like', "%{$term}%"));
            })
            ->orderByRaw("CASE WHEN print_status = 'printing' THEN 0 WHEN payment_status = 'paid' AND print_status IN ('queued','failed') THEN 1 WHEN print_status = 'queued' THEN 2 ELSE 3 END")
            ->latest('id');

        $preview = $this->previewId ? ScanPrintOrder::query()->find($this->previewId) : null;

        return view('livewire.scan-print.queue', [
            'orders' => $query->paginate(20),
            'enabled' => $settings->scanPrintEnabled(),
            'upiAvailable' => $settings->scanPrintUpiAvailable(),
            'rates' => $pricing->rates(),
            'devices' => $agent->devices()->filter(fn ($d) => ! $d->isRevoked())->values(),
            'automatic' => $agent->automaticAvailable(),
            'preview' => $preview && $preview->available() ? $preview : null,
            'previewRange' => $preview && $preview->available() ? $this->previewRange() : [1, 1],
            'counts' => [
                'active' => ScanPrintOrder::query()->whereNull('purged_at')->where('expires_at', '>', now())->whereIn('print_status', ['queued', 'failed', 'printing'])->count(),
                'to_print' => ScanPrintOrder::query()->whereNull('purged_at')->where('expires_at', '>', now())->where('payment_status', 'paid')->whereIn('print_status', ['queued', 'failed', 'printing'])->count(),
            ],
        ]);
    }
}
