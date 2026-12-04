# BOARDz Messaging, Trigger, Reset, and Photo Upgrade Guide

This guide describes the selected BOARDz changes and the exact database order for an **existing** deployed installation. It is intentionally separate from the fresh-install steps in `README.md`.

## Selected product decisions

- Preserve one administrator account and remove all other accounts.
- Remove demo listings, reservations, payments, receipts, reviews, favorites, conversations, ID submissions, service requests, sessions, and login-attempt rows.
- Preserve the schema, constraints, indexes, RLS, sequences, and a clean catalogue of 20 amenities.
- Allow an ID-verified renter to contact a listing's host before creating a reservation.
- Use a private admin support inbox. An admin can contact a renter/host through a support thread; the admin does not automatically see every private renter-host conversation.
- Allow up to 10 property photos per listing, at 3 MB per image. The first uploaded image is the cover image.
- Use a restrained, elegant visual theme: warm off-white surfaces, forest-green primary, sage accents, restrained brass/gold detail, editorial headings, rounded cards, and responsive layouts.

## 1. Back up before migrating or resetting

1. Open Supabase Dashboard → Database → Backups (or use the database export/backup facility available for the current plan). Save a backup outside the Supabase project.
2. Open Storage and back up/download any images that must be retained. The database reset script does not delete Storage objects.
3. Record the email of the administrator you intend to retain. The reset script automatically selects the **oldest active administrator**. Make sure that is the intended account and that you can log in to it before running the reset.
4. Do not paste secrets or ID images into source control or chat.
5. Run `supabase/reset_precheck_keep_admin.sql` and verify that the returned email is the administrator you intend to keep. If it is not, stop and update your active admin accounts before continuing.

## 2. Upgrade an existing database

In Supabase SQL Editor, run:

1. `supabase/upgrade_messaging_photos_triggers.sql`
2. `supabase/rls.sql` (re-apply deny-all RLS, including `message_threads`)

The migration creates `message_threads`, backfills legacy listing conversations to threads, adds the thread FK to messages, and installs the reservation audit, updated timestamp, and ten-photo limit triggers. It uses a transaction and aborts if an existing message cannot be assigned to a legacy listing thread. If the migration aborts, inspect the message rows before retrying; do not delete them to silence the exception.

After migration, verify the message backfill:

```sql
SELECT
  (SELECT COUNT(*) FROM public.messages) AS message_count,
  (SELECT COUNT(*) FROM public.messages WHERE thread_id IS NULL) AS messages_without_thread,
  (SELECT COUNT(*) FROM public.message_threads) AS thread_count;
```

`messages_without_thread` must be zero. Existing messages should remain visible in their migrated listing threads.

## 3. Review and run the data reset

Only after the backup and migration are verified, open `supabase/reset_demo_data_keep_admin.sql` and read it before execution.

What it does in one transaction:

- Finds the oldest active account with role `admin`.
- Stops with an exception and rolls back if no active admin exists.
- Deletes service requests, receipts, payments, reservation logs, reviews, favorites, messages, threads, reservations, listing-amenity links, listing photos, listings, ID verifications, PHP sessions, login-attempt rows.
- Deletes all users except the one preserved admin.
- Replaces the amenities catalogue with 20 clean canonical items.
- Retains the `sequences` table so IDs are not reused.

What it does **not** do:

- It does not drop/recreate tables, constraints, triggers, indexes, RLS, views, or Storage buckets.
- It does not delete objects from `id-verifications` or `listing-photos` Storage buckets.
- It does not change the retained administrator's email or password. It deletes all ID-verification rows (including any verification record attached to the retained admin) and all PHP sessions, so the administrator must sign in again after the reset. Admin access itself does not require an ID-verification row.

After reviewing, run it once. It ends with verification queries. Expected state: one user (the retained admin), zero listings/reservations/messages, and 20 amenities.

### Empty Storage objects after database reset

Because the reset only removes database paths, remove old objects separately after verifying your backup:

