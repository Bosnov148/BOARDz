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
- My Trips, Saved, listing-based renter–host messages before or after reservation, an admin support inbox, host dashboard, admin dashboard, database-triggered reservation status audit, and optional service-request table/API.

### Explore interface and interaction design

The Explore screen uses the BOARDz editorial palette and a responsive filter system. On desktop, filters are displayed in a sticky sidebar; on mobile, the same form becomes a bottom sheet with a backdrop, a scrollable body, Escape/backdrop closing, and a fixed action footer. Search, barangay, price range, property type, guest capacity, stay dates, amenities, rating, verified-host filtering, sorting, result counts, removable chips, and pagination are connected to the existing PHP listing API. Price inputs and dual sliders synchronize while the user adjusts them. Quick-pick presets help users narrow results by budget, verified hosts, student-oriented searches, or guest capacity.

Explore cards also include an optional comparison selection. A user can compare up to three current results in a side-by-side modal covering rent, type, location, bedrooms, bathrooms, guest capacity, rating, host verification, and availability. This comparison is temporary browser state and is not persisted in PostgreSQL. The interaction details and exact tested breakpoints are documented in [`EXPLORE_UI_GUIDE.md`](EXPLORE_UI_GUIDE.md).

## 2. Roles and authorization

| Role | Explore | Reserve / pay / cancel own | Message / favorite / review | Manage own listings / incoming reservations | Verify IDs / manage all |
|---|---:|---:|---:|---:|---:|
| Guest | Yes | No | No | No | No |
| Renter (ID Verified) | Yes | Yes | Yes | No | No |
| Host (ID Verified) | Yes | Only as permitted by own account | Yes | Yes | No |
| Admin | Yes | Override | Yes | All listings/reservations | Yes |

The PHP API calls `require_user()`, `require_role()`, and `require_verified()` as applicable. ID-verified renters can initiate a listing conversation with its host before making a reservation; hosts can reply and may initiate a listing thread with a renter who has a reservation for that listing. The admin inbox is limited to support threads in which the administrator is a participant. Host endpoints compare the session user to `listings.host_id` or `reservations.host_id`. Renter endpoints compare the session user to `reservations.renter_id`. Admin-only endpoints call `require_role($pdo, ['admin'])`. These checks are server-side; hiding a button is not treated as authorization.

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

The source schema is [`../supabase/schema.sql`](../supabase/schema.sql); the relationship picture is [`ERD.md`](ERD.md). For existing projects, use the staged migration and reset process in [`UPGRADE_MESSAGING_RESET_PHOTOS.md`](UPGRADE_MESSAGING_RESET_PHOTOS.md).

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
| `message_threads` | Listing and admin support conversations | Text `CNV...` PK, type, optional listing, two participant FKs, subject and timestamps |
| `messages` | Individual messages in a thread | Text `MSG...` PK, thread FK, optional listing FK, sender/recipient FKs, length-limited body and read flag |
| `service_requests` | Cleaning/maintenance/extra bed requests | Text `SRQ...` PK, reservation/requester FKs, New/In Progress/Done state |
| `sequences` | Atomic alphanumeric ID sequences | Sequence key and incrementing last value, updated in DB transaction |
| `login_attempts` | Brute-force login lockout | Email PK, failed attempt count up to 5, lock expiry |
| `php_sessions` | Stateless serverless session storage | Session ID PK, BYTEA serialized data, optional user FK, expiry/update time |

Every application table is enabled and forced for RLS in `rls.sql`; no policies are created for `anon` or `authenticated`. The PHP API uses the server-side Supabase database credentials, then applies role and ownership checks for every endpoint. The database connection uses the pooler `postgres.<project-ref>` account. Do not expose the database password or service-role key to client JavaScript.

### Seed data

`seed.sql` inserts 20 canonical amenities, one pre-created active administrator (`admin@boardz.ph`), two synthetic demo host accounts, two synthetic demo renter accounts, and four sample Davao City listings owned by the two demo hosts. The sample listings have 12 remote illustrative stock-photo URLs. Demo users are pre-marked ID-verified only to allow classroom role demonstrations; they are not real people, do not have actual ID documents, and their emails are not monitored inboxes. Stock images are not confirmed rental properties. Fresh installation uses the four SQL files in order. The initial administrator and demo login credentials are in `docs/INITIAL_ADMIN_ACCOUNT.md`. New registrations submit the ID photo and selfie directly; email ownership is not independently verified, and Admin must review the ID. On an existing database, the reviewed reset script preserves the oldest active administrator and removes other demo/user-generated records. See `docs/UPGRADE_MESSAGING_RESET_PHOTOS.md` before performing the destructive reset.

