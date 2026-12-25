<?php

namespace App\Livewire\Configuration;

use App\Exceptions\DomainException;
use App\Http\Controllers\PrintAgentSetupController;
use App\Models\PrintDevice;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Payments\RazorpayGateway;
use App\Services\PrintAgent\PrintAgentService;
use App\Services\ScanPrintPricing;
use App\Services\SettingsService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\Process\Process;
use Throwable;

#[Title('Scan & Print settings')]
class ScanPrint extends Component
{
    public bool $enabled = false;

    public bool $counterPayment = false;

    public string $upiId = '';

    public string $razorpayKeyId = '';

    /** New secret values only; blank keeps the stored secret, "clear" is a separate action. */
    public string $razorpayKeySecret = '';

    public string $razorpayWebhookSecret = '';

    public bool $hasKeySecret = false;

    public bool $hasWebhookSecret = false;

    // Shop printer agent pairing
    public string $newDeviceName = 'Shop PC';

    public ?string $pairingCode = null;

    public ?string $pairingExpires = null;

    public ?string $revokingId = null;

    public string $revokeReason = '';

    public function mount(SettingsService $settings): void
    {
        Gate::authorize('settings');
        $this->enabled = $settings->scanPrintEnabled();
        $this->counterPayment = $settings->scanPrintCounterPayment();
        $this->upiId = $settings->scanPrintUpiId();
        $gateway = $settings->scanPrintGateway();
        $this->razorpayKeyId = $gateway['key_id'];
        $this->hasKeySecret = $gateway['key_secret'] !== '';
        $this->hasWebhookSecret = $gateway['webhook_secret'] !== '';
    }