1. Supabase → Storage → `listing-photos` → select all old objects/folders and delete them.
2. Supabase → Storage → `id-verifications` → select all old objects/folders and delete them.
3. Do not delete the buckets themselves. Keep `listing-photos` public and `id-verifications` private.

If you want to retain a specific file, download it first and upload it again later with its new listing/user record.

## 4. Fresh database alternative

For a fresh database, do not run the upgrade migrations or destructive reset. Run `schema.sql`, `rls.sql`, `seed.sql`, and `storage_setup.sql`. The seed creates 20 amenities, the pre-created administrator, two synthetic demo hosts, two synthetic demo renters, and four illustrative host-owned Davao listings. Their photos are remote stock-photo URLs, not actual property photos uploaded by real people. See `docs/INITIAL_ADMIN_ACCOUNT.md` for all login credentials. The initial administrator is active, verified, and assigned the admin role; no manual promotion is required. New renter/host accounts register directly without email OTP and upload ID/selfie images for admin review.

## 5. Messaging workflow and permissions

### Listing conversation

- A renter must be logged in and ID verified.
- On a published listing, the renter clicks **Contact host**.
- The PHP API determines the host from the listing record; it does not trust a client-supplied host ID.
- A unique listing thread is created or reused for that renter/host/listing pair.
- The host sees the message in their inbox and can reply. A host may initiate a listing conversation with a renter when a reservation exists for that host/listing/renter pair.

### Support conversation

- A verified renter or host clicks **Contact BOARDz support**; PHP locates the active administrator and creates/reuses a support thread.
- Admin → Messages displays support threads in which that admin is a participant.
- Admin may start a support thread with an active renter or host using the admin support form.
- Admin cannot read or send through a private renter-host listing thread unless the admin is a participant in a support thread. This reduces unnecessary access to private member conversations.

### Security

The PHP API enforces authentication, verified status (for renter/host messaging), thread membership, admin support-only access, input length, and CSRF tokens. These checks must remain in PHP; hiding UI buttons is not security. Messages are stored in PostgreSQL. This implementation uses regular HTTP requests and does not depend on a realtime server or background daemon.

## 6. Database triggers

The following trigger functions are installed in `schema.sql` and the existing-database migration:

| Function | Trigger | Purpose |
|---|---|---|
| `boardz_log_reservation_status()` | `trg_reservation_status_audit` on reservations | Automatically records an initial reservation and each status change in `reservation_status_log`. |
| `boardz_touch_updated_at()` | `trg_users_updated_at`, `trg_listings_updated_at`, `trg_reservations_updated_at`, `trg_service_requests_updated_at`, `trg_message_threads_updated_at` | Sets `updated_at` to the database clock on update. |
| `boardz_update_message_thread_activity()` | `trg_message_thread_activity` on messages | Updates the parent conversation's `last_message_at` after each inserted message, keeping inbox sort order current. |
| `boardz_limit_listing_photos()` | `trg_listing_photo_limit` on listing_photos | Locks the parent listing and rejects an insert/move that would make the listing exceed ten photos. |

PHP starts a transaction and sets local PostgreSQL variables `boardz.actor_id` and `boardz.status_reason` before reservation inserts/status updates. The trigger reads these values. Direct SQL changes without that context still create an audit row, with a generic reason and a null actor.

### Trigger demonstration

1. Create a test reservation through BOARDz (or use an existing non-production test reservation).
2. Note its reservation ID and current status.
3. Use the Admin reservation override or host acceptance/payment flow to change the status.
4. Run:

```sql
SELECT id, reservation_id, old_status, new_status, changed_by, reason, changed_at
FROM public.reservation_status_log
WHERE reservation_id = 'YOUR_RESERVATION_ID'
ORDER BY changed_at;
```

A new row should appear automatically for each insert/status transition. Do not manually insert into `reservation_status_log` for this demonstration; the point is to show the trigger working. A rollback-based classroom SQL sample with placeholder IDs is available in `docs/triggers_demo.sql`.

