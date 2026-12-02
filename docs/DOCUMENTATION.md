# BOARDz Project Documentation

**Project:** BOARDz — Curated Home Rentals and Reservations in Davao City  
**Platform:** Responsive web application  
**Backend:** PHP 8.5 (`vercel-php@0.9.0`)  
**Database:** Supabase PostgreSQL (Supavisor session pooler, port 5432)  
**Frontend:** HTML, CSS, vanilla JavaScript  
**Storage:** Supabase Storage REST API  
**Deployment target:** Vercel + GitHub auto-deploy  

> The application code and deployment configuration are prepared in this repository. A live production URL, real Supabase database connection, Storage upload, and GitHub/Vercel account setup have not been completed from this workspace because no credentials or connected project were provided. The instructions and tests below are the exact verification steps for the group.

## 1. System overview

BOARDz helps renters discover and reserve bedspaces, rooms, studios, apartments, houses, condos, boarding houses, and dormitories in Davao City. It keeps rental listings, verified host profiles, availability, reservations, payments, receipts, favorites, messages, and reviews in a relational PostgreSQL database. The browser is a presentation layer; authentication, permissions, availability, reservation status transitions, and payment records are enforced by PHP.

The legacy prototype used a single HTML page, `style.css`, 13 vanilla JavaScript modules, browser `localStorage`, plaintext passwords, a hardcoded admin account, and four legacy booking statuses. The new implementation keeps BOARDz and its main rental, favorite, messaging, host-listing, renter-booking, and admin capabilities, but replaces browser persistence and the booking/security model with server-side records.

### Main features

- Explore search by Davao location, check-in/out dates, guests, property type, budget, host verification, rating, and sort order.
- Listing details with photos, amenities, verified host label, ratings, reviews, and current/upcoming booked date ranges.
- Availability bar: server-computed green **Available** or red **Booked**. The date details are hidden until the bar is clicked. A Booked detail shows the latest current reservation end date and upcoming booked ranges.
- ID verification at registration: name, email, PH mobile, password, ID type/number, ID image, and selfie holding the ID. Only admin can approve/reject.
- Four reservation states only: **Confirmed**, **Reserved**, **On Hold**, **Cancelled**.
- Twenty-four-hour On Hold countdown, Vercel Cron cleanup, and lazy expiry when listing/reservation data is read.
- Simulated GCash/Maya/PayPal sandbox payment, COD, payment references, and printable receipts.
- My Trips, Saved, Messages, host dashboard, admin dashboard, reservation status audit log, and optional service-request table/API.

## 2. Roles and authorization

| Role | Explore | Reserve / pay / cancel own | Message / favorite / review | Manage own listings / incoming reservations | Verify IDs / manage all |
|---|---:|---:|---:|---:|---:|
| Guest | Yes | No | No | No | No |
| Renter (ID Verified) | Yes | Yes | Yes | No | No |
| Host (ID Verified) | Yes | Only as permitted by own account | Yes | Yes | No |
| Admin | Yes | Override | Yes | All listings/reservations | Yes |

The PHP API calls `require_user()`, `require_role()`, and `require_verified()` as applicable. Host endpoints compare the session user to `listings.host_id` or `reservations.host_id`. Renter endpoints compare the session user to `reservations.renter_id`. Admin-only endpoints call `require_role($pdo, ['admin'])`. These checks are server-side; hiding a button is not treated as authorization.

Unverified users can explore, but PHP rejects booking, listing publication, and messages until the user's `verification_status` is `Verified`. Admin accounts bypass end-user ID verification.

## 3. Architecture

```mermaid
flowchart LR
  B[Browser\nHTML / CSS / JavaScript] -->|HTTPS + JSON / multipart| V[Vercel\nStatic pages + PHP function]
  V -->|PDO pdo_pgsql\nTLS / session pooler 5432| P[(Supabase PostgreSQL)]
  V -->|Storage REST API\nservice role key server-side| S[(Supabase Storage)]
  C[Vercel Cron\nDaily cleanup] -->|Secret header| V
```

