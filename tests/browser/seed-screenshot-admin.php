<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->environment('production')) {
    throw new RuntimeException('Screenshot users cannot be created in production.');
}

User::query()->updateOrCreate(
    ['email' => getenv('SCREENSHOT_EMAIL') ?: 'screenshots@example.test'],
    [
        'name' => 'Screenshot Admin',
        'password' => getenv('SCREENSHOT_PASSWORD') ?: 'ScreenshotAdmin123!',
        'role' => Role::Admin,
        'permissions' => [],
        'is_active' => true,
    ],
);

echo "Screenshot admin is ready.\n";
