# BOARDz — Davao City Rentals & Reservations

BOARDz is a responsive rental discovery and reservation platform for bedspaces, rooms, studios, apartments, houses, condos, boarding houses, and dormitories in Davao City. It uses PHP for server-side application logic, Supabase PostgreSQL for relational data, Supabase Storage for images, and HTML/CSS/vanilla JavaScript for the browser interface.

## Current implementation profile

- **Backend:** PHP 8.5 using the community runtime `vercel-php@0.9.0`, routed through one front controller at `api/index.php`.
- **Database:** Supabase PostgreSQL through the Supavisor session pooler on port `5432`, accessed through PDO `pdo_pgsql`.
- **Storage:** Supabase Storage REST API. `id-verifications` is private; `listing-photos` is public.
- **Frontend:** HTML, CSS, and vanilla JavaScript in `public/`.
- **Deployment:** Vercel with HTTPS/HSTS and GitHub automatic deployments. The configured function region is Singapore (`sin1`) to keep the PHP API near a Supabase project in Singapore (`ap-southeast-1`). Keep both services in the same region.

> **Runtime caveat:** The upstream `vercel-php` repository was archived on October 29, 2026. This package pins `vercel-php@0.9.0` as requested for the course, but it is community-maintained and not officially supported by Vercel. Verify deployment on your own Vercel project. The local build workspace did not have `pdo_pgsql` or cURL enabled, so live database and Storage operations still require verification in the deployed runtime.

## Main features

### Renter and host

- Explore Davao City rentals using property type, location, rent, amenities, host verification, rating, and sorting filters.
- Listing detail pages with dynamic photo galleries, amenities, reviews, host information, and server-computed availability.
- Verified renters may contact a listing host **before reserving**. Unverified accounts can explore but cannot send member messages, reserve, publish listings, or perform other verified actions.
- Verified hosts can create and manage their own listings, upload up to **10 JPG/PNG images per listing** (maximum 3 MB each), remove images, and view their reservation requests. The seed includes two clearly named DEMO host profiles with four illustrative Davao listings so the Explore and host dashboards are not empty on first install.
- The first uploaded property photo becomes the cover. The detail gallery adapts to the actual photo count (one to five preview tiles plus a count overlay when more images exist) and opens the complete gallery in a lightbox.
- Favorites, My Trips, messages, in-app notification center, reservation management, simulated online payments, COD receipts, and post-stay reviews.
- Members can report suspicious listings; administrators review reports in the moderation queue. Listing details include an approximate-area Google Maps search link (not a precise pin).

### Interactive Explore experience

- Explore has a sticky desktop filter sidebar and a mobile bottom-sheet filter panel with backdrop, scrollable content, Escape-to-close, and persistent filter actions.
- Filters include name/landmark search, barangay, synchronized minimum/maximum rent inputs and range sliders, property type, guest capacity, check-in/check-out availability, amenities, rating, and verified hosts.
- Result counts, showing ranges, pagination, sort order, active removable filter chips, and Clear all reflect the current query. Quick picks include Under ₱5,000, Verified hosts, Student-friendly, and Family stays.
- Users can compare up to three current results side by side. Comparison is temporary client-side state; it is not saved as a favorite or database record.
- Listing detail pages provide an approximate Google Maps area link. Exact map pins are not displayed because listings do not currently collect verified latitude/longitude coordinates.
- This refresh uses the existing `GET /api/listings` query parameters and requires no schema migration. See [`docs/EXPLORE_UI_GUIDE.md`](docs/EXPLORE_UI_GUIDE.md) for behavior and verification details.

### Messaging model

The database uses `message_threads` and `messages`:

- `listing` threads connect a renter and host around a specific listing. A verified renter can start one from the listing page before a reservation exists.
- `support` threads connect a verified renter/host and the configured administrator. Admin sees only support threads in the admin inbox, rather than every private renter-host conversation.
- The PHP API enforces thread membership and role restrictions on reading, sending, editing, and deleting messages. All state-changing requests require CSRF validation.

### Registration without email OTP

- Registration submits once to `POST /api/auth/register`; no email provider is called.
- PHP validates the registration fields and both identity images, hashes the password using `password_hash()`, uploads the ID photo and selfie to private Storage, and inserts the user plus ID-verification records in one database transaction.
- The new account is immediately created with `Pending Verification`. Admin must approve the ID before the user can reserve, publish, or message other users.
- Email ownership is not independently verified. This is the trade-off of removing email OTP; keep ID verification, CSRF, rate controls, and access restrictions enabled.
- The simulated checkout payment still uses its separate demonstration code `123456`; it is not an email registration OTP.

### Reservation and database automation