- Static pages are in `/public` and are served by Vercel routing.
- Every `/api/*` URL is rewritten to the single `api/index.php` and `api/php.ini` front controller. The request path is dispatched inside PHP.
- PHP code is separated into `/src`: PDO, custom session handler, CSRF/RBAC/validation, Storage REST helper, and simulated payment gateway.
- PostgreSQL is accessed via `PDO` native prepared statements. The Supabase **session-mode** pooler on port `5432` is used. `sslmode=require` is set in the DSN.
- Uploaded ID photos/selfies go to the private `id-verifications` bucket. Listing images go to public `listing-photos`. Files are never moved into the project directory.
- Session data is stored in `php_sessions` using `session_set_save_handler`; no PHP file sessions or sticky memory are required.
- `api/php.ini` caps individual uploads at 3 MB and whole multipart requests at 4 MB (the app further caps combined uploaded image bytes at 3.5 MB). The runtime only reads deployed source files. It does not store user uploads or persistent state on the Vercel filesystem.

## 4. Database design and data dictionary

The source schema is [`../supabase/schema.sql`](../supabase/schema.sql); the relationship picture is [`ERD.md`](ERD.md).

| Table | Purpose | Important fields / constraints |
|---|---|---|
| `users` | Accounts and roles | Text `USR...` PK, unique email, PH mobile check, password hash, role, verification state, active flag |
| `id_verifications` | Identity submission and admin decision | Text `IDV...` PK, unique user and ID number, ID type, private Storage paths, status, review reason/admin/time |
| `listings` | Rental property records | Text `LST...` PK, host FK, category check, Davao address, monthly rent, guest capacity, publish state |
| `listing_photos` | Listing gallery assets | Text PK, listing FK, Storage path, cover/order |
| `amenities` | Amenity dictionary | Text PK, name, icon, category |
| `listing_amenities` | Listing-to-amenity many-to-many | Composite PK and FKs |
| `reservations` | Rental date holds and booked stays | Text `RSV...` PK, renter/host/listing FKs, date range, amount, four-state status, 24h expiry |
| `reservation_status_log` | Reservation audit history | Text `RSL...` PK, old/new state, actor, reason, timestamp |
| `payments` | Simulated online/COD attempts | Text `PAY...` PK, reservation FK, provider, method, amount, status, unique reference |
| `receipts` | Printable receipt records | Text `RCP...` PK, unique reservation, payment FK, unique receipt/reference, PAID/PENDING/REFUNDED |
| `reviews` | Post-stay renter feedback | Text `REV...` PK, unique reservation, listing/renter FKs, 1–5 rating |
| `favorites` | Renter saved places | Composite `(user_id, listing_id)` PK |
| `messages` | Listing-related messages | Text `MSG...` PK, listing/sender/recipient FKs, length-limited body, read flag |
| `service_requests` | Cleaning/maintenance/extra bed requests | Text `SRQ...` PK, reservation/requester FKs, New/In Progress/Done state |
| `sequences` | Atomic alphanumeric ID sequences | Sequence key and incrementing last value, updated in DB transaction |
| `login_attempts` | Brute-force login lockout | Email PK, failed attempt count up to 5, lock expiry |
| `php_sessions` | Stateless serverless session storage | Session ID PK, BYTEA serialized data, optional user FK, expiry/update time |

Every application table is enabled and forced for RLS in `rls.sql`; no policies are created for `anon` or `authenticated`. The PHP API uses the server-side Supabase database credentials, then applies role and ownership checks for every endpoint. The database connection uses the pooler `postgres.<project-ref>` account. Do not expose the database password or service-role key to client JavaScript.

### Seed data

`seed.sql` is re-runnable and uses `generate_series`. It inserts at least 100 rows in every application table and 220 records in both `reservations` and `payments` (plus corresponding receipts/status logs). It includes Davao barangays/streets, Philippine-style sample names, local mobile numbers, peso rents, varied reservation/payment states, and three demo users with PHP password hashes.

The demo accounts are:

| Role | Email | Password |
|---|---|---|
| Admin | `admin@boardz.ph` | `BoardzDemo!2026` |
| Host | `host@boardz.ph` | `BoardzDemo!2026` |
| Renter | `renter@boardz.ph` | `BoardzDemo!2026` |

The seed listing ID `LST20261202001` is the known first listing for the SQL examples. Seed listing photos use fixed public image URLs for demo presentation; newly uploaded listing photos use the public Supabase bucket. Seed verification paths are placeholders so the verification admin queue can be exercised, but uploaded user verification files are stored in the private bucket and opened only using signed URLs.

