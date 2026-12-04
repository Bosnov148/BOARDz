# BOARDz registration without email OTP

BOARDz no longer sends email verification codes during registration. The renter/host sign-up form submits the registration fields and two identity images directly to `POST /api/auth/register`.

The PHP API validates the full name, email format, Philippine mobile number, password policy, account type, ID type, and ID number. It checks duplicate email and ID records, validates the actual uploaded image MIME types with `finfo`, uploads the ID photo and selfie to the private `id-verifications` Storage bucket, inserts the user with `password_hash()`, inserts the `id_verifications` row in a PostgreSQL transaction, and starts a database-backed session.

Newly registered accounts start with `Pending Verification`. They can explore but cannot reserve, host, or message other users until an administrator approves their ID verification. Email addresses are not independently verified; users can enter an email address they do not own. This is a trade-off of removing email OTP. For a public production marketplace, consider adding another email ownership check later.

## New environment variables

No email provider is required. Remove `RESEND_API_KEY` and `RESEND_FROM` from Vercel. Keep `APP_SECRET` because the simulated payment reference generation uses it, as well as `CRON_SECRET` for the protected cleanup endpoint.

## Existing OTP database

If the project database already ran the previous OTP schema, deploy the new app and then run `supabase/remove_email_otp.sql` during a maintenance window. This drops pending OTP records and the `email_verified_at` column. For a brand-new database, simply run the updated `schema.sql`; do not run the removal migration.

## Payment demonstration OTP

The simulated online payment screen still uses the demonstration payment code `123456`. This is separate from registration email OTP and is retained to demonstrate the course-required sandbox payment flow. No email is sent for this payment code.
