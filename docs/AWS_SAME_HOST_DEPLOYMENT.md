# KDH deployment on the existing AUSHVAN EC2 host

Target: `kdh.trimoragroup.com` on the existing Ubuntu 24.04 ARM64 server. KDH remains isolated under
`/var/www/kdh`, database `kdh_prod`, MySQL user `kdh_app`, Nginx site `kdh`, and cron file `kdh`.
Nothing below changes `/var/www/aushvan`, its Nginx site, database, environment, or storage.

## 1. Preflight (read-only)

```bash
set -euo pipefail
uname -m
php8.4 -v
composer --version
node --version
node -e "const [M,m]=process.versions.node.split('.').map(Number); if (M < 22 || (M === 22 && m < 12)) { throw new Error('KDH requires Node 22.12+ for its Vite build') }"
mysql --version
command -v mysqldump
sudo systemctl is-active nginx php8.4-fpm mysql
sudo test -e /etc/nginx/sites-enabled/aushvan
curl -fsS -o /dev/null -w 'AUSHVAN before: %{http_code}\n' https://aushvan.trimoragroup.com/
php8.4 -m | grep -E '^(bcmath|ctype|curl|dom|fileinfo|gd|intl|mbstring|openssl|PDO|pdo_mysql|tokenizer|xml|xmlreader|zip)$' | sort
```

Required PHP modules: bcmath, ctype, curl, dom, fileinfo, gd, intl, mbstring, openssl, PDO/pdo_mysql,
tokenizer, xml/xmlreader and zip. Stop if one is missing; install only that PHP 8.4 module and gracefully
reload PHP-FPM during a maintenance window because FPM is shared with AUSHVAN.

## 2. Cloudflare DNS

Create a DNS-only A record before the Certbot step:

```text
Type: A
Name: kdh
IPv4 address: 3.109.100.148
Proxy status: DNS only
TTL: Auto
```

## 3. Clone or fast-forward the isolated KDH checkout

```bash
if [ -d /var/www/kdh/.git ]; then
  git -C /var/www/kdh fetch origin main
  git -C /var/www/kdh pull --ff-only origin main
else
  sudo git clone --branch main --single-branch https://github.com/maheshekmore079994-pixel/kdh.git /var/www/kdh
  sudo chown -R "$USER":www-data /var/www/kdh
fi
cd /var/www/kdh
```

## 4. Create the dedicated database (first deployment only)

The generated password is hexadecimal so it is safe to substitute into the `.env` file. It is not printed.

```bash
KDH_DB_PASSWORD="$(openssl rand -hex 24)"
sudo mysql <<SQL
CREATE DATABASE kdh_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kdh_app'@'127.0.0.1' IDENTIFIED BY '${KDH_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON kdh_prod.* TO 'kdh_app'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
```

Do not rerun this block on an update. If either name already exists, inspect it instead of dropping or
overwriting it.

## 5. Install the application

```bash
cd /var/www/kdh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build

cp .env.production.example .env
sed -i "s/^DB_PASSWORD=.*/DB_PASSWORD=${KDH_DB_PASSWORD}/" .env
php8.4 artisan key:generate --force

php8.4 artisan migrate --force
php8.4 artisan kdh:install --skip-migrate
php8.4 artisan storage:link
php8.4 artisan optimize
```

`kdh:install` interactively asks for the first administrator name, email and password so the password does not
enter shell history. If SSH times out while HTTPS works, the EC2 security group only allows the previous public IP: add the
current one for port 22 (the home/office IP changes). On later deployments, keep the existing `.env` and run only Composer, npm build,
`migrate --force`, and `optimize`; never generate a new APP_KEY.

## 6. Permissions

```bash
cd /var/www/kdh
sudo chown -R "$USER":www-data /var/www/kdh
sudo find /var/www/kdh -type d -exec chmod 0755 {} \;
sudo find /var/www/kdh -type f -exec chmod 0644 {} \;
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
sudo chown "$USER":www-data .env
sudo chmod 0640 .env
```

## 7. Enable the isolated Nginx site

```bash
sudo install -m 0644 deploy/nginx/kdh /etc/nginx/sites-available/kdh
sudo test -e /etc/nginx/sites-enabled/kdh || sudo ln -s /etc/nginx/sites-available/kdh /etc/nginx/sites-enabled/kdh
sudo nginx -t
sudo systemctl reload nginx
curl -fsS -H 'Host: kdh.trimoragroup.com' http://127.0.0.1/up
```

## 8. Add the KDH scheduler

KDH uses the scheduler for database backups, backup cleanup, document retention and weekly stock verification.
It does not currently dispatch queued jobs, so `QUEUE_CONNECTION=sync` needs no worker or Supervisor process.

```bash
sudo install -m 0644 deploy/cron/kdh /etc/cron.d/kdh
cd /var/www/kdh
sudo -u www-data php8.4 artisan schedule:list
```

## 9. HTTPS after DNS resolves

```bash
dig +short kdh.trimoragroup.com A
read -r -p 'Lets Encrypt notification email: ' LETSENCRYPT_EMAIL
sudo certbot --nginx --redirect --non-interactive --agree-tos --email "$LETSENCRYPT_EMAIL" -d kdh.trimoragroup.com
sudo nginx -t
sudo systemctl reload nginx
```

Certbot adds the dedicated certificate paths and HTTP-to-HTTPS redirect to the KDH server block. It does not
replace the AUSHVAN site or certificate.

## 10. Production verification

```bash
cd /var/www/kdh
php8.4 artisan about --only=environment
php8.4 artisan migrate:status
php8.4 artisan schedule:list
curl -fsS -o /dev/null -w 'KDH health: %{http_code}\n' https://kdh.trimoragroup.com/up
curl -fsS -o /dev/null -w 'KDH home: %{http_code}\n' https://kdh.trimoragroup.com/
curl -fsS -o /dev/null -w 'KDH login: %{http_code}\n' https://kdh.trimoragroup.com/login
curl -fsS -o /dev/null -w 'AUSHVAN after: %{http_code}\n' https://aushvan.trimoragroup.com/
sudo nginx -t
sudo tail -n 50 /var/log/nginx/kdh.error.log
tail -n 50 storage/logs/laravel.log 2>/dev/null || true
```

MySQL remains bound to localhost; do not add a security-group rule for TCP 3306.