## 5. Reservation lifecycle and availability

Only **Confirmed**, **Reserved**, and **On Hold** records block dates. **Cancelled** records release dates. A renter-created hold remains On Hold until a host/admin accepts it; only then may the renter select online payment or COD. The allowed transition sequence is enforced server-side: only the host (or admin) can accept an On Hold request into Reserved. A renter cannot advance their own reservation by opening checkout; checkout is enabled only after host acceptance.

```text
On Hold ──host accepts──> Reserved ──successful online payment or host marks COD paid──> Confirmed
    └──────────────────────── renter / host / admin cancels ───────────────────────────────────────────────> Cancelled
Reserved ───────────────────────────────────────── renter / host / admin cancels ─────────────────────────> Cancelled
Confirmed ──────────────────────────────────────── renter / host / admin cancels ─────────────────────────> Cancelled
```

A new reservation uses a PDO transaction, locks its listing with `SELECT ... FOR UPDATE`, checks the requested date range against active reservations, inserts an On Hold record with a 24-hour expiry, writes `reservation_status_log`, and commits. The PostgreSQL `btree_gist` exclusion constraint `reservations_no_active_overlap` independently rejects overlapping active reservations. Pay/accept/cancel/COD-confirm/admin-override operations call `lock_reservation()` to lock rows in the same **listing → reservation** order as booking creation, then update the related payment/receipt records as required. Errors roll back. Admins can override any of the four reservation statuses; every override is logged and active-date overlaps are still rejected by PostgreSQL. A manual status override does not simulate a gateway payment.

The `listing_availability` view checks active reservations against `CURRENT_DATE`. It exposes `is_booked_now`, the latest current `available_again` date, and upcoming active ranges. The API calls lazy expiry before Explore, listing detail, Saved, My Trips, Host, and Admin reservation/listing dashboard reads. The Cron endpoint also expires holds and deletes old session rows.

## 6. API reference

All write requests require `X-CSRF-Token`, obtained through `/api/auth/csrf`. Authentication uses the `BOARDZSESSID` HttpOnly, Secure, SameSite=Lax cookie and the PostgreSQL-backed session handler. JSON requests use `Content-Type: application/json`; sign-up and photo upload use `multipart/form-data`.

| Method | Endpoint | Purpose / authorization |
|---|---|---|
| GET | `/api/health` | Check PDO connection, schema readiness, PHP version, required extensions |
| GET | `/api/auth/csrf` | Start server-side session and issue CSRF token |
| GET | `/api/auth/me` | Current user and CSRF token |
| POST | `/api/auth/register` | Register renter/host and submit two ID images |
| POST | `/api/auth/login` | Password verification and 5-failure / 15-minute lockout |
| POST | `/api/auth/logout` | Destroy database-backed session |
| GET | `/api/listings` | Search, filters, sort, pagination, availability and host/review data |
| GET | `/api/listings/{id}` | Published listing detail, photos, amenities, availability and reviews |
| POST | `/api/listings` | Verified host/admin creates listing and optional photos |
| PATCH | `/api/listings/{id}` | Verified owner/admin edits listing |
| DELETE | `/api/listings/{id}` | Verified owner/admin archives listing |
| GET | `/api/amenities` | Amenity filter/form options |
| GET | `/api/favorites` | Current user's saved listings |
| POST | `/api/favorites/{listingId}` | Save a listing (verified user) |
| DELETE | `/api/favorites/{listingId}` | Remove saved listing |
| GET | `/api/reservations` | Current user's or admin's reservation list with payment/receipt joins |
| POST | `/api/reservations` | Create On Hold reservation with row lock and overlap guard |
| POST | `/api/reservations/{id}/accept` | Host/admin moves On Hold to Reserved |
| POST | `/api/reservations/{id}/cancel` | Renter/host/admin cancels and simulates refund if paid |
| POST | `/api/payments/{reservationId}` | Simulated GCash/Maya/PayPal or COD checkout |
| POST | `/api/reservations/{id}/cod-paid` | Host/admin confirms a pending COD payment |
| GET | `/api/receipts/{id}` | Authorized receipt details |
| GET/POST | `/api/messages` | Inbox/thread read and verified participant send |
| POST | `/api/messages/read` | Mark a conversation read (CSRF-protected write) |
| PATCH/DELETE | `/api/messages/{id}` | Edit/delete permitted message |
| PATCH/DELETE | `/api/reviews/{id}` | Edit/delete permitted review |
| POST | `/api/reviews` | Renter review after Confirmed stay ends |
| GET/POST | `/api/service-requests` | Optional service request list/create |
| PATCH | `/api/service-requests/{id}` | Host/admin progresses a service request |
| GET | `/api/host/dashboard` | Verified host's listings, reservations, and stats |
| GET | `/api/admin/stats` | Admin dashboard counts and paid total |
| GET/PATCH | `/api/admin/verifications[/{id}]` | Paginated admin review queue with batched short-lived signed image URLs; approve/reject |
| GET/PATCH/DELETE | `/api/admin/users[/{id}]` | Admin user management / deactivate |
| GET | `/api/admin/listings` | Admin listing management list |
| GET/PATCH | `/api/admin/reservations[/{id}]` | Admin reservation list and audited status override; active-date exclusion still applies |
| GET | `/api/admin/payments` | Admin payment list |
| GET/POST | `/api/admin/stack-check` | Admin-only session persistence, `FOR UPDATE` rollback, and private Storage upload check |
| POST | `/api/admin/double-book-test` | Admin-only two-request row-lock/exclusion demonstration |
| GET | `/api/cron/cleanup` | Secret-protected Vercel Cron cleanup for expired holds/sessions |

