# Shop Scan & Print pilot (isolated on AWS)

This pilot is for **synthetic test PDFs only**. It uses the existing Windows print agent, not the full desktop application. It must never use the production database, credentials, documents, printer device token or `.env`. Production automatic dispatch is still off.

## 1. Prepare the isolated server (run on the development PC's existing AWS SSH session)

Create an A record `kdh-pilot.trimoragroup.com` pointing at the same EC2 public IPv4 address as the existing KDH site. Do not replace existing DNS records. Confirm that the server has capacity for a second, temporary Laravel tree, PHP 8.4 SQLite and bcmath extensions, Composer, Node and Poppler (pdfinfo, pdftoppm, pdftocairo).

```bash
sudo install -d -o "$USER" -g www-data -m 0750 /var/www/kdh-print-pilot
git clone --single-branch --branch feature/scan-print-agent-api https://github.com/maheshekmore079994-pixel/kdh.git /var/www/kdh-print-pilot
cd /var/www/kdh-print-pilot
bash scripts/setup-print-agent-pilot.sh
```

The script fails closed if not in a fresh pilot clone; it uses a new SQLite database and creates a test administrator interactively. Use a new password, not production credentials. It sets only the isolated service catalogue to Rs 5 / Rs 10 and leaves the actual master untouched. Do not use the production deployment script for this directory. If dependencies are missing, install only the missing prerequisites after checking the existing PHP version and server capacity; do not update the production application.

Grant the web user access to the pilot only (never chmod 777):
```bash
sudo chgrp -R www-data /var/www/kdh-print-pilot
sudo chmod 640 /var/www/kdh-print-pilot/.env
sudo chmod -R g+rwX /var/www/kdh-print-pilot/storage /var/www/kdh-print-pilot/bootstrap/cache /var/www/kdh-print-pilot/database
sudo find /var/www/kdh-print-pilot/storage /var/www/kdh-print-pilot/bootstrap/cache /var/www/kdh-print-pilot/database -type d -exec chmod g+s {} +
```

## 2. HTTPS access boundary

Create a separate nginx site for `kdh-pilot.trimoragroup.com` with root `/var/www/kdh-print-pilot/public`. Use a valid TLS certificate for that host, the existing PHP 8.4 FPM socket (verify its exact path first), and the Laravel front-controller configuration from the existing KDH vhost. Do NOT change the live host or point the pilot to the live root. Use only an HTTP ACME challenge location during initial certificate issuance, not the Laravel app. Restrict the HTTPS server block to the actual public egress IP(s) of the development and shop computers; nginx `allow <verified-IP>;` for each, then `deny all;`. If using a reverse proxy, validate trusted real-IP configuration before using an IP ACL. Keep private files and dotfiles denied, disable debug, and validate `sudo nginx -t` before reloading. Do not publish the pilot on the open internet if the IP allowlist or equivalent access boundary is unavailable. Use the existing SSH session for server commands; no SSH on shop PC.

Confirm HTTPS on the allowed development PC, and that a request from outside the allowed network gets denied. Login with the new pilot admin. Use cash test orders only; UPI ID absent deliberately. No money changes hands.

## 3. Prepare existing Windows agent (development PC)

The Windows source is currently local, reported at `F:\Mahesh\kdh-print-agent`, not in this Laravel repository. Build the already implemented agent with its `tools/publish.ps1` on that development PC (check its actual parameters and output location first). Run its tests and transfer the verified self-contained EXE to the shop via an approved local transfer. Use a verified SumatraPDF binary, pin its SHA-256, and use only the exact HP Laser MFP 300 USB and Epson L3350 A4 queue selected in the agent. Do not use receipt queues, WSD duplicates or the default printer. Do not use a real production credential or a simulator credential for this pilot. Consult the agent's `docs/SHOP_HARDWARE_TEST.md` before proceeding. The existing executable and real Windows hardware have not been verified by Laravel CI.

## 4. Enroll and test (only after real printer driver and explicit test-page validation)

On AWS:
```bash
cd /var/www/kdh-print-pilot
php8.4 artisan print-agent:manage pair
```
One-time code is private and expires in ten minutes. Enter it in the Windows agent's settings, with server `https://kdh-pilot.trimoragroup.com` (not simulator mode; production trust rules still apply). Confirm the client accepts this HTTPS base and the v1 endpoints. Never disable certificate verification. Check device status:
```bash
php8.4 artisan print-agent:manage status
```
After physically confirming the two mapping test pages and safe device readiness, enable the pilot device only:
```bash
php8.4 artisan print-agent:manage enable DEVICE_ID --confirmed
```

Open `https://kdh-pilot.trimoragroup.com/scan-print` in the shop browser (or a phone connected to the allowlisted shop Wi-Fi). For a test order, upload one synthetic black-and-white and one synthetic colour document, preview, choose different copies, and submit with cash. In `/app/scan-print` confirm only simulated payment. Verify that the correctly selected printers receive the parts, serially, without routine operator claim or download. Check orientation, copies, actual paper and status. Repeat with the printer offline, then an interruption; do not blindly retry an uncertain job. Pause the agent and inspect the spooler before resolving failures. Test repeated payment/claims and confirm no duplicate print.

## 5. Stop the pilot

```bash
cd /var/www/kdh-print-pilot
php8.4 artisan print-agent:manage pause DEVICE_ID
php8.4 artisan print-agent:manage revoke DEVICE_ID
php8.4 artisan scan-print:prune
```
Stop the agent and remove the pilot nginx site after reviewing its results. Keep the test data only as long as necessary; prune the temporary files and destroy the isolated database when the pilot is finished. Do not run the production cleanup commands against the pilot or vice versa. Nothing in these steps changes the live automation settings. Only after positive hardware and staging verification, a PDF sandbox/resource review, and explicit decision should live automatic printing be enabled. Record per-driver spooler evidence limitations; no spooler report proves physical delivery.
