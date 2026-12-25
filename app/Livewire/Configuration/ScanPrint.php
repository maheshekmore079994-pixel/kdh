<?php

namespace App\Livewire\Configuration;

use App\Exceptions\DomainException;
use App\Services\AuditService;
use App\Services\Payments\RazorpayGateway;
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

    public function render(ScanPrintPricing $pricing, SettingsService $settings): View
    {
        $gateway = $settings->scanPrintGateway();

        return view('livewire.configuration.scan-print', [
            'rates' => $pricing->rates(),
            'mode' => $gateway['mode'],
            'onlineReady' => $gateway['key_id'] !== '' && $gateway['key_secret'] !== '',
            'webhookUrl' => route('scan-print.webhooks.razorpay'),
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