## 7. Security controls

- Password registration calls `password_hash($password, PASSWORD_DEFAULT)`; login calls `password_verify()`.
- Five failed login attempts lock the email for 15 minutes. The custom session handler implements strict session-ID validation and refreshes expiration in PostgreSQL. Successful login clears the failure count.
- PHP uses prepared PDO statements for database input; user-controlled values are not concatenated into SQL. Sort choices map to fixed SQL fragments.
- Every state-changing browser request requires a CSRF token. Session cookie is HttpOnly, Secure, and SameSite=Lax.
- Custom `SessionHandlerInterface` reads/writes `php_sessions`; serialized session contents are stored as PostgreSQL BYTEA. Session ID is regenerated after login/registration.
- ID uploads must be genuine JPG/PNG according to `finfo`, no larger than 3 MB per image, and use random object names. Registration and listing-photo requests are capped at 3.5 MB combined to stay below Vercel’s 4.5 MB request-body limit. The private bucket has no public access. Admin links are short-lived signed URLs.
- Listing uploads use the public listing bucket. `src/security.php` provides the PHP `e()` / `htmlspecialchars()` helper for server-rendered output; the current static-page frontend uses its `esc()` helper before inserting API-sourced values into HTML templates.
- RLS is enabled on every application table with no anon/authenticated policies; PHP applies RBAC/ownership after connecting with its server-only credentials.
- HSTS, X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, and CSP are set in Vercel headers. HTTPS is provided by Vercel after deployment.
- No files are persisted to the Vercel filesystem. PHP only reads the temporary upload body and streams it to Supabase Storage via cURL.

## 8. Supabase and Vercel deployment

### Supabase setup

1. Create a Supabase project in a region suitable for the Philippines.
2. Open SQL Editor and run `supabase/schema.sql`.
3. Run `supabase/rls.sql`.
4. Run `supabase/seed.sql`; verify the count summary at the end. `users`, `listings`, `id_verifications`, `listing_photos`, `amenities`, `listing_amenities`, `favorites`, `messages`, `reviews`, `service_requests`, `sequences`, `login_attempts`, and `php_sessions` have at least 100 rows; `reservations`, `reservation_status_log`, `payments`, and `receipts` have at least 200 rows.
5. Run `supabase/storage_setup.sql` to create `id-verifications` (private) and `listing-photos` (public), each with a 3 MB per-file limit and JPG/PNG MIME allowlist. The PHP app additionally limits combined upload requests to 3.5 MB.
6. In Project Settings → Database → Connection string, choose **Session pooler**. Copy the pooler hostname and project-specific username. Set port `5432`, database `postgres`, user `postgres.<project-ref>`, and SSL required. Do not copy the direct host.
7. Copy the project URL and the service-role key for server environment variables only.