## 5. Reservation lifecycle and availability

Only **Confirmed**, **Reserved**, and **On Hold** records block dates. **Cancelled** records release dates. A renter-created hold remains On Hold until a host/admin accepts it; only then may the renter select online payment or COD. The allowed transition sequence is enforced server-side: only the host (or admin) can accept an On Hold request into Reserved. A renter cannot advance their own reservation by opening checkout; checkout is enabled only after host acceptance.

```text
On Hold ──host accepts──> Reserved ──successful online payment or host marks COD paid──> Confirmed
    └──────────────────────── renter / host / admin cancels ───────────────────────────────────────────────> Cancelled
Reserved ───────────────────────────────────────── renter / host / admin cancels ─────────────────────────> Cancelled
Confirmed ──────────────────────────────────────── renter / host / admin cancels ─────────────────────────> Cancelled
```

A new reservation uses a PDO transaction, locks its listing with `SELECT ... FOR UPDATE`, checks the requested date range against active reservations, inserts an On Hold record with a 24-hour expiry, and commits. The PostgreSQL `boardz_log_reservation_status()` trigger automatically records the initial state and later status changes in `reservation_status_log`. The PostgreSQL `btree_gist` exclusion constraint `reservations_no_active_overlap` independently rejects overlapping active reservations. Pay/accept/cancel/COD-confirm/admin-override operations call `lock_reservation()` to lock rows in the same **listing → reservation** order as booking creation, then update the related payment/receipt records as required. Errors roll back. Admins can override any of the four reservation statuses; every override is logged and active-date overlaps are still rejected by PostgreSQL. A manual status override does not simulate a gateway payment.

The `listing_availability` view checks active reservations against `CURRENT_DATE`. It exposes `is_booked_now`, the latest current `available_again` date, and upcoming active ranges. The API calls lazy expiry before Explore, listing detail, Saved, My Trips, Host, and Admin reservation/listing dashboard reads. The Cron endpoint also expires holds and deletes old session rows.

## 6. API reference

All write requests require `X-CSRF-Token`, obtained through `/api/auth/csrf`. Authentication uses the `BOARDZSESSID` HttpOnly, Secure, SameSite=Lax cookie and the PostgreSQL-backed session handler. JSON requests use `Content-Type: application/json`; sign-up and photo upload use `multipart/form-data`.

| Method | Endpoint | Purpose / authorization |
|---|---|---|
| GET | `/api/health` | Check PDO connection, schema readiness, PHP version, required extensions |
| GET | `/api/auth/csrf` | Start server-side session and issue CSRF token |
| GET | `/api/auth/me` | Current user and CSRF token |
| POST | `/api/auth/register` | Validate details, hash password, upload ID/selfie, and create a pending renter/host account |
| POST | `/api/auth/login` | Password verification and 5-failure / 15-minute lockout |
| POST | `/api/auth/logout` | Destroy database-backed session |
| GET | `/api/listings` | Search, filters, sort, pagination, availability and host/review data |
| GET | `/api/listings/{id}` | Published listing detail, photos, amenities, availability and reviews |
| POST | `/api/listings` | Verified host/admin creates a Draft listing |
| POST | `/api/listings/{id}/photos` | Upload one photo per request; up to ten total JPG/PNG photos, 3 MB each |
| POST | `/api/listings/{id}/publish` | Publish a listing after at least one photo is uploaded |
| DELETE | `/api/listings/{id}/photos/{photoId}` | Remove an owned photo; published listings must retain one photo |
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
| GET | `/api/messages` | List the logged-in participant's inbox or fetch one thread |
| POST | `/api/messages/threads` | Create/reuse a listing thread (verified renter can initiate pre-booking) or admin support thread |
| POST | `/api/messages` | Send a message in a thread |
| POST | `/api/messages/read` | Mark a thread read (CSRF-protected write) |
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
4. Run `supabase/seed.sql`; it inserts 20 canonical amenities, one initial admin, two synthetic demo hosts, two synthetic demo renters, and four sample Davao listings owned by the demo hosts. The 12 sample gallery images are remote stock-photo URLs for layout demonstration, not actual user-uploaded property photos. See `docs/INITIAL_ADMIN_ACCOUNT.md` for all demo credentials and change the initial administrator password before public launch.
5. Run `supabase/storage_setup.sql` to create `id-verifications` (private) and `listing-photos` (public), each with a 3 MB per-file limit and JPG/PNG MIME allowlist. The PHP app additionally limits combined upload requests to 3.5 MB.
6. In Project Settings → Database → Connection string, choose **Session pooler**. Copy the pooler hostname and project-specific username. Set port `5432`, database `postgres`, user `postgres.<project-ref>`, and SSL required. Do not copy the direct host.
7. Copy the project URL and the service-role key for server environment variables only.

