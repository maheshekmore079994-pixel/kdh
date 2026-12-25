<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SettingsService
{
    private const CACHE_KEY = 'kdh.settings.all';

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    /**
     * Default values for every known key. Business facts that are unknown stay blank on purpose.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array
    {
        return [
            'business' => [
                'name' => 'KHADAVLI DIGITAL HUB',
                'tagline' => 'Printing & Online Services',
                'email' => 'khadavlidigitalhub@gmail.com',
                'phone' => '8055000414',
                'whatsapp' => '8055000414',
                'address' => '',
                'city' => '',
                'state' => '',
                'pincode' => '',
                'gstin' => '',
                'map_url' => '',
                'opening_hours' => '',
                'logo_path' => 'images/brand/kdh-mark.png',
            ],
            'invoice' => [
                'prefix' => 'INV',
                'job_prefix' => 'JOB',
                'payment_prefix' => 'RCT',
                'purchase_prefix' => 'PUR',
                'expense_prefix' => 'EXP',
                'footer_note' => 'Thank you for your business.',
                'terms' => '',
                'show_logo' => true,
                'receipt_width' => '80mm',
                'default_print' => 'receipt',
            ],
            'tax' => [
                'enabled' => false,
                'label' => 'GST',
                'rate' => null,
            ],
            'website' => [
                'enabled' => true,
                'hero_title' => '',
                'hero_subtitle' => '',
                'about' => '',
                'meta_description' => '',
                'show_opening_hours' => true,
                'show_map' => true,
                'show_prices' => false,
                'privacy_policy' => '',
                'terms' => '',
            ],
            'documents' => [
                'max_size_mb' => 10,
                'retention_days' => 0,
            ],
            'app' => [
                'low_stock_dashboard_limit' => 5,
            ],
            'scan_print' => [
                'enabled' => null,
                'upi_id' => '',
                'counter_payment' => false,
                'razorpay_key_id' => '',
                'razorpay_key_secret' => '',
                'razorpay_webhook_secret' => '',
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $this->loaded = Cache::rememberForever(self::CACHE_KEY, function () {
            $stored = [];
            foreach (Setting::query()->get(['key', 'value']) as $row) {
                $stored[$row->key] = $this->decode($row->value);
            }

            $flatDefaults = $this->flatDefaults();

            return array_replace($flatDefaults, array_intersect_key($stored, $flatDefaults) + $stored);
        });

        return $this->loaded;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** @return array<string, mixed> */
    public function group(string $group): array
    {
        $prefix = $group.'.';
        $out = [];
        foreach ($this->all() as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $out[substr($key, strlen($prefix))] = $value;
            }
        }

        return $out;
    }

    public function set(string $key, mixed $value): void
    {
        [$group] = explode('.', $key, 2) + [null];

        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['group' => $group ?? 'app', 'value' => $this->encode($value)],
        );

        $this->flush();
    }

    /** @param array<string, mixed> $values keyed by full key (group.key) */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            [$group] = explode('.', $key, 2) + [null];
            Setting::query()->updateOrCreate(
                ['key' => $key],
                ['group' => $group ?? 'app', 'value' => $this->encode($value)],
            );
        }

        $this->flush();
    }

    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** Admin switch wins; the SCAN_PRINT_ENABLED env value is only the fallback until the owner decides in Settings. */
    public function scanPrintEnabled(): bool
    {
        $value = $this->get('scan_print.enabled');

        return $value === null || $value === '' ? (bool) config('scan-print.enabled') : (bool) $value;
    }

    public function scanPrintUpiId(): string
    {
        $value = trim((string) $this->get('scan_print.upi_id', ''));

        return $value !== '' ? $value : trim((string) config('scan-print.upi_id'));
    }

    /** Manual UPI (customer pays the shop UPI ID, operator verifies) is a counter payment option. */
    public function scanPrintUpiAvailable(): bool
    {
        return $this->scanPrintCounterPayment() && preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+$/D', $this->scanPrintUpiId()) === 1;
    }

    /** Whether customers may choose to pay at the counter (cash, or UPI verified by the operator). Off by default. */
    public function scanPrintCounterPayment(): bool
    {
        return (bool) $this->get('scan_print.counter_payment', false);
    }

    /**
     * Razorpay credentials. Secrets are stored encrypted; a value that fails to decrypt (APP_KEY rotated) is
     * treated as missing rather than crashing the public page.
     *
     * @return array{key_id: string, key_secret: string, webhook_secret: string, mode: string}
     */
    public function scanPrintGateway(): array
    {
        $keyId = trim((string) $this->get('scan_print.razorpay_key_id', ''));

        return [
            'key_id' => $keyId,
            'key_secret' => $this->secret('scan_print.razorpay_key_secret'),
            'webhook_secret' => $this->secret('scan_print.razorpay_webhook_secret'),
            'mode' => str_starts_with($keyId, 'rzp_live_') ? 'live' : (str_starts_with($keyId, 'rzp_test_') ? 'test' : ''),
        ];
    }

    public function scanPrintOnlineAvailable(): bool
    {
        $gateway = $this->scanPrintGateway();

        return $gateway['key_id'] !== '' && $gateway['key_secret'] !== '';
    }

    /**
     * Payment choices offered to customers, in display order. Online first when configured; counter options
     * only when the owner switched them on.
     *
     * @return list<string>
     */
    public function scanPrintPaymentOptions(): array
    {
        $options = [];
        if ($this->scanPrintOnlineAvailable()) {
            $options[] = 'online';
        }
        if ($this->scanPrintCounterPayment()) {
            $options[] = 'cash';
            if ($this->scanPrintUpiAvailable()) {
                $options[] = 'upi';
            }
        }

        return $options;
    }

    /** Store a secret encrypted; an empty value clears it. */
    public function setSecret(string $key, string $value): void
    {
        $this->set($key, $value === '' ? '' : Crypt::encryptString($value));
    }

    private function secret(string $key): string
    {
        $stored = (string) $this->get($key, '');
        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    public function taxEnabled(): bool
    {
        return (bool) $this->get('tax.enabled', false) && $this->get('tax.rate') !== null && $this->get('tax.rate') !== '';
    }

    /** @return array<string, mixed> */
    private function flatDefaults(): array
    {
        $flat = [];
        foreach (self::defaults() as $group => $keys) {
            foreach ($keys as $key => $value) {
                $flat["{$group}.{$key}"] = $value;
            }
        }

        return $flat;
    }

    private function encode(mixed $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function decode(?string $value): mixed
    {
        if ($value === null) {
            return null;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
