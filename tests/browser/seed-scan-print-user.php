<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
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

echo "Scan & Print browser-smoke operator is ready.\n";
