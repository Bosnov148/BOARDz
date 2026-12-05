# BOARDz — Complete Beginner Setup Guide (Singapore, no email OTP)

This guide starts from the beginning. It assumes Windows and no prior database experience. Keep your old Supabase project untouched; use a new project called `BOARDz-CLEAN`.

## What you need

- Supabase account
- Existing GitHub account and `Bosnov148/BOARDz` repository
- Existing Vercel account connected to GitHub
- Windows computer, browser, Git for Windows, Node.js 22, and optionally Visual Studio Code

You do not need PHP installed locally just to deploy. Vercel runs the PHP functions.

## Part 1 — Download the files

1. Download the latest BOARDz no-email-OTP ZIP.
2. Right-click the ZIP in Downloads and choose Extract All.
3. Open the inner `boardz` folder. It is the project root because it contains `vercel.json`, `api/`, `src/`, and `public/`.
4. Keep a copy of your old local BOARDz folder. Preserve the hidden `.git` folder in the existing GitHub repository.

## Part 2 — Create Supabase in Singapore

1. Open https://supabase.com/dashboard.
2. Click New Project.
3. Name it `BOARDz-CLEAN`.
4. Create and save a strong database password.
5. Select Southeast Asia (Singapore), `ap-southeast-1`.
6. Choose the Free plan if available and create the project.
7. Wait for it to become ready.

Do not delete the old Supabase project. Supabase project regions cannot be changed later.

## Part 3 — Create the database

1. Open `BOARDz-CLEAN` and select SQL Editor.
2. Click New Query.
3. Open `supabase/schema.sql` in VS Code or Notepad. Press Ctrl+A, Ctrl+C, paste it into SQL Editor, then click Run.
4. Repeat for `supabase/rls.sql`, `supabase/seed.sql`, and `supabase/storage_setup.sql`, in that order.
5. Do not run old-database upgrade or reset scripts on a fresh database.

The seed should create 1 admin, 2 demo hosts, 2 demo renters, 4 illustrative Davao listings, 12 photo URL records, and 20 amenities.

## Part 4 — Check Storage

Open Supabase → Storage. Confirm:

- `id-verifications` is Private.
- `listing-photos` is Public.

Keep ID images private.

## Part 5 — Get Supabase credentials

1. In Supabase, click Connect.
2. Select Session pooler and URI.
3. Copy the exact hostname and username shown. Use port `5432` and database `postgres`.
4. Copy your database password from the secure place where you saved it.
5. Copy the new project's Project URL from Connect or API settings.
6. Copy the server-side service-role credential from API Keys.
7. Make sure every value belongs to `BOARDz-CLEAN`, not the old project.
8. Never share or commit the password or service-role key.

## Part 6 — Configure Vercel

1. Open https://vercel.com/dashboard.
2. Select the existing `boardz` project.
3. Open Settings → Environment Variables.
4. Add/update these nine Production variables:

| Name | Value |
|---|---|
| `DB_HOST` | Exact new session-pooler hostname |
| `DB_PORT` | `5432` |
| `DB_NAME` | `postgres` |
| `DB_USER` | Exact `postgres.<new-project-ref>` username |
| `DB_PASSWORD` | New Supabase database password |
| `SUPABASE_URL` | New Project URL |
| `SUPABASE_SERVICE_ROLE_KEY` | New project's server-side credential |
| `APP_SECRET` | Random secret of at least 32 characters |
| `CRON_SECRET` | A different random secret of at least 32 characters |

Generate each random secret with Node.js in PowerShell:

```powershell
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"
```

Run it twice. Do not put secrets in JavaScript, SQL, screenshots, or GitHub.

There are no `RESEND_API_KEY` or `RESEND_FROM` variables. BOARDz does not send registration email OTP. Keep `APP_SECRET`; the simulated payment receipts use it.

The provided Vercel configuration selects Singapore function region `sin1`, matching Supabase Singapore.

## Part 7 — Update GitHub

1. Copy the contents of the extracted inner `boardz` folder into your existing local BOARDz repository folder.
2. When Windows asks, replace the project files.
3. Do not delete the hidden `.git` folder.
4. Open the repository in VS Code and select Terminal → New Terminal.
5. Run:

```powershell
npm run check:js
git status
git add .
git commit -m "feat: remove registration email OTP"
git push origin main
```

Do not commit `.env` or credentials.

## Part 8 — Deploy

1. Open https://vercel.com/bosnov148/boardz/deployments.
2. Find the newest deployment.
3. Wait until it shows Ready and Production.
4. Open Visit to load the updated website.

## Part 9 — Test

1. Visit `https://YOUR-BOARDZ-DOMAIN/api/health`.
2. Confirm the database is connected, schema is ready, and storage configuration is present.
3. Log in using the initial Admin or demo Host/Renter credentials in `docs/INITIAL_ADMIN_ACCOUNT.md`.
4. Register a new test renter using a new email, a strong password, an ID photo and a selfie holding the ID.
5. Registration should return HTTP 201 JSON without sending any email code. The new account should be `Pending Verification`.
6. As Admin, open Verifications and approve the ID.
7. Test pre-booking renter-to-host messages, support inbox, property photo upload (1–10), booking, simulated payment, and trigger status history.
8. Test the notification bell using a second account: send a message or create/update a reservation, then check the recipient's notification list.
9. Submit a test listing report from a verified account and review it in Admin → Reports.
10. Open the host dashboard and confirm listing views, inquiries, and payment totals appear after test activity.
11. Open the Privacy, Terms, and Rental Guidelines footer pages. Review and complete all policy drafts before public launch.

## How registration works now

The registration form submits once to `POST /api/auth/register`. PHP validates all fields and files, hashes the password with `password_hash()`, uploads ID/selfie images to private Supabase Storage, inserts the user and ID-verification rows in a database transaction, then starts the session. A user row is created immediately after the required upload and database work succeeds. The account remains Pending Verification until Admin approves the ID.

**Security trade-off:** Email ownership is not independently checked. Users can type an email address they do not own. Password hashing, duplicate email checks, ID uniqueness checks, secure sessions, CSRF protection, login lockout, private ID Storage, and Admin ID review remain enabled.

## Separate payment demo code

The simulated payment checkout still shows the sandbox payment code `123456`. This is separate from registration email OTP, is not sent by email, and is retained for the course's simulated payment demonstration.

## Existing database that already has email OTP

If you previously ran the old email-OTP schema, deploy the new code and then run `supabase/remove_email_otp.sql` in Supabase during a maintenance window. It removes the old OTP table and `email_verified_at` column. Do not run it on a fresh database made from the updated schema.

## New feature migration for an existing Supabase database

If your current Supabase database was created before the notifications/reports/analytics upgrade, back it up first. Run `supabase/upgrade_notifications_reports_analytics.sql` once in the Supabase SQL Editor using the project connected to this Vercel deployment. This adds notification and report tables, listing view counts, and database triggers. It does not delete existing users, listings, reservations, or messages. For a brand-new database created from the current `schema.sql`, do not run this migration because those objects are already included.
