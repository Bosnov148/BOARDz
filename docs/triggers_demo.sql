-- BOARDz PostgreSQL trigger demonstration.
-- Requires: an active admin, one verified renter, a verified host, a published listing,
-- and one message thread containing the two participants used below.
-- Replace placeholders with real IDs. The entire demonstration is rolled back at the end.

BEGIN;

SELECT set_config('boardz.actor_id', 'YOUR_ADMIN_USER_ID', true);
SELECT set_config('boardz.status_reason', 'Classroom trigger demonstration.', true);

-- ================= RESERVATION AUDIT TRIGGER =================
-- Choose future dates that do not overlap any active reservation for this listing.
INSERT INTO public.reservations (
  id, listing_id, renter_id, host_id,
  start_date, end_date, guests, months,
  monthly_rent, service_fee, total_amount, status, expires_at
) VALUES (
  'RSVTRIGGERDEMO20261204001',
  'YOUR_PUBLISHED_LISTING_ID',
  'YOUR_VERIFIED_RENTER_ID',
  'YOUR_LISTING_HOST_ID',
  CURRENT_DATE + 900,
  CURRENT_DATE + 930,
  1, 1,
  1000.00, 0.00, 1000.00,
  'On Hold', NOW() + INTERVAL '24 hours'
);

-- The trigger automatically records On Hold -> Reserved.
UPDATE public.reservations
SET status='Reserved', expires_at=NULL
WHERE id='RSVTRIGGERDEMO20261204001';

-- Expected: two audit rows (NULL -> On Hold, then On Hold -> Reserved).
SELECT id, reservation_id, old_status, new_status, changed_by, reason, changed_at
FROM public.reservation_status_log
WHERE reservation_id='RSVTRIGGERDEMO20261204001'
ORDER BY changed_at, id;

-- ================= UPDATED_AT TRIGGER =================
SELECT id, updated_at AS before_update
FROM public.listings WHERE id='YOUR_PUBLISHED_LISTING_ID';
UPDATE public.listings SET title=title WHERE id='YOUR_PUBLISHED_LISTING_ID';
SELECT id, updated_at AS after_update
FROM public.listings WHERE id='YOUR_PUBLISHED_LISTING_ID';

-- ================= MESSAGE ACTIVITY TRIGGER =================
-- The selected thread must contain both participants. The insert trigger updates
-- message_threads.last_message_at and fires the thread's updated_at trigger.
SELECT id, last_message_at AS before_message
FROM public.message_threads WHERE id='YOUR_MESSAGE_THREAD_ID';
INSERT INTO public.messages (id,thread_id,listing_id,from_user_id,to_user_id,body)
SELECT 'MSGTRIGGERDEMO20261204001',t.id,t.listing_id,t.participant_one_id,t.participant_two_id,
       'BOARDz database trigger demonstration message.'
FROM public.message_threads t
WHERE t.id='YOUR_MESSAGE_THREAD_ID';
SELECT id, last_message_at AS after_message, updated_at
FROM public.message_threads WHERE id='YOUR_MESSAGE_THREAD_ID';

-- ================= TEN-PHOTO LIMIT TRIGGER =================
-- The listing photo limit is enforced by trg_listing_photo_limit. To demonstrate it,
-- use a disposable listing with ten photos and attempt an 11th insert; PostgreSQL
-- should raise check_violation (23514). The test is intentionally left as a comment
-- because it requires ten actual Storage objects and valid object paths.

ROLLBACK;

-- Both counts should be zero because the test was rolled back.
SELECT COUNT(*) AS demo_reservations_remaining
FROM public.reservations WHERE id='RSVTRIGGERDEMO20261204001';
SELECT COUNT(*) AS demo_audit_rows_remaining
FROM public.reservation_status_log WHERE reservation_id='RSVTRIGGERDEMO20261204001';
SELECT COUNT(*) AS demo_messages_remaining
FROM public.messages WHERE id='MSGTRIGGERDEMO20261204001';
