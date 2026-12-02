# Mini-Store — Hosted Multi-Vendor Marketplace

Mini-Store is a Thai-first, responsive, standalone marketplace for PHP hosting such as cPanel. The browser UI is a single-page application. PHP enforces authentication, roles and ownership on the server. Google Sheets stores application records; Google Drive stores image uploads and private payment slips.

## Included in this MVP

- Customer and vendor registration; shops created by vendors start as pending.
- Admin, vendor and customer roles.
- Public catalog, search, category filter, cart and one checkout split into one order per vendor.
- Vendor product management and stock history.
- Manual bank-transfer flow: customer uploads a slip; Admin reviews it.
- Vendor shipment status and tracking number; customer receipt confirmation.
- Wallet ledger, payout request and Admin payout approval.
- Admin overview, shop approval/GP management, payment review and payout queue.
- Automatic creation of Google Sheets tabs and missing headers.
- Public permissions for product images; payment slips and payout proofs stay private in Drive.
- Dark/light responsive interface, mobile bottom navigation and Thai-first text.

This is an MVP foundation, not a payment-gateway or courier integration. Payment is manually reconciled by an Admin. It does not process card payments or verify bank transfers automatically.

## Technology

- PHP 8.2+, Composer, PHP sessions on cPanel and encrypted stateless cookie sessions on Vercel, `password_hash()`
- Bootstrap 5, vanilla JavaScript, SweetAlert2, Chart.js
- Google Sheets API and Google Drive API
- HTTPS required in production

## Requirements

PHP 8.2+ with `curl`, `json`, `mbstring`, `fileinfo`, `openssl`; Composer; HTTPS; and a Google Cloud service account.

## Google Cloud setup

1. Create a Google Cloud project.
2. Enable **Google Sheets API** and **Google Drive API**.
3. Create a service account and download its JSON key.
4. Create a Google Spreadsheet and copy the ID between `/d/` and `/edit` in its URL.
5. Share the spreadsheet with the service-account email (the JSON `client_email`) as Editor.
6. Create two Drive folders: `Mini-Store Public Assets` and `Mini-Store Private Slips`.
7. Share both folders with the service-account email as Editor. Do not make the private folder public.
8. Put the service-account JSON outside the website document root, e.g. `/home/CPANEL_USER/private/google-service-account.json`.

## Deploy to cPanel

1. Upload the repository into a directory outside `public_html`, for example `/home/CPANEL_USER/mini-store`.
2. Set the domain document root to `/home/CPANEL_USER/mini-store/public`. This keeps `app/`, `.env`, `vendor/`, credentials and `storage/` outside the public web root.
3. Copy `.env.example` to `.env` in the project root and fill in the actual Google IDs, credential path and platform payment details.
4. Run `composer install --no-dev --optimize-autoloader` from the project root. If your hosting has no Composer, run it locally with PHP 8.2 and upload the generated `vendor/` directory.
5. Ensure `storage/` is writable by the PHP process.
6. Run `php scripts/setup.php` from the project root. The script creates missing tabs and headers; it does not insert demo products or customers.
7. Create the first administrator using CLI only: `php scripts/create-admin.php admin@example.com "A-Long-Unique-Password" "Platform Admin"`. Password must be at least 12 characters.
8. Add a cPanel Cron Job to release stock for unpaid checkouts, e.g. run every 15 minutes: `php /home/CPANEL_USER/mini-store/scripts/expire-orders.php`. The default expiry window is 24 hours and can be changed with `UNPAID_ORDER_HOURS`.
9. Visit the domain using HTTPS and log in using the Admin account.

## Deploy to Vercel (PHP container)

This repository includes `Dockerfile.vercel` and `vercel.json`. Vercel does not run this PHP project as a static site. It must build the FrankenPHP container and serve the PHP app from `/app/public`.