### GitHub + Vercel setup

1. Create a private or course-approved GitHub repository and push this project. Confirm `.env` is not tracked.
2. In Vercel, choose **Add New → Project**, import the GitHub repository, and keep the project root at the repository root. Framework preset can remain **Other**; `vercel.json` routes static files and the PHP function.
3. Under Project Settings → Environment Variables, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY`, `APP_SECRET`, `CRON_SECRET` for Production and Preview as needed. 
4. Deploy. Vercel serves the site over HTTPS and the HSTS response header is configured by `vercel.json`.
5. Open `https://<deployment-domain>/api/health`. Expected result: JSON containing `"ok": true`, `"database": "connected"`, and `"schema_ready": true`; `pdo_pgsql`, `curl`, and `curl_multi` should be true in the deployed runtime. `storage_configured` only confirms the required cURL functions and environment variables exist; a real Storage upload must still be tested using Admin → Stack Check.
6. Sign in with the pre-created administrator account (`admin@boardz.ph`) using the credentials in `docs/INITIAL_ADMIN_ACCOUNT.md`. The account is inserted by `seed.sql`, already has the `admin` role and `Verified` status, and does not require registration or manual promotion. For classroom testing, the seeded demo host and renter accounts in that file can be used to view the four sample host-owned listings. They are synthetic test fixtures, not real members. The stock photos are illustrative only. Then run Admin → Stack Check. This verifies DB transaction/lock, session persistence, and a private Storage upload.
7. Test renter/host/admin flows and the responsive widths. Check the function logs for errors if a route fails.
8. `vercel.json` declares a daily Cron at `/api/cron/cleanup` (00:00 UTC) so it is compatible with Vercel Hobby. Set `CRON_SECRET` in Vercel. Vercel Cron invokes the endpoint with HTTP GET and sends `Authorization: Bearer <CRON_SECRET>`; the endpoint also accepts `X-Cron-Secret` for a controlled manual GET test. Hobby schedules have up to ±59 minutes of timing tolerance, while Pro/Enterprise support per-minute precision. The actual 24-hour hold deadline is enforced lazily by listing, availability, and trip API reads; Cron periodically cleans idle expired holds, old sessions, and stale login-attempt rows. For hourly housekeeping, use `0 * * * *` on a plan supporting that frequency. Confirm the Cron event appears in Vercel Logs and its JSON response reports expired holds and deleted sessions.

### Stack milestone verification

After deployment and after signing in as admin:

1. **Database pooler health:** open `/api/health`. Expect `ok=true`, `database=connected`, `schema_ready=true`; check `pdo_pgsql=true`, `curl=true`, and `curl_multi=true`. `storage_configured=true` is a configuration check only; verify real Storage access with Stack Check.
2. **Session in `php_sessions`:** open DevTools Network, call `GET /api/auth/csrf`, then use the admin session. From Admin → Stack Check, upload a small JPG/PNG test image. The endpoint stores a random marker in `$_SESSION` and closes. Call `GET /api/admin/stack-check` again. Expect `session_row_exists=true`, `session_marker` equal to the marker returned by the POST, and a `session_user_id` matching the admin. You can also query `SELECT id,user_id,expires_at FROM php_sessions WHERE user_id='USR20261202001' ORDER BY updated_at DESC;` in the Supabase SQL Editor.
3. **Transaction / row lock:** the same POST Stack Check opens a PDO transaction, runs `SELECT id FROM listings ORDER BY id LIMIT 1 FOR UPDATE`, and rolls back. It reports `row_lock=acquired_and_rolled_back`. For a visible two-session lock wait and exclusion violation, use Admin → **Double-book test** or the separate two-session instructions in `transactions_demo.sql`.
4. **Supabase Storage upload:** the Stack Check form uploads a JPG/PNG through PHP cURL to the private `id-verifications` bucket. Expect `private_upload_path` and a short-lived `private_signed_url`. Verify the object in Supabase Storage → `id-verifications/stack-probes/`. The URL should stop working after its 5-minute expiry.
5. **Failure indicators:** a missing extension is returned/logged as a runtime error; a database problem appears as a failed `/api/health`; a Storage problem appears in the Stack Check request with a safe error and a server log that contains only the Storage status/message, not the service key.

