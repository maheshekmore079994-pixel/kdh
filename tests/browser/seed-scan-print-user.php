<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->environment('production')) {
    throw new RuntimeException('Browser-smoke users cannot be created in production.');
}

User::query()->updateOrCreate(
    ['email' => getenv('SCAN_PRINT_EMAIL') ?: 'scan-print-browser@example.test'],
    [
        'name' => 'Scan & Print Browser Smoke',
        'password' => getenv('SCAN_PRINT_PASSWORD') ?: 'BrowserSmoke123!',
        'role' => Role::Operator,
        'permissions' => [Permission::Jobs->value, Permission::Billing->value],
        'is_active' => true,
    ],
);

if (getenv('SCAN_PRINT_TEST_FIXTURES') === 'true' && $app->environment(['local', 'testing'])) {
    $category = ServiceCategory::query()->firstOrCreate(['slug' => 'xerox-printing'], ['name' => 'Xerox & Printing', 'is_active' => true]);
    Service::query()->updateOrCreate(['service_category_id' => $category->id, 'name' => 'Black & white printing'], ['code' => 'KDH-RC-004', 'unit' => 'page', 'default_price' => '5.00', 'is_active' => true]);
    Service::query()->updateOrCreate(['service_category_id' => $category->id, 'name' => 'Colour printing'], ['unit' => 'page', 'default_price' => '10.00', 'is_active' => true]);
    // The browser smoke drives the counter flow (cash + manual UPI); online payment needs real Razorpay test keys.
    app(SettingsService::class)->setMany(['scan_print.counter_payment' => true, 'scan_print.enabled' => true, 'scan_print.upi_id' => 'smoke@example']);
}

echo "Scan & Print browser-smoke operator is ready.\n";
