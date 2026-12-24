<?php

namespace App\Livewire\Configuration;

use App\Services\AuditService;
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

    public string $upiId = '';

    public function mount(SettingsService $settings): void
    {
        Gate::authorize('settings');
        $this->enabled = $settings->scanPrintEnabled();
        $this->upiId = $settings->scanPrintUpiId();
    }

    public function save(SettingsService $settings, AuditService $audit): void
    {
        Gate::authorize('settings');
        $this->validate([
            'enabled' => ['boolean'],
            'upiId' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+$/'],
        ], ['upiId.regex' => __('Enter the shop UPI ID exactly as shown in the UPI app, e.g. shopname@okaxis.')]);

        $old = ['enabled' => $settings->scanPrintEnabled(), 'upi_id' => $settings->scanPrintUpiId()];
        $settings->setMany(['scan_print.enabled' => $this->enabled, 'scan_print.upi_id' => trim($this->upiId)]);
        $audit->log('settings.scan_print.updated', null, $old, ['enabled' => $this->enabled, 'upi_id' => trim($this->upiId)]);

        Flux::toast(variant: 'success', text: __('Scan & Print settings saved.'));
    }

    public function render(ScanPrintPricing $pricing): View
    {
        return view('livewire.configuration.scan-print', [
            'rates' => $pricing->rates(),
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
