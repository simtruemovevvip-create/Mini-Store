# Mini Store — Native Google Apps Script Edition

This folder contains the full Mini Store storefront and marketplace UI imported from the user's `Online-Store` repository:

- `Code.gs`: Apps Script backend (Google Sheets + Google Drive), including customer, seller, owner/admin, products, inventory, orders, checkout, payment, shipping, promotions, vouchers, chat, notifications, returns, payouts, reports and settings APIs.
- `Index.html`: responsive storefront and management UI.
- `appsscript.json`: Apps Script V8 manifest for the native Web App.

## Important: use a dedicated Spreadsheet

This edition has its own Apps Script schema (for example, `Users.id`, `Products.id`, `Stores`, `SellerOrders`, and `DriveAssets`). The Vercel/PHP edition in the repository uses different columns (for example, `Users.user_id`, `Products.product_id`, and `Shops`).

**Do not point this edition at the Vercel/PHP edition's existing Google Spreadsheet.** The backend checks for the incompatible PHP schema and stops before modifying it. Create a separate Google Spreadsheet for this edition. No demo rows are created.

## Set up the Apps Script project

1. Open [Google Apps Script](https://script.google.com/home/start) and create a new standalone project.
2. Add an Apps Script file named `Code.gs` and paste the complete contents of this folder's `Code.gs`.
3. Add an HTML file named `Index` (Apps Script displays the name without the `.html` suffix) and paste `Index.html`.
4. Open **Project Settings → Script Properties** and create:
   - `MINI_STORE_GAS_SPREADSHEET_ID`: ID of the dedicated Google Spreadsheet.
   - `MINI_STORE_GAS_DRIVE_ROOT_FOLDER_ID`: ID of a dedicated Drive folder owned/managed by the script owner. The app creates its subfolders under this folder.
   - `MINI_STORE_GAS_INITIAL_ADMIN_PASSWORD`: temporary first-admin password, at least 12 characters. Set this only immediately before initial setup.
   - `MINI_STORE_GAS_WEB_APP_URL`: optional; normally leave blank and let Apps Script resolve its deployed URL.
5. Select `setupSystem` in the editor and click **Run**. Authorize Google Sheets and Google Drive access. The first run creates the required tabs, headers, Drive subfolders and default Settings values. If the first-admin password was not set, add it as a Script Property and run `setupSystem` again.
6. After the Admin account is created, the one-time `MINI_STORE_GAS_INITIAL_ADMIN_PASSWORD` property is deleted automatically. The Admin account is marked to change its password after first login.
7. Select **Deploy → New deployment → Web app**. Use **Execute as: Me** and **Who has access: Anyone**, then deploy. The app uses the deployed Apps Script URL for QR and password-reset links. Re-deploy a new version after changing server-side code.
8. Open the Web App URL to use the Mini Store.

## Security and integration notes

- No Spreadsheet ID, Drive folder ID, Web App deployment URL, or default Admin password is embedded in the source code.
- The Apps Script Web App runs as its owner. Its server-side APIs validate customer, seller and admin sessions; do not expose Script Properties or add secrets to `Index.html`.
- Product/customer/payment/chat/document files are managed under the configured Drive root and its application folders. Keep the root folder private; the app's API controls image delivery and private document access.
- Email OTP, Google/Facebook sign-in and other optional providers may require their own additional Script Properties (for example, the Google/Facebook client configuration). They are optional and should be configured only when used.
- This Apps Script Edition is a standalone app/data schema. It is stored in the same GitHub repository for version control, but it is not a drop-in PHP module and does not automatically share the Vercel/PHP database.
- The original `google-apps-script/Code.gs` remains the lightweight signed Sheets/Drive bridge for the Vercel/PHP edition. Do not mix the bridge file with this full Apps Script backend; choose the deployment style you intend to run.
- Google Apps Script and Google Sheets have execution and quota limits. For high-volume or financial-critical workloads, use a transactional database.
