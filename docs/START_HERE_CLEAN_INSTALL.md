# BOARDz clean installation — start here (no email OTP)

This guide is for a brand-new Supabase project in Singapore. It leaves the older BOARDz project untouched.

## What the fresh seed creates

- 1 initial administrator
- 2 synthetic demo hosts
- 2 synthetic demo renters
- 4 sample Davao rental listings owned by the demo hosts
- 12 illustrative stock-photo URL records
- 20 standard amenities

Demo profiles are fictional classroom accounts. Their email addresses are login identifiers, not monitored inboxes, and they do not represent real verified people. The sample properties are illustrative and are not confirmed vacancies.

## 1. Create Supabase

1. Open https://supabase.com/dashboard.
2. Create a new project named `BOARDz-CLEAN`.
3. Save the database password securely.
4. Select Southeast Asia (Singapore), region `ap-southeast-1`.
5. Wait until the project is ready.

## 2. Create the database

In Supabase → SQL Editor, run these four files, one at a time and in this exact order:

1. `supabase/schema.sql`
2. `supabase/rls.sql`
3. `supabase/seed.sql`
4. `supabase/storage_setup.sql`

For a brand-new database, do not run `upgrade_messaging_photos_triggers.sql`, `remove_email_otp.sql`, `reset_precheck_keep_admin.sql`, or `reset_demo_data_keep_admin.sql`.

The fresh schema already includes messaging threads, reservation audit triggers, timestamps, message activity, the 10-photo limit trigger, notifications, listing reports, and listing view metrics. Registration email OTP is not included.

For an existing database created from an earlier BOARDz schema, back it up and run `supabase/upgrade_notifications_reports_analytics.sql` once. Do not run that migration on a fresh database created from the current `schema.sql`.

Verify seed data in SQL Editor:

```sql
SELECT role, COUNT(*) AS accounts FROM public.users GROUP BY role ORDER BY role;
SELECT COUNT(*) AS listings FROM public.listings;
SELECT COUNT(*) AS photos FROM public.listing_photos;
SELECT COUNT(*) AS amenities FROM public.amenities;
```

Expected: 1 admin, 2 hosts, 2 renters, 4 listings, 12 illustrative photo records, and 20 amenities.

## 3. Check Storage

Supabase → Storage should contain:

- `id-verifications` — private
- `listing-photos` — public

Do not make the ID verification bucket public.

## 4. Configure Vercel

Open Vercel → BOARDz → Settings → Environment Variables. Set these server-side variables for Production:

| Variable | Value |
|---|---|
| `DB_HOST` | Exact Supabase session-pooler hostname |
| `DB_PORT` | `5432` |
| `DB_NAME` | `postgres` |
| `DB_USER` | Exact `postgres.<project-ref>` session-pooler username |
| `DB_PASSWORD` | New Supabase database password |
| `SUPABASE_URL` | New project's Project URL |
| `SUPABASE_SERVICE_ROLE_KEY` | New project's server-side key |
| `APP_SECRET` | Random secret, at least 32 characters |
| `CRON_SECRET` | Different random secret, at least 32 characters |

There are no `RESEND_*` variables because registration does not send email OTP. `APP_SECRET` remains required for simulated payment receipt references.

Get database connection information from Supabase → Connect → Session pooler. Use port `5432`, database `postgres`, SSL, and the exact host/user shown by Supabase. The Supabase API URL and service-role credential must come from the same project.

## 5. Update GitHub and deploy

1. Extract the ZIP and open the inner `boardz` folder.
2. Copy its contents into your existing local BOARDz repository folder.
3. Preserve the hidden `.git` folder.
4. Run `npm run check:js`.
5. Run `git status`, `git add .`, `git commit -m "feat: remove registration email OTP"`, then `git push origin main`.
6. Open Vercel → BOARDz → Deployments and wait for the latest Production deployment to show `Ready`.

## 6. Registration without email OTP

A new renter or host fills out the registration form, selects a password, and uploads an ID photo plus a selfie holding the ID. PHP validates the fields, hashes the password, validates genuine JPG/PNG uploads, uploads both images to the private bucket, inserts the user and ID-verification records in a transaction, and starts the session. The account is immediately created with `Pending Verification`; an administrator must approve the ID before restricted features are available.

Email addresses are not independently verified. This is the trade-off of removing email OTP. A user could enter an email address they do not own. Keep the ID review and account restrictions enabled.

## 7. Demo accounts

See `docs/INITIAL_ADMIN_ACCOUNT.md` for the admin, demo host, and demo renter credentials. Change the initial administrator password before public use. Demo accounts are only for classroom demonstrations.

## 8. Test the deployment

1. Open `https://YOUR-BOARDZ-DOMAIN/api/health`.
2. Check `database: connected`, `schema_ready: true`, and `storage_configured: true`.
3. Register a new test user with two small JPG/PNG images.
4. Confirm the API returns HTTP 201 and the user appears in Admin → Users.
5. Confirm the ID submission appears in Admin → Verifications.
6. Approve the ID and test renter/host messaging, 10-photo upload, reservation, and trigger audit.
7. Test the header notification control after a message or reservation event.
8. Submit a listing report and review it in Admin → Reports.
9. Check host analytics after generating listing views, inquiries, reservations, and a simulated paid transaction.
10. Review the Privacy, Terms, and Rental Guidelines pages. They are starter drafts and must be completed and reviewed before public launch.

The health endpoint checks configuration and database reachability; it does not prove a file upload works. Test a real registration/photo upload separately.

## Existing database that previously had email OTP

If you already created a database using the older OTP schema, deploy the no-email-OTP application and, during a maintenance window, run `supabase/remove_email_otp.sql`. That migration drops the pending OTP table and the old `email_verified_at` column. Do not run it on a fresh database created from this no-OTP schema.