1. In Vercel, import `simtruemovevvip-create/Mini-Store` and select branch `main`.
2. In Project Settings → Build and Deployment, set Root Directory to the repository root (`./`), not `public/`. Keep the Output Directory empty. The repository's `vercel.json` selects the Container framework and `Dockerfile.vercel` builds the app.
3. Add these Environment Variables for Production (and Preview too, if you want Preview deployments to work):
   - `APP_SESSION_SECRET`: a unique random secret of at least 32 characters. Generate one locally with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. Do not reuse the example value.
   - `APP_SETUP_TOKEN`: another unique random secret of at least 32 characters. Keep it secret; it protects the one-time first-admin setup page.
   - `GOOGLE_SERVICE_ACCOUNT_JSON`: paste the complete service-account JSON document as the secret value (not a filesystem path on Vercel).
   - `GOOGLE_SPREADSHEET_ID`: the Spreadsheet ID.
   - `DRIVE_PUBLIC_FOLDER_ID` and `DRIVE_PRIVATE_FOLDER_ID`: the two Drive folder IDs.
   - `APP_TIMEZONE`, `APP_CURRENCY`, `APP_CURRENCY_SYMBOL`, `PLATFORM_NAME`.
   - `PLATFORM_BANK_NAME`, `PLATFORM_BANK_ACCOUNT_NAME`, `PLATFORM_BANK_ACCOUNT_NO`, and optionally `PLATFORM_PROMPTPAY_ID`, `PLATFORM_QR_IMAGE_URL`.
   - `DEFAULT_GP_PERCENT`, `MIN_PAYOUT_AMOUNT`, `MAX_UPLOAD_BYTES`, and `UNPAID_ORDER_HOURS`.
4. In Google Cloud, enable Sheets API and Drive API. Share the Spreadsheet and both Drive folders with the service account email. Keep the private slips folder private.
5. Redeploy from Vercel after saving the Environment Variables. Each push to `main` should trigger a new deployment.
6. After Google Sheets is connected, open `https://YOUR-VERCEL-DOMAIN/setup-admin.php`, reveal/copy `APP_SETUP_TOKEN` from Vercel Environment Variables, and create the first Admin account. Use a unique password of at least 12 characters. This endpoint closes automatically after the first user is created.
7. Remove `APP_SETUP_TOKEN` from Vercel Environment Variables and redeploy after first-admin setup.
8. Test `https://YOUR-VERCEL-DOMAIN/health.php`. It should return a small JSON response with `ok: true`. Then open the root URL and test the storefront.

Vercel-specific behavior:
- The encrypted cookie session is used because Vercel container instances are stateless and may scale across instances. Set `APP_SESSION_SECRET` or the app will stop with a configuration error.
- Google service-account JSON is written to a temporary file at runtime so the Google PHP SDK can read it. The temporary file is not committed to Git.
- Product images are public by link in Drive. Payment slips and payout proofs remain private and are only streamed after Admin authorization.
- This version uses Google Sheets and a local container lock for checkout. That lock is not shared across Vercel instances, and multi-tab Sheets writes are not atomic. Treat this as a low-volume MVP; do not use it for high-concurrency or financial-critical checkout without moving orders, inventory and wallet ledger to a transactional database/atomic service.
- The Vercel Container runtime is currently in beta and uses Vercel's container/function limits. Check your Vercel project plan and current runtime availability.

## Environment settings

See `.env.example`. In addition to Google IDs, configure:

- `PLATFORM_BANK_NAME`
- `PLATFORM_BANK_ACCOUNT_NAME`
- `PLATFORM_BANK_ACCOUNT_NO`
- `PLATFORM_PROMPTPAY_ID`
- `PLATFORM_QR_IMAGE_URL`

Never commit `.env`, a service-account JSON key, actual bank credentials, or private customer files.

## Security and operational limitations

- Passwords are stored as PHP password hashes in `Users.password_hash`, never as plain text.
- Authorization and shop ownership are checked by PHP, not only by hiding UI controls.
- Every state-changing API call requires a session CSRF token.
- Payment slips and payout proofs remain private in Drive; only Admin can fetch them through an authorized API route.
- Product images are public-by-link because shoppers need to view them. Do not upload personal documents as product images.
- Checkout uses a local file lock to reduce concurrent stock oversell on a single hosting server. Google Sheets writes across multiple tabs are **not atomic**. If a request fails halfway through, manual reconciliation may be needed.
- For high traffic, multi-server deployment or financial-grade operations, use a transactional database such as PostgreSQL/MySQL for orders, stock and ledgers. Sheets can remain for exports/reporting.
- Add email verification, rate limiting, 2FA, formal cancellations/refunds/disputes, tax calculations, privacy/retention policy and routine backups before a public launch.

## Known MVP boundaries

Gateway payment, automatic slip OCR/bank reconciliation, courier APIs, product variants, advanced coupons, customer chat, review moderation, complete refund/cancellation flows and built-in multilingual translations are follow-up modules. Some related data tabs are provisioned in the schema for future expansion.
