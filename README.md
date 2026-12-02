# BOARDz — Davao City Rentals & Reservations

BOARDz is a PHP-backed reservation platform for curated bedspaces, rooms, studios, apartments, houses, condos, boarding houses, and dormitories in Davao City. The rebuilt version uses HTML/CSS/vanilla JavaScript, a single PHP API front controller, Supabase PostgreSQL through the session-mode pooler, and Supabase Storage for uploaded images.

## Stack

- **Backend:** PHP 8.5 using `vercel-php@0.9.0`; one entry point at `api/index.php`.
- **Database:** Supabase PostgreSQL through Supavisor **session mode, port 5432**; PHP PDO `pdo_pgsql`.
- **Files:** Supabase Storage REST API; private `id-verifications` bucket and public `listing-photos` bucket.
- **Frontend:** HTML, CSS, and vanilla JavaScript under `public/`.
- **Deployment:** Vercel with HTTPS/HSTS; GitHub repository integration for automatic deployments.

The `vercel-php` project is community-maintained and was archived on October 29, 2026. Its README documents `vercel-php@0.9.0` as PHP 8.5.x, `vercel-php@0.8.0` as PHP 8.4.x, `pdo_pgsql` and `curl` among included extensions, and Node.js 22.x. This project pins 0.9.0 to match the current README version table. This runtime is not officially supported by Vercel; see the fallback below.

## Project layout

```text
boardz/
  api/index.php                 One PHP front controller / serverless function
  api/php.ini                   Upload/time limits compatible with Vercel body limits
  src/                          PDO, database sessions, RBAC, CSRF, Storage, payment helpers
  public/                       Static pages and browser assets
    assets/css/style.css
    assets/js/app.js
    router.php                  PHP built-in server router for local development
    index.html, explore.html, listing.html, checkout.html,
    trips.html, saved.html, messages.html, host.html, admin.html,
    auth.html, receipt.html
  supabase/schema.sql           Tables, constraints, indexes, availability view
  supabase/rls.sql              RLS deny-all for public API roles
  supabase/seed.sql             Deterministic seed data (100+ rows per table)
  supabase/storage_setup.sql    Private/public bucket setup
  docs/DOCUMENTATION.md         Course documentation and setup guide
  docs/ERD.md                   Entity relationship diagram
  docs/sql_joins_demo.sql       Six real SQL JOIN examples
  docs/transactions_demo.sql    Two-session lock + exclusion + rollback demo
  tests/                         Local syntax and smoke-test helpers
  vercel.json
  .vercelignore
  .env.example
```

## Quick local start

1. Install **Node.js 22**, PHP 8.5 (8.4 is also acceptable for local compatibility), and the PHP extensions `pdo_pgsql`, `curl`, and `fileinfo`.
2. Create a Supabase project. Run `supabase/schema.sql`, `supabase/rls.sql`, `supabase/seed.sql`, and `supabase/storage_setup.sql` in that order in the Supabase SQL Editor.
3. Copy `.env.example` to `.env` and fill in the Supabase **session pooler** values. Never commit `.env`.
4. Export the environment values in your shell and start the local PHP server:

   ```bash
   set -a
   . ./.env
   set +a
   php -S localhost:8000 -t public public/router.php
   ```

   Open `http://localhost:8000`. The PHP built-in server fallback uses the small router at `public/router.php` so `/api/*` is routed to `api/index.php`.

5. To test with Vercel's local environment instead, install the Vercel CLI, link the project, pull the environment variables, then run `vercel dev`:

   ```bash
   npm install
   npm i -g vercel
   vercel login
   vercel link
   vercel env pull .env.local
   vercel dev
   ```

   `vercel dev` requires PHP installed locally and Node.js 22. The environment file is ignored by Git.

> **Local tool limitation observed during this build:** the PHP CLI available in the build workspace was PHP 8.4.24, but it did not have `pdo_pgsql` or `curl` installed. PHP lint and JavaScript syntax checks are possible there; live PostgreSQL/session/Storage checks must run in the Vercel PHP runtime or in a local PHP installation with those extensions enabled.

## Environment variables

Set these in Vercel **Project → Settings → Environment Variables** (Production, Preview, and Development as applicable):