### GitHub + Vercel setup

1. Create a private or course-approved GitHub repository and push this project. Confirm `.env` is not tracked.
2. In Vercel, choose **Add New → Project**, import the GitHub repository, and keep the project root at the repository root. Framework preset can remain **Other**; `vercel.json` routes static files and the PHP function.
3. Under Project Settings → Environment Variables, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY`, `APP_SECRET`, and `CRON_SECRET` for Production and Preview as needed.
4. Deploy. Vercel serves the site over HTTPS and the HSTS response header is configured by `vercel.json`.
5. Open `https://<deployment-domain>/api/health`. Expected result: JSON containing `"ok": true`, `"database": "connected"`, and `"schema_ready": true`; `pdo_pgsql` and `curl` should be true in the deployed runtime.
6. Log in as the seeded admin and run the Stack Check instructions below. This verifies actual DB transaction/lock, session persistence, and Storage upload.
7. Test renter/host/admin flows and the responsive widths. Check the function logs for errors if a route fails.
8. `vercel.json` declares a daily Cron at `/api/cron/cleanup` (00:00 UTC) so it is compatible with Vercel Hobby. Set `CRON_SECRET` in Vercel. Vercel Cron invokes the endpoint with HTTP GET and sends `Authorization: Bearer <CRON_SECRET>`; the endpoint also accepts `X-Cron-Secret` for a controlled manual GET test. Hobby schedules have up to ±59 minutes of timing tolerance, while Pro/Enterprise support per-minute precision. The actual 24-hour hold deadline is enforced lazily by listing, availability, and trip API reads; Cron periodically cleans idle expired holds, old sessions, and stale login-attempt rows. For hourly housekeeping, use `0 * * * *` on a plan supporting that frequency. Confirm the Cron event appears in Vercel Logs and its JSON response reports expired holds and deleted sessions.

### Stack milestone verification

After deployment and after signing in as admin:

1. **Database pooler health:** open `/api/health`. Expect `ok=true`, `database=connected`, `schema_ready=true`; check `pdo_pgsql=true` and `curl=true`.
2. **Session in `php_sessions`:** open DevTools Network, call `GET /api/auth/csrf`, then use the admin session. From Admin → Stack Check, upload a small JPG/PNG test image. The endpoint stores a random marker in `$_SESSION` and closes. Call `GET /api/admin/stack-check` again. Expect `session_row_exists=true`, `session_marker` equal to the marker returned by the POST, and a `session_user_id` matching the admin. You can also query `SELECT id,user_id,expires_at FROM php_sessions WHERE user_id='USR20261202001' ORDER BY updated_at DESC;` in the Supabase SQL Editor.
3. **Transaction / row lock:** the same POST Stack Check opens a PDO transaction, runs `SELECT id FROM listings ORDER BY id LIMIT 1 FOR UPDATE`, and rolls back. It reports `row_lock=acquired_and_rolled_back`. For a visible two-session lock wait and exclusion violation, use Admin → **Double-book test** or the separate two-session instructions in `transactions_demo.sql`.
4. **Supabase Storage upload:** the Stack Check form uploads a JPG/PNG through PHP cURL to the private `id-verifications` bucket. Expect `private_upload_path` and a short-lived `private_signed_url`. Verify the object in Supabase Storage → `id-verifications/stack-probes/`. The URL should stop working after its 5-minute expiry.
5. **Failure indicators:** a missing extension is returned/logged as a runtime error; a database problem appears as a failed `/api/health`; a Storage problem appears in the Stack Check request with a safe error and a server log that contains only the Storage status/message, not the service key.

## 9. Test cases and expected results