## 7. Multiple property photos

- A new listing is saved as a Draft first.
- The host selects 1–10 JPG/PNG images.
- Each image is uploaded through its own PHP request to the public `listing-photos` bucket (3 MB maximum per image). This avoids sending a large bundle of full-size images in one serverless request.
- The first uploaded image is marked `is_cover=TRUE`; later images have increasing `sort_order`.
- A listing cannot be published without at least one photo.
- A database trigger enforces the maximum of ten even if an API check is bypassed.
- The host photo manager shows uploaded images, allows additions within remaining capacity, and allows removal. A published listing must retain at least one photo. If its cover is removed, the next photo becomes cover.
- The detail page gallery adjusts for the real photo count. It does not duplicate a photo just to fill an empty tile. For more than five images, it displays a five-tile preview and a `+N photos` indicator; the lightbox navigates the full image set.

## 8. UI design refresh

The `public/assets/css/elegant.css` file is loaded after the original base stylesheet across public pages. It introduces warm neutral backgrounds, forest-green action colors, sage surfaces, restrained warm-metal accents, editorial display headings, quieter borders/shadows, cleaner form controls, a structured inbox/thread layout, polished property-photo controls, and responsive rules for mobile screens. The BOARDz branding and existing rental-page structure remain.

## 9. Post-deployment test checklist

| Test | Steps | Expected result |
|---|---|---|
| Renter starts pre-booking chat | Log in as verified renter, open published listing, click Contact host | Listing conversation opens without a reservation |
| Host replies | Log in as the listing host in another browser/session | Thread appears in host Messages and reply reaches renter |
| Unverified restriction | Use pending renter and click Contact host | API rejects message creation; no thread/message is created |
| Renter support | Verified renter clicks Contact BOARDz support | Support thread appears for renter and admin |
| Admin support reply | Admin opens Admin → Messages and replies | Renter sees the reply; admin does not see unrelated private listing threads |
| Message authorization | Attempt to open a thread as a non-participant | API returns 403/404 and reveals no message body |
| Status trigger | Change reservation state through approved workflow | Exactly one new audit row appears for that transition |
| Updated-at trigger | Update a supported record | `updated_at` is refreshed by PostgreSQL |
| Photo count 1–10 | Create listings with 1, 2, 3, 5, and 10 photos | Each gallery layout shows the correct number/count; lightbox opens all photos |
| Photo cap | Try adding an 11th image | UI and database reject it |
| Cover fallback | Remove current cover while at least two photos remain | Next available photo becomes cover |
| Reset preflight | Run `reset_precheck_keep_admin.sql` | Shows the oldest active admin candidate and current row counts without changing data |
| Reset dry review | Read reset script and verify active admin candidate | No changes occur until the script is deliberately run |
| Reset result | Run reviewed reset after backup | One admin, zero demo listings/transactions/messages, 20 amenities |
| Storage cleanup | Delete old objects manually after backup | Buckets remain with correct visibility and are empty |

## 10. Limitations to state in project documentation

- The code and SQL migrations can be syntax/static checked in this workspace, but live Supabase execution and browser-role tests require the project's own credentials and deployment.
- Do not describe registration, message delivery, database triggers, Storage upload, or the reset as live-verified until the post-deployment tests above pass.
- The reset is destructive. It is packaged for manual review and execution; it has not been run against the user's Supabase database.


## Registration without email OTP

The fresh schema does not include email OTP. New renter/host registrations use `POST /api/auth/register`, which validates input, hashes the password, uploads the ID photo and selfie to private Storage, inserts the user and ID-verification rows in one database transaction, and starts the session. New accounts remain `Pending Verification` until Admin reviews their ID. Email ownership is not independently verified; this is the trade-off of removing registration email OTP.


For an existing database that already has the OTP schema, deploy the no-email-OTP application and run `supabase/remove_email_otp.sql` during a maintenance window to remove the pending old registration OTP table and the old `email_verified_at` column. Do not run that migration on a fresh database created from the updated schema.
