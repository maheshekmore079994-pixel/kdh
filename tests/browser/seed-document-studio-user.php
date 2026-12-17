<?php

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
    ['email' => getenv('DOCUMENT_STUDIO_EMAIL') ?: 'browser@example.test'],
    [
        'name' => 'Document Studio Browser Smoke',
        'password' => getenv('DOCUMENT_STUDIO_PASSWORD') ?: 'BrowserSmoke123!',
        'role' => Role::Operator,
        'permissions' => [],
        'is_active' => true,
    ],
);

echo "Document Studio browser-smoke operator is ready.\n";
