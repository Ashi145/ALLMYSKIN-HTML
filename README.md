# AllMySkin

AllMySkin's HTML/CSS/JavaScript marketplace prototype with a dependency-free PHP JSON API.

## Local preview

Run the PHP development server:

```bash
cd /path/to/allmyskin-ai
php -S 127.0.0.1:4173
```

Open `http://127.0.0.1:4173/index.html`.

## Production

Deploy the directory to a PHP 8.1+ host with PHP sessions enabled. Runtime JSON data is stored outside the web root in a private temporary directory by default. Configure `ALLMYSKIN_DATA_DIR` to an absolute, persistent directory writable only by the PHP process before deploying; the API rejects a data path inside the public application directory. The default system temporary directory can be cleared during reboots or maintenance. `.htaccess` supplies additional headers on compatible Apache deployments; configure equivalent headers, HTTPS and private storage rules on other hosts.

The JSON backend is a local-development/low-volume prototype, not a production marketplace database. Atomic file replacement does not provide multi-record transactions or safe concurrent read/modify/write operations. Backups and recovery are not automated. Seller and administrator accounts need controlled operator provisioning; there is no public privilege-elevation endpoint. Product/store review is recorded in the moderator API, but moderator provisioning and broader marketplace operations still need a production administration process. Password reset delivery, email/SMS/push providers, MFA, private file attachments, payment processing, refunds and payouts are not configured. Checkout creates only unpaid pending orders; a review requires a server-recorded paid, delivered order. Do not onboard real customers or treat the prototype as compliant or production-ready.

Before launch, migrate critical records to PostgreSQL/MySQL with transactions and tested backups, establish a least-privilege deployment, add payment/recovery/notification providers, and obtain current legal and security review. Never commit runtime customer data, secrets, or production credentials. Serve the site over HTTPS in production; secure session cookies are enabled when PHP detects HTTPS.

## Dashboard authorization

The customer, seller, and staff dashboards are served by `account.php`, `seller.php`, and `admin.php`; each checks the server-side session role before returning dashboard markup. The corresponding `.html` dashboard URLs are not used. Protected API operations use server-side role checks, return 401 when there is no authenticated session and 403 when the session role is not permitted, and record denied access attempts in the private `security_events.jsonl` log. Seller reads and writes are scoped to the authenticated seller ID. Role changes are not exposed through the web API: an authorized machine operator must use the CLI-only provisioning command below, and each change requires an operator reference and is audited. Existing sessions are rejected after a role change and must sign in again.

```bash
ALLMYSKIN_DATA_DIR=/absolute/private/path \
  php provision-role.php staff@example.com moderator CHANGE-REFERENCE
```

Keep the provisioning script and private data directory accessible only to trusted operators. Any future web, mobile, or Android API must use the same server-side session/role authorization rules; client-side navigation or hidden controls do not grant access.

## API

- `GET api.php?action=health`
- `GET api.php?action=catalog`
- `GET api.php?action=search&q=serum&category=Serums&concern=Sensitive%20skin`
- `POST api.php?action=register`
- `POST api.php?action=login`
- `GET api.php?action=session`
- `POST api.php?action=logout`
- `POST api.php?action=change_password`
- `GET|POST api.php?action=profile`
- `GET|POST api.php?action=addresses`
- `GET|POST api.php?action=cart`
- `GET|POST api.php?action=wishlist`
- `GET|POST api.php?action=notifications`
- `GET api.php?action=orders`
- `POST api.php?action=create_order`
- `GET api.php?action=reviews&productId=...` (published, verified reviews)
- `GET|POST api.php?action=reviews` (signed-in buyer; verified delivered purchases only)
- `GET|POST api.php?action=tickets`
- `POST api.php?action=ticket_message`
- `POST api.php?action=ticket_status`
- `GET|POST api.php?action=questions`
- `GET|POST api.php?action=reports`
- `GET api.php?action=help_articles&q=...`
- `GET|POST api.php?action=privacy_preferences`
- `GET api.php?action=privacy_export`
- `POST api.php?action=privacy_requests`
- `GET|POST api.php?action=seller_store`
- `GET|POST api.php?action=seller_products`
- `GET api.php?action=public_store&slug=store-name`
- `GET|POST api.php?action=seller_reviews`
- `GET|POST api.php?action=admin_tickets`
- `GET|POST api.php?action=admin_reports`
- `GET|POST api.php?action=admin_reviews`
- `GET|POST api.php?action=admin_products`
- `GET|POST api.php?action=admin_stores`
- `GET|POST api.php?action=help_articles` (staff-managed articles)
- `GET api.php?action=admin_analytics`
- `GET api.php?action=audit_events`

All POST actions except `csrf` require the session CSRF token in the `X-CSRF-Token` header. Admin/staff endpoints enforce role checks. Internal support notes are filtered from ticket-owner responses. Uploaded files are deliberately disabled until private storage and validation are implemented.

The official Uganda Personal Data Protection Office website is [pdpo.go.ug](https://pdpo.go.ug/). The policy page is a prototype notice, not an approved legal policy or a compliance statement; verify current requirements with qualified counsel and regulators before launch.