## 9. Test cases and expected results

| ID | Test | Expected result |
|---|---|---|
| T00 | Register with a new email, password, ID photo and selfie | HTTP 201 JSON; user and ID-verification rows are created; no email service is called |
| T01 | Open `/api/health` | DB connected, schema ready, PHP extension flags true |
| T02 | Log in with the preserved/configured admin and separately registered verified renter/host accounts | Session cookie is HttpOnly, Secure, SameSite=Lax; user returned without password hash |
| T03 | Fail login five times | Fifth failed attempt locks email for 15 minutes; valid login rejected during lock |
| T04 | Register without ID image/selfie | Request rejected; user is not created |
| T05 | Upload SVG, GIF, oversized JPG, or fake MIME | Rejected; only genuine JPG/PNG up to 3 MB accepted |
| T06 | Register with duplicate email or ID number | Unique constraint rejects duplicate |
| T07 | Explore as Guest | Published listings are visible; booking and member-message controls are blocked by PHP |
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
| T24 | Roll back the sample transaction in `transactions_demo.sql` | Test reservation is removed by rollback |
| T25 | View receipt page and print | Printable receipt shows receipt number, reservation, listing/host/renter, dates, ₱ amount, method/reference, and status |
| T26 | Resize to 360 / 768 / 1280 px | Mobile nav/filter sheet/bottom reserve bar; tablet reflow; desktop sidebar/booking card |
| T27 | Verified renter opens a published listing and clicks Contact host before reserving | A listing thread is created/reused and appears in renter and host inboxes |
| T28 | Unverified renter attempts to start a listing conversation | PHP rejects it; no thread is created |
| T29 | Verified renter contacts BOARDz support | Support thread is created with the active admin; Admin → Messages displays it |
| T30 | Admin opens a private listing thread without being a participant | PHP denies access; admin sees only support threads where they participate |
| T31 | Change reservation status using a valid host/admin workflow | PostgreSQL trigger automatically inserts one reservation_status_log row with old/new status |
| T32 | Upload 1, 2, 3, 5, and 10 photos for test listings | Detail gallery adapts to the actual photo count and lightbox can navigate all photos |
| T33 | Attempt an 11th listing photo | Frontend/API/database guard rejects the upload |
| T34 | Remove current cover photo while other photos remain | The next image becomes the cover |
| T35 | Run reset script after backup and reviewing admin candidate | Exactly one active admin remains; no listings, reservations, messages, or demo transaction records; 20 amenities remain |
| T36 | Open Explore at 360 px, 768 px, and 1280 px | Layout adapts without horizontal page overflow; desktop shows sidebar and mobile exposes the filter-sheet button |
| T37 | Open mobile filters, scroll, close by button/backdrop/Escape | Bottom sheet opens above backdrop, filter content scrolls, and background scrolling is restored after closing |
| T38 | Change minimum/maximum price using number fields and sliders | Both controls stay synchronized; Show places submits the selected price bounds |
| T39 | Apply a filter, remove one active chip, then Clear all | Listing query and visible filter chips reflect each change |
| T40 | Use quick picks and sort options | Under ₱5,000, Verified hosts, Student-friendly, Family stays and sort choices update the query/result set |
| T41 | Select two or three listings and open Compare places | Side-by-side comparison shows the selected listings; a fourth selection is prevented |

## 10. Screenshot checklist for final submission

Capture real deployed screenshots (do not use mockups as proof of backend behavior):