| Variable | Value |
|---|---|
| `DB_HOST` | Supabase Supavisor **session pooler host**, not the direct database host |
| `DB_PORT` | `5432` |
| `DB_NAME` | Usually `postgres` |
| `DB_USER` | `postgres.<project-ref>` |
| `DB_PASSWORD` | Supabase database password |
| `SUPABASE_URL` | `https://<project-ref>.supabase.co` |
| `SUPABASE_SERVICE_ROLE_KEY` | Server-side service-role key; never expose in browser code |
| `APP_SECRET` | At least 32 random characters; used to HMAC-sign receipt reference values |
| `CRON_SECRET` | Long random secret checked by `/api/cron/cleanup` |

The PHP connection string is built at runtime as `pgsql:host=...;port=5432;dbname=postgres;sslmode=require;connect_timeout=5`. Session mode is chosen because prepared statements and multi-statement transactions must stay on a normal pooled session. Do not substitute the direct Supabase database hostname unless the project has a supported IPv4 route and the networking has been tested. Do not use transaction pooler port 6543 with this native-prepared-statement configuration.

## Useful routes

- `/api/health` — database and schema readiness check.
- `/api/auth/csrf` — starts the database-backed session and issues the CSRF token.
- `/explore.html` — search and filter published listings.
- `/listing.html?id=<LST...>` — listing detail and live availability.
- `/checkout.html?reservation=<RSV...>` — simulated payment or COD checkout.
- `/trips.html` — renter trips and reservation records.
- `/host.html` — verified host dashboard.
- `/admin.html` — admin console and two-request booking-lock demo.
- `/receipt.html?id=<RCP...>` — printable receipt.

## Demo accounts

After running the seed SQL:

| Role | Email | Password |
|---|---|---|
| Admin | `admin@boardz.ph` | `BoardzDemo!2026` |
| Host | `host@boardz.ph` | `BoardzDemo!2026` |
| Renter | `renter@boardz.ph` | `BoardzDemo!2026` |

All three demo passwords are stored as PHP `PASSWORD_DEFAULT` hashes in `seed.sql`; the plaintext is documented here only for the classroom demonstration. Change/remove demo accounts before public launch.

## Payment simulation

GCash, Maya, and PayPal are demo providers behind `PaymentGateway`. For GCash/Maya, use a mobile number in `09XXXXXXXXX` format. OTP `123456` simulates payment success; any other value records a failed payment. No real payment is processed. COD creates a Reserved reservation and an immediate PENDING receipt. A host marks COD paid to move it to Confirmed and update the receipt to PAID.

## Reservation expiry and Vercel Cron

The included `vercel.json` schedule runs the protected cleanup route once a day at 00:00 UTC, which is compatible with the Vercel Hobby plan. Vercel Hobby scheduling has ±59-minute timing precision; Pro and Enterprise support per-minute precision. Therefore **the 24-hour hold deadline is enforced by the API's lazy-expiry checks on listing, availability, and trip reads**, not by assuming the Cron fires at the exact second. Cron is the periodic cleanup backstop for idle expired rows and old sessions. For hourly housekeeping, change the schedule to `0 * * * *` on a plan that supports that frequency. See [Vercel's current plan behavior](https://vercel.com/i/event-driven-architecture).

## GitHub group workflow

Use `main` as the protected deploy branch. Create short-lived branches such as `feature/availability-bar`, `feature/id-verification`, and `fix/csp-static-paths`; make focused commits using `feat:`, `fix:`, `docs:`, and `test:` prefixes; open a pull request; require one teammate to review and run the check commands; merge to `main` to trigger the Vercel production deployment. Store environment values only in Vercel, never in GitHub.

## If `vercel-php` is unreliable

The pinned runtime is the course-requested path, but its upstream repository is archived. If Vercel no longer builds the runtime or the deployed function lacks `pdo_pgsql`/`curl`, do not silently replace the stack or store credentials in the browser. The smallest fallback is to keep `public/` on Vercel and deploy the same PHP API (`api/` + `src/`) to a PHP 8.5 host with `pdo_pgsql` and `curl`; change the browser API base URL to that HTTPS API origin and add its origin to CSP/CORS deliberately. Keep Supabase as the database and Storage. Another possible fallback is Vercel's documented PHP container approach, but that changes the runtime packaging and should be discussed with the course instructor first.

## Quality checks

```bash
npm run check:js
npm run check:php
```

Then follow the end-to-end test plan in [`docs/DOCUMENTATION.md`](docs/DOCUMENTATION.md). SQL runtime validation, database concurrency, Supabase Storage uploads, and Vercel deployment require the external project credentials.