- Exactly four reservation states: `Confirmed`, `Reserved`, `On Hold`, and `Cancelled`.
- `On Hold` reservations expire after 24 hours. The PHP API performs lazy expiry and the protected Vercel Cron route is a cleanup backstop.
- Booking creation uses a PDO transaction, listing-row `FOR UPDATE` lock, and a PostgreSQL `btree_gist` exclusion constraint to reject date overlap.
- PostgreSQL triggers automatically record reservation creation/status changes, update conversation activity timestamps on message insert, maintain `updated_at`, and enforce the ten-photo limit. PHP sets transaction-local actor and reason values for application-driven reservation changes.
- `boardz_touch_updated_at()` maintains timestamps, `boardz_update_message_thread_activity()` updates inbox activity when a message is inserted, and `boardz_limit_listing_photos()` enforces the ten-photo listing limit at database level.

### Notifications, reports, and host analytics

- PostgreSQL triggers create in-app notifications for new messages and reservation creation/status changes. Members can view notifications and mark them read from the header notification control.
- Verified members can submit one active report per listing or member. Admins can move reports through Open, Under Review, Resolved, and Dismissed and save a moderation note.
- Published listing detail views are counted once per PHP session per listing within a 30-minute window. Host analytics show listing views, listing inquiries, reservation counts, and paid payment totals.
- Notifications and reports are private to the PHP server-side API; Supabase anon/authenticated roles remain denied by RLS.

### Policies

- Draft Privacy Notice, Terms and Conditions, and Rental Guidelines pages are available in the footer. These are starter drafts and require operator/legal review and completion before public launch.

### Admin

- Identity verification review, account management, listing and reservation oversight, payments, support inbox, report moderation, database stack check, and double-book demonstration.
- The data reset script preserves the oldest active admin account and removes demo/user-generated records. It is intentionally **not run automatically**.

## Project structure

```text
boardz/
  api/index.php                      Single PHP API front controller
  api/php.ini                        PHP upload/error settings
  src/                               PDO, sessions, RBAC, validation, Storage, payments
  public/                            HTML pages, CSS, JavaScript, images
    assets/css/style.css             Base styles
    assets/css/elegant.css            Clean editorial UI refresh
    assets/js/app.js                 Browser application
  supabase/schema.sql                Fresh-install schema and triggers
  supabase/rls.sql                   Deny-all public Supabase API roles
  supabase/seed.sql                  20 amenities + admin + 2 demo hosts + 2 demo renters + 4 sample listings
  supabase/storage_setup.sql         Private/public bucket setup
  supabase/upgrade_messaging_photos_triggers.sql
                                     Migration for an existing database
  supabase/upgrade_notifications_reports_analytics.sql
                                     Migration for notifications, reports, and view metrics
  public/privacy.html                Draft privacy notice
  public/terms.html                  Draft terms and conditions
  public/rental-guidelines.html      Rental guidance
  supabase/reset_precheck_keep_admin.sql
                                     Read-only preview of the administrator to retain
  supabase/reset_demo_data_keep_admin.sql
                                     Destructive reset; preserves one active admin
  docs/INITIAL_ADMIN_ACCOUNT.md      Initial administrator account details
  docs/triggers_demo.sql              Rollback-based trigger demonstration
  docs/                              Project documentation and SQL demonstrations
  tests/                              Syntax and smoke-test helpers
  vercel.json
  .env.example
```

## Beginner setup guide

For a click-by-click installation from a new Singapore Supabase project through Vercel configuration, GitHub deployment, and live testing, follow [`docs/BEGINNER_SETUP_GUIDE.md`](docs/BEGINNER_SETUP_GUIDE.md).

## Fresh Supabase installation

1. Create a Supabase project and save its database password.
2. In the Supabase SQL Editor, run `supabase/schema.sql`, then `supabase/rls.sql`, `supabase/seed.sql`, and `supabase/storage_setup.sql`, in that order.
3. The seed creates 20 canonical amenities, one initial administrator, two synthetic demo hosts, two synthetic demo renters, and four sample Davao listings assigned to the two demo hosts. It also inserts 12 illustrative remote stock-photo URLs for the sample listings. These accounts and properties are course-demo fixtures, not real people, real ID-verified members, or confirmed available rentals.
4. Sign in with the initial administrator account in `docs/INITIAL_ADMIN_ACCOUNT.md`, then change its initial password before any public launch. You can also use the demo host/renter logins in that file to demonstrate the seeded listings and role-specific dashboards. These synthetic accounts are inserted by the seed and are intended only for classroom demonstrations.
5. Confirm Storage buckets exist: private `id-verifications` and public `listing-photos`. Real hosts should upload their own listing photographs through the Host dashboard; the seeded Unsplash images are only illustrative.
6. Configure Vercel environment variables from `.env.example`, including the database and server secret variables in `.env.example`. Use the session-pooler host and port `5432`, `postgres.<project-ref>` for `DB_USER`, database password, project URL, server-side service-role key, `APP_SECRET`, and `CRON_SECRET`.
7. Push the repository to GitHub, import it into Vercel, and check `/api/health` after deployment. New renter/host registrations do not require email OTP. The account is created after the required ID photo and selfie are uploaded successfully.