| ID | Test | Expected result |
|---|---|---|
| T01 | Open `/api/health` | DB connected, schema ready, PHP extension flags true |
| T02 | Log in with seeded admin/host/renter | Session cookie is HttpOnly, Secure, SameSite=Lax; user returned without password hash |
| T03 | Fail login five times | Fifth failed attempt locks email for 15 minutes; valid login rejected during lock |
| T04 | Register without ID image/selfie | Request rejected; user is not created |
| T05 | Upload SVG, GIF, oversized JPG, or fake MIME | Rejected; only genuine JPG/PNG up to 3 MB accepted |
| T06 | Register with duplicate email or ID number | Unique constraint rejects duplicate |
| T07 | Explore as Guest | Published listings are visible; booking/messages/listing controls are blocked by PHP |
| T08 | Reserve while ID status is Pending Verification | API returns 403 with `ID_VERIFICATION_REQUIRED` |
| T09 | Reserve available dates as Verified renter | New On Hold reservation, 24-hour `expires_at`, and status log are created |
| T09a | Renter opens checkout while reservation is On Hold | No payment controls; renter must wait for host acceptance |
| T09b | Host accepts an On Hold reservation | Status becomes Reserved and checkout payment methods become available |
| T10 | Start a second reservation for overlapping dates | Conflict returned; no second active reservation is inserted |
| T11 | Open a listing with current On Hold/Reserved/Confirmed dates | Red Booked bar; dates hidden until click; expansion shows available-again date and ranges |
| T12 | Cancel an active reservation | Status becomes Cancelled; dates released; paid payment is marked Refunded |
| T13 | On Hold passes 24 hours | Cron or lazy expiry changes it to Cancelled and logs the transition |
| T14 | COD checkout | Reservation becomes Reserved; payment Pending; receipt immediately exists with COD wording |
| T15 | Host marks COD payment paid | Payment Paid; reservation Confirmed; receipt status PAID |
| T16 | Online OTP `123456` | Simulated payment Paid; reservation Confirmed; receipt available |
| T17 | Online wrong OTP | Payment Failed; reservation remains Reserved; renter can retry |
| T18 | Review before end date or without Confirmed reservation | Rejected by API |
| T19 | Review after Confirmed stay end date | Review inserted and aggregate rating changes |
| T20 | Admin approves/rejects verification | User and verification states update together; rejection reason required; queue paginates 12 records per page and signs that page's images concurrently |
| T21 | Host accesses another host's listing/reservation | PHP returns 403 |
| T22 | Submit a write request with missing/invalid CSRF | API returns 419 |
| T23 | Open Admin → Double-book test | Two simultaneous requests: exactly one succeeds and the other conflicts |
| T24 | Roll back the sample transaction in `transactions_demo.sql` | Test reservation count after rollback is zero |
| T25 | View receipt page and print | Printable page shows receipt number, reservation, listing/host/renter, dates, ₱ amount, method/reference, and status |
| T26 | Resize to 360 / 768 / 1280 px | Mobile nav/filter sheet/bottom reserve bar; tablet reflow; desktop sidebar/booking card |

## 10. Screenshot checklist for final submission

Capture real deployed screenshots (do not use mockups as proof of backend behavior):

1. Home hero with search and category chips.
2. Explore results with filters and sort dropdown.
3. Listing detail gallery, amenities, host badge, and rating.
4. Booked availability bar collapsed and expanded showing next available date.
5. Checkout steps with price summary and On Hold countdown.
6. Successful simulated GCash/Maya checkout and printable receipt.
7. COD receipt before payment and PAID receipt after host confirmation.
8. Renter My Trips (upcoming/past/cancelled) and Saved places.
9. Messages inbox and conversation.
10. Host dashboard with own listings and reservation actions.
11. Admin ID-verification queue with private signed ID/selfie URLs.
12. Admin dashboard, users/listings/reservations/payments tabs.
13. Double-book test showing one success and one conflict.
14. `/api/health` response and Supabase `php_sessions`/Storage proof.
15. Mobile screens at 360 px and desktop at 1280 px.

## 11. GitHub and Google Chat collaboration

### GitHub workflow

- `main`: reviewed and deployable branch; Vercel production auto-deploy.
- Feature branches: `feature/<scope>`; bug branches: `fix/<scope>`; docs: `docs/<scope>`.
- Make small commits: `feat: add ID verification`, `fix: release dates after cancellation`, `docs: update deployment steps`, `test: add overlap transaction demo`.
- Pull requests should include summary, files changed, screenshots, how to test, and known limitations. A teammate reviews before merge.
- Never commit `.env`, database password, service-role key, uploaded IDs, `node_modules`, or vendor files.

### Google Chat space

