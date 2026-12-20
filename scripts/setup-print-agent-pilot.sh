#!/usr/bin/env bash
# Fresh, isolated, synthetic-data HTTPS shop pilot. Never run in the production checkout.
set -euo pipefail
umask 027

ROOT="/var/www/kdh-print-pilot"
HOST="kdh-pilot.trimoragroup.com"
if [[ "$(id -u)" == 0 || "$(pwd -P)" != "$ROOT" || -e .env || -e database/database.sqlite ]]; then
  echo "Use a fresh clone at $ROOT; refusing to modify an existing environment." >&2
  exit 1
fi
for cmd in php8.4 composer npm pdfinfo pdftoppm pdftocairo; do
  command -v "$cmd" >/dev/null || { echo "Missing prerequisite: $cmd" >&2; exit 1; }
done
php8.4 -r 'exit(extension_loaded("pdo_sqlite") && extension_loaded("bcmath") ? 0 : 1);' || {
  echo "PHP 8.4 needs pdo_sqlite and bcmath." >&2; exit 1;
}
# Ignore exported production application configuration, including database and storage paths.
clean() { env -i HOME="$HOME" PATH="$PATH" TERM="${TERM:-dumb}" LANG=C.UTF-8 "$@"; }
cp .env.example .env
sed -i '/^APP_ENV=/d; /^SESSION_SECURE_COOKIE=/d; /^APP_DEBUG=/d; /^APP_URL=/d; /^SERVER_PORT=/d; /^PRINT_AGENT_API_ENABLED=/d; /^PRINT_AGENT_PREPARE_ARTIFACTS=/d; /^PRINT_AGENT_AUTO_RELEASE=/d; /^SCAN_PRINT_ENABLED=/d; /^SCAN_PRINT_UPI_ID=/d' .env
cat >> .env <<EOF
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://$HOST
SESSION_SECURE_COOKIE=true
SERVER_PORT=8787
DB_DATABASE="$ROOT/database/database.sqlite"
SCAN_PRINT_ENABLED=true
SCAN_PRINT_UPI_ID=
PRINT_AGENT_API_ENABLED=true
PRINT_AGENT_PREPARE_ARTIFACTS=true
PRINT_AGENT_AUTO_RELEASE=true
EOF
touch database/database.sqlite
clean php8.4 "$(command -v composer)" install --no-dev --prefer-dist --optimize-autoloader
clean php8.4 artisan key:generate
clean php8.4 -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment("staging") || config("database.default") !== "sqlite" || config("database.connections.sqlite.database") !== getcwd()."/database/database.sqlite" || config("app.url") !== "https://kdh-pilot.trimoragroup.com") {
    fwrite(STDERR, "Unsafe pilot configuration\n"); exit(1);
}'
clean php8.4 artisan kdh:install
clean php8.4 -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$category = App\Models\ServiceCategory::query()->where("slug", "xerox-printing")->sole();
foreach (["Black & white printing" => "5.00", "Colour printing" => "10.00"] as $name => $price) {
    $service = $category->services()->where("name", $name)->sole();
    $service->update(["unit" => "page", "default_price" => $price, "is_active" => true]);
}
$rates = $app->make(App\Services\ScanPrintPricing::class)->rates();
if ($rates !== ["bw" => 500, "colour" => 1000]) { fwrite(STDERR, "Pilot rates missing\n"); exit(1); }
echo "Pilot rates: B&W Rs 5, colour Rs 10\n";
'
clean npm ci
clean npm run build
echo "Pilot setup complete. Configure HTTPS and IP allowlisting in docs/PRINT_AGENT_SHOP_PILOT.md before making the site reachable."
echo "Do not enable the device before checking the physical test pages."