## Upgrade an existing BOARDz database

Read `docs/UPGRADE_MESSAGING_RESET_PHOTOS.md` before running anything. Plan a short maintenance window: the older deployed PHP app cannot use the new thread schema, and the new app expects the migration to exist. Back up the database and Storage files; apply `supabase/upgrade_messaging_photos_triggers.sql`; re-apply `supabase/rls.sql`; verify existing messages were assigned to threads; run `supabase/reset_precheck_keep_admin.sql` and confirm the correct administrator; then, only when ready, run `supabase/reset_demo_data_keep_admin.sql`. After the database migration/reset is complete, push and deploy the updated PHP/JS project immediately, then test login and messages. The reset keeps the oldest active admin, keeps the 20 canonical amenities, and deletes demo/user-generated database records. It does **not** delete Storage files. Empty the existing bucket objects manually only after you have confirmed a backup. Keep the buckets themselves. The reservation, message-activity, updated-timestamp, and photo-cap triggers can be demonstrated using `docs/triggers_demo.sql` with real IDs; keep its final `ROLLBACK`.

## Environment variables

Set these in Vercel Project → Settings → Environment Variables:

| Variable | Value |
|---|---|
| `DB_HOST` | Exact Supabase session-pooler host from Connect → Session pooler |
| `DB_PORT` | `5432` |
| `DB_NAME` | `postgres` |
| `DB_USER` | `postgres.<project-ref>` |
| `DB_PASSWORD` | Supabase database password |
| `SUPABASE_URL` | `https://<project-ref>.supabase.co` |
| `SUPABASE_SERVICE_ROLE_KEY` | Server-side service-role credential; never expose in browser code |
| `APP_SECRET` | Random secret, at least 32 characters |
| `CRON_SECRET` | Different random secret checked by cleanup endpoint |

Do not commit `.env`, `.env.local`, database passwords, or Supabase keys. The PHP DSN requires TLS and uses session-pooler port `5432`.

## Local development

For local JavaScript checks: Node.js 22. For full local PHP/API testing: PHP 8.5 (PHP 8.4 may be usable for syntax checks) and PHP `pdo_pgsql`, `curl`, `curl_multi`, and `fileinfo` extensions. PHP does not need to be installed merely to use the deployed Vercel site or push code through GitHub.

```bash
cp .env.example .env
# Fill .env locally; never commit it.
npm install
npm install -g vercel
vercel login
vercel link
vercel env pull .env.local
vercel dev
```

Open the local URL printed by Vercel. A quick PHP-only static fallback is also available:

```bash
php -S localhost:8000 -t public public/router.php
```

The PHP built-in-server fallback requires local PHP and the same environment variables. For full API testing, ensure `pdo_pgsql`, `curl`, `curl_multi`, and `fileinfo` are enabled.

## Validation commands

```bash
npm run check:js
npm run check:php
```

These validate browser JavaScript and PHP syntax. They do not prove that Supabase is reachable, that the runtime has all required extensions, or that Storage credentials are correct. Confirm `/api/health`, Admin → Stack Check, messaging between separate accounts, the reservation-trigger audit log, and photo upload in the deployed environment.

## GitHub deployment workflow

Use `main` as the production branch. Create short-lived feature branches, make focused commits (`feat:`, `fix:`, `docs:`, `test:`), open a pull request, run syntax checks, review SQL migrations, and merge to `main`. Vercel then creates a new production deployment from the GitHub integration.

## Known limitations and fallback

- Online payment methods are simulated; no live GCash/Maya/PayPal gateway is connected.
- The photo uploader makes one small Storage request per image to remain within serverless body limits.
- Email address ownership is not verified during registration because email OTP has been removed. New users must still upload their ID photo and selfie and wait for admin approval. The simulated payment checkout retains its separate test code `123456`.
- Message refresh is regular HTTP polling/page reload rather than realtime push.
- `vercel-php` is archived upstream. If it does not build or lacks extensions in your project, the smallest fallback is to host the same PHP `api/` and `src/` on a PHP host with `pdo_pgsql` and cURL while keeping static pages on Vercel and Supabase as the database/Storage.
- Do not claim the application is fully live-tested until registration, Storage upload, messaging, trigger audit, and booking concurrency have all passed in your own deployed project.


## Registration without email OTP

The current build removes registration email OTP and Resend dependency. New renter/host accounts use `POST /api/auth/register`. The backend validates account details and ID images, hashes the password, uploads the ID photo and selfie to private Supabase Storage, creates the user plus `id_verifications` row transactionally, and starts the session. The account remains `Pending Verification` until Admin approves the ID. Email ownership is not independently proven. See `docs/REGISTRATION_WITHOUT_EMAIL_OTP.md`.

If an existing database already has the old registration OTP table/column, see `supabase/remove_email_otp.sql`. It is optional and only for databases that previously installed the email-OTP schema; do not run it on a fresh no-OTP database.