    public function save(SettingsService $settings, AuditService $audit): void
    {
        Gate::authorize('settings');
        $this->validate([
            'enabled' => ['boolean'],
            'counterPayment' => ['boolean'],
            'upiId' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+$/'],
            'razorpayKeyId' => ['nullable', 'string', 'max:64', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'razorpayKeySecret' => ['nullable', 'string', 'max:128'],
            'razorpayWebhookSecret' => ['nullable', 'string', 'max:128'],
        ], [
            'upiId.regex' => __('Enter the shop UPI ID exactly as shown in the UPI app, e.g. shopname@okaxis.'),
            'razorpayKeyId.regex' => __('The Key ID starts with rzp_test_ or rzp_live_ (Razorpay Dashboard → Account & Settings → API Keys).'),
        ]);

        $old = ['enabled' => $settings->scanPrintEnabled(), 'counter_payment' => $settings->scanPrintCounterPayment(), 'upi_id' => $settings->scanPrintUpiId(), 'razorpay_key_id' => $settings->scanPrintGateway()['key_id']];
        $settings->setMany([
            'scan_print.enabled' => $this->enabled,
            'scan_print.counter_payment' => $this->counterPayment,
            'scan_print.upi_id' => trim($this->upiId),
            'scan_print.razorpay_key_id' => trim($this->razorpayKeyId),
        ]);
        $changedSecrets = [];
        if (trim($this->razorpayKeySecret) !== '') {
            $settings->setSecret('scan_print.razorpay_key_secret', trim($this->razorpayKeySecret));
            $changedSecrets[] = 'key_secret';
        }
        if (trim($this->razorpayWebhookSecret) !== '') {
            $settings->setSecret('scan_print.razorpay_webhook_secret', trim($this->razorpayWebhookSecret));
            $changedSecrets[] = 'webhook_secret';
        }
        // Secrets never reach the audit log; only the fact that they changed.
        $audit->log('settings.scan_print.updated', null, $old, [
            'enabled' => $this->enabled,
            'counter_payment' => $this->counterPayment,
            'upi_id' => trim($this->upiId),
            'razorpay_key_id' => trim($this->razorpayKeyId),
            'secrets_changed' => $changedSecrets,
        ]);

        $this->reset(['razorpayKeySecret', 'razorpayWebhookSecret']);
        $gateway = $settings->scanPrintGateway();
        $this->hasKeySecret = $gateway['key_secret'] !== '';
        $this->hasWebhookSecret = $gateway['webhook_secret'] !== '';

        Flux::toast(variant: 'success', text: __('Scan & Print settings saved.'));
    }

    public function clearGateway(SettingsService $settings, AuditService $audit): void
    {
        Gate::authorize('settings');
        $settings->setMany(['scan_print.razorpay_key_id' => '', 'scan_print.razorpay_key_secret' => '', 'scan_print.razorpay_webhook_secret' => '']);
        $audit->log('settings.scan_print.updated', null, ['razorpay_key_id' => $this->razorpayKeyId], ['razorpay_key_id' => '', 'secrets_changed' => ['key_secret', 'webhook_secret']]);
        $this->reset(['razorpayKeyId', 'razorpayKeySecret', 'razorpayWebhookSecret']);
        $this->hasKeySecret = $this->hasWebhookSecret = false;
        Flux::toast(variant: 'success', text: __('Razorpay keys removed. Online payment is off.'));
    }

    public function testGateway(RazorpayGateway $gateway): void
    {
        Gate::authorize('settings');

        try {
            $gateway->testCredentials();
            Flux::toast(variant: 'success', text: __('Razorpay accepted the keys (:mode mode).', ['mode' => $gateway->mode()]));
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    public function pairDevice(PrintAgentService $agent): void
    {
        Gate::authorize('settings');
        $this->validate(['newDeviceName' => ['required', 'string', 'min:2', 'max:60']], [], ['newDeviceName' => __('PC name')]);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $issued = $agent->issuePairingCode($user, trim($this->newDeviceName));
        // Shown once; only the hash is stored.
        $this->pairingCode = $issued['code'];
        $this->pairingExpires = $issued['expires_at']->format('h:i A');
    }

    public function toggleAutomatic(string $id, PrintAgentService $agent): void
    {
        Gate::authorize('settings');
        $device = PrintDevice::query()->findOrFail($id);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            $agent->setAutomatic($device, ! $device->automatic_enabled, $user);
            Flux::toast(variant: 'success', text: $device->automatic_enabled
                ? __('Automatic printing is ON for :name. Paid uploads print by themselves.', ['name' => $device->name])
                : __('Automatic printing is OFF for :name. Orders wait for manual printing.', ['name' => $device->name]));
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    public function startRevoke(string $id): void
    {
        Gate::authorize('settings');
        $this->revokingId = PrintDevice::query()->findOrFail($id)->id;
        $this->revokeReason = '';
        $this->resetValidation();
        Flux::modal('revoke-device')->show();
    }

    public function confirmRevoke(PrintAgentService $agent): void
    {
        Gate::authorize('settings');
        $this->validate(['revokeReason' => ['required', 'string', 'min:3', 'max:200']], [], ['revokeReason' => __('reason')]);
        $device = PrintDevice::query()->findOrFail((string) $this->revokingId);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $agent->revoke($device, $user, trim($this->revokeReason));
        Flux::modal('revoke-device')->close();
        $this->reset(['revokingId', 'revokeReason']);
        Flux::toast(variant: 'success', text: __('Device revoked. It can no longer print or download anything; pair the PC again if needed.'));
    }

    public function pairingCommand(): ?string
    {
        if ($this->pairingCode === null) {
            return null;
        }

        return sprintf("\$env:KDH_PAIRING_CODE = '%s'; irm %s | iex", $this->pairingCode, route('scan-print.agent.setup'));
    }

    public function render(ScanPrintPricing $pricing, SettingsService $settings, PrintAgentService $agent): View
    {
        $gateway = $settings->scanPrintGateway();

        return view('livewire.configuration.scan-print', [
            'rates' => $pricing->rates(),
            'mode' => $gateway['mode'],
            'onlineReady' => $gateway['key_id'] !== '' && $gateway['key_secret'] !== '',
            'webhookUrl' => route('scan-print.webhooks.razorpay'),
            'devices' => $agent->devices(),
            'package' => PrintAgentSetupController::packageInfo(),
            'pairingCommand' => $this->pairingCommand(),
            'offlineAfter' => (int) config('print-agent.offline_after_seconds'),
            'tools' => [
                'pdfinfo' => $this->toolAvailable((string) config('scan-print.pdfinfo')),
                'pdftoppm' => $this->toolAvailable((string) config('scan-print.pdftoppm')),
            ],
        ]);
    }

    private function toolAvailable(string $binary): bool
    {
        try {
            $process = new Process([$binary, '-v']);
            $process->setTimeout(3);
            $process->run();

            return $process->getExitCode() !== 127 && ($process->isSuccessful() || str_contains($process->getErrorOutput().$process->getOutput(), 'version'));
        } catch (Throwable) {
            return false;
        }
    }
}