Create one Google Chat space named **BOARDz – Development Team**. This is a suggested name; actual members and role assignments were not provided in the project archive and should be filled in by the group.

Suggested roles to assign:

| Team role | Responsibility | Tracking |
|---|---|---|
| Project lead / integrator | Requirements, Vercel/GitHub coordination, final review | Task board + weekly milestones |
| Database / security lead | Supabase schema, seed, RLS, indexes, ERD, SQL demos | DB checklist and SQL review thread |
| PHP backend lead | API routes, sessions, RBAC, booking transaction, payments, Storage | API task list and PR links |
| Frontend lead | Responsive pages, forms, filters, cards, booking checkout | UI checklist and screenshots |
| QA / documentation lead | Test cases, evidence screenshots, final documentation | Test matrix with Pass/Fail and evidence links |

Use Chat space threads for `Announcements`, `Backend/API`, `Frontend/UI`, `Database/Supabase`, `QA & Screenshots`, and `Deployment`. Pin the latest deployment URL, test account credentials, and task-board link; keep actual secrets out of Chat. Track work in GitHub Issues/Projects or a shared task sheet, and post a short status update after every merged PR.

## 12. Course rubric-to-file checklist

| Requirement | Main implementation evidence |
|---|---|
| PHP backend / vercel-php | `api/index.php` and `api/php.ini`, `src/*.php`, `vercel.json`, README |
| Supabase PostgreSQL via PDO | `src/db.php`, `composer.json`, `.env.example` |
| One API router / static pages | `api/index.php` and `api/php.ini`, `vercel.json`, `public/*.html` |
| No local file writes | `src/storage.php` and upload routes |
| DB-backed PHP sessions | `src/session_handler.php`, `php_sessions` schema |
| Secrets in environment | `.env.example`, README deployment instructions |
| RLS deny-all / PHP RBAC | `supabase/rls.sql`, `src/security.php`, API checks |
| CRUD / relationships | `api/index.php`, `src/security.php`, `supabase/schema.sql` |
| 5+ JOIN examples | `docs/sql_joins_demo.sql`, UI API query joins |
| Prepared statements / input validation | `api/index.php`, `src/db.php`, `src/security.php` |
| CSRF / secure cookies / lockout | `src/security.php`, `src/session_handler.php`, login API |
| Reservation status transitions and audit | `api/index.php`, `src/security.php`, `reservation_status_log` schema |
| SELECT FOR UPDATE / exclusion / rollback | reservation endpoints, schema exclusion constraint, `docs/transactions_demo.sql`, Admin test |
| Password hashing | registration/login endpoints, `seed.sql` hashes |
| Alphanumeric IDs / sequences | `new_id()` in `src/security.php`, `sequences` schema |
| 100+ seed rows per table / 200+ reservations/payments | `supabase/seed.sql` |
| Availability bar / hidden date details | `listing_availability` view, listing API, `public/assets/js/app.js` |
| Explore rename | public nav/footer/route labels, README/docs |
| ID verification | auth page, Storage functions, Admin Verifications API |
| Online sandbox and COD / receipts | `src/payments.php`, payment and receipt routes, checkout/receipt pages |
| Booking-site UI / responsive layout | `public/assets/css/style.css`, `public/assets/js/app.js` |
| GitHub and Google Chat workflow | README and this documentation |
| Screenshots and deployment | checklist in this documentation; real evidence to capture after deploy |

## 13. Known limitations to resolve before real-world use

- The online payment providers are simulations only; no real money is charged. Replace `SimulatedPaymentGateway` with an approved gateway implementation only after the course scope permits it.
- Seed ID/photo paths are placeholders; only new sign-ups upload real private images. Do not treat demo identities as real verification evidence.
- The first milestone and end-to-end integration must be run using a real Supabase project and a deployed runtime. This build workspace lacked `pdo_pgsql` and `curl`, and did not have external credentials.
- `vercel-php` is archived and community-maintained. If its build or extensions fail on Vercel, use the fallback plan in README rather than weakening DB or Storage security.
- This is a course demonstration implementation, not yet a production rental marketplace. Before public launch, add operational monitoring, support workflows, gateway/legal review, rate limiting, content moderation, backup policy, privacy notice, and a formal security review.