1. Home hero with search and category chips.
2. Explore results with filters and sort dropdown.
2a. Mobile Explore filter sheet open, showing filter controls and bottom actions.
2b. Active filter chips and the Compare places panel with two or three listings selected.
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
| Password hashing and direct registration | `password_hash()` stores the password; the PHP registration endpoint creates the user and ID-verification rows after upload; login uses `password_verify()`; demo seed accounts are synthetic fixtures |
| Alphanumeric IDs / sequences | `new_id()` in `src/security.php`, `sequences` schema |
| Clean amenity catalogue plus classroom demo identities/listings | `supabase/seed.sql`, `docs/INITIAL_ADMIN_ACCOUNT.md` |
| Reset preflight and existing-data reset preserving one active admin | `supabase/reset_precheck_keep_admin.sql`, `supabase/reset_demo_data_keep_admin.sql` |
| Threaded messaging, reservation/status/message-activity/photo triggers, admin safeguard | `supabase/upgrade_messaging_photos_triggers.sql`, `supabase/schema.sql`, `api/index.php` |
| Ten listing photos and adaptive gallery | `/api/listings/{id}/photos`, `public/assets/js/app.js`, `public/assets/css/elegant.css` |
| Availability bar / hidden date details | `listing_availability` view, listing API, `public/assets/js/app.js` |
| Explore rename | public nav/footer/route labels, README/docs |
| ID verification | auth page, Storage functions, Admin Verifications API |
| Online sandbox and COD / receipts | `src/payments.php`, payment and receipt routes, checkout/receipt pages |
| Booking-site UI / responsive layout | `public/assets/css/style.css`, `public/assets/js/app.js` |
| GitHub and Google Chat workflow | README and this documentation |
| Screenshots and deployment | checklist in this documentation; real evidence to capture after deploy |

## 13. Known limitations to resolve before real-world use

- The online payment providers are simulations only; no real money is charged. Replace `SimulatedPaymentGateway` with an approved gateway implementation only after the course scope permits it.
- `seed.sql` intentionally includes four synthetic classroom demo accounts and four sample host-owned listings in addition to the pre-created admin and 20 amenities. They are not genuine users or verified rental properties. New users register directly with an ID photo/selfie upload and must pass Admin ID review; email ownership is not independently verified.
- The first milestone and end-to-end integration must be run using a real Supabase project and a deployed runtime. This build workspace lacked `pdo_pgsql` and cURL, and did not have external credentials.
- `vercel-php` is archived and community-maintained. If its build or extensions fail on Vercel, use the fallback plan in README rather than weakening DB or Storage security.
- This is a course demonstration implementation, not yet a production rental marketplace. Before public launch, add operational monitoring, support workflows, gateway/legal review, rate limiting, content moderation, backup policy, privacy notice, and a formal security review.


## Project update: messaging, triggers, data reset, photo galleries, and visual refresh

The later implementation package adds thread-based listing and support conversations, pre-reservation renter-to-host contact after ID verification, an admin-only support inbox, protection for the last active administrator, automatic PostgreSQL reservation audit, message activity, updated-timestamp, and photo-limit triggers, a clean amenity-only seed, a destructive reset script that preserves one active administrator, and an adaptive gallery supporting up to ten JPG/PNG images per listing. The clean editorial UI refresh is in `public/assets/css/elegant.css`. The full upgrade/reset procedure and post-deployment tests are in `UPGRADE_MESSAGING_RESET_PHOTOS.md`. These changes have been syntax-checked locally; they still require execution and end-to-end verification in the connected Supabase/Vercel project.


## Registration without email OTP

The current BOARDz build does not send email verification codes. `POST /api/auth/register` validates registration data, hashes the password with `password_hash()`, validates/uploads the ID photo and selfie into private Supabase Storage, inserts the user and ID-verification rows in a transaction, and starts the session. New registrations remain `Pending Verification` until Admin approval. This means the email address itself is not independently verified. The payment sandbox still uses its separate demo OTP `123456`; that code is not sent by email.


## Interactive Explore refresh

The Explore UI has an additional responsive interaction layer: desktop sticky filters, a mobile bottom-sheet filter panel, synchronized rent inputs/sliders, removable active filter chips, quick-pick filters, result counts, sorting, pagination, and temporary comparison of up to three listings. It uses the existing listings API query parameters and does not require a database migration. See `EXPLORE_UI_GUIDE.md`. Local UI checks use a mock API; live filtering must still be verified against the deployed Supabase/Vercel environment.
