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

- PHP 8.2+, Composer, PHP sessions, `password_hash()`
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
