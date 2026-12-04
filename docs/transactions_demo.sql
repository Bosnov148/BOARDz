-- BOARDz transaction and row-lock demonstration for a CLEAN database.
-- This file contains no seeded IDs. Before running, create one verified host,
-- two verified renters, and one published listing through the application.
-- Replace all placeholders with those real IDs. Use two separate SQL Editor sessions.
-- Use future dates that do not overlap an active reservation.

-- Required values to replace in BOTH sessions:
-- YOUR_PUBLISHED_LISTING_ID
-- YOUR_VERIFIED_HOST_ID (must own the listing)
-- YOUR_RENTER_A_ID
-- YOUR_RENTER_B_ID

-- ========================= SESSION A =========================
-- A1. Begin one atomic booking transaction and lock the listing row.
BEGIN;
SELECT id, host_id, monthly_rent
FROM public.listings
WHERE id = 'YOUR_PUBLISHED_LISTING_ID'
  AND host_id = 'YOUR_VERIFIED_HOST_ID'
  AND status = 'Published'
FOR UPDATE;

-- A2. Check overlap while holding the listing lock. Expected: no row for the chosen dates.
SELECT id, status, start_date, end_date
FROM public.reservations
WHERE listing_id = 'YOUR_PUBLISHED_LISTING_ID'
  AND status IN ('Confirmed','Reserved','On Hold')
  AND daterange(start_date,end_date,'[)') && daterange(DATE '2031-02-10',DATE '2031-03-10','[)');

-- A3. Insert a temporary On Hold row. The trigger writes its initial audit row.
-- This is a classroom-only fixed ID; it is not an application-generated production ID.
INSERT INTO public.reservations
(id, listing_id, renter_id, host_id, start_date, end_date, guests, months,
 monthly_rent, service_fee, total_amount, status, expires_at)
SELECT 'RSVLOCKSESSIONA001', l.id, 'YOUR_RENTER_A_ID', l.host_id,
       DATE '2031-02-10', DATE '2031-03-10', 1, 1,
       l.monthly_rent, 350, l.monthly_rent + 350,
       'On Hold', NOW() + INTERVAL '24 hours'
FROM public.listings l
WHERE l.id='YOUR_PUBLISHED_LISTING_ID'
  AND l.host_id='YOUR_VERIFIED_HOST_ID'
  AND l.status='Published';
-- Keep this transaction open while Session B attempts to lock the same listing.
-- Then commit:
COMMIT;

-- ========================= SESSION B =========================
-- Run this while Session A is still open. The SELECT waits for A's row lock.
BEGIN;
SELECT id FROM public.listings WHERE id='YOUR_PUBLISHED_LISTING_ID' FOR UPDATE;

-- After A commits, this overlap check returns Session A's reservation.
SELECT id, status, start_date, end_date
FROM public.reservations
WHERE listing_id='YOUR_PUBLISHED_LISTING_ID'
  AND status IN ('Confirmed','Reserved','On Hold')
  AND daterange(start_date,end_date,'[)') && daterange(DATE '2031-02-10',DATE '2031-03-10','[)');
-- Do not insert a second reservation. A duplicate overlapping insert is also rejected
-- by reservations_no_active_overlap with SQLSTATE 23P01 (exclusion_violation).
ROLLBACK;

-- ========================= EXCLUSION-CONSTRAINT CHECK =========================
-- Run after Session A committed. The overlapping insert must fail with SQLSTATE 23P01.
BEGIN;
INSERT INTO public.reservations
(id, listing_id, renter_id, host_id, start_date, end_date, guests, months,
 monthly_rent, service_fee, total_amount, status, expires_at)
SELECT 'RSVLOCKSESSIONB001', l.id, 'YOUR_RENTER_B_ID', l.host_id,
       DATE '2031-02-12', DATE '2031-03-12', 1, 1,
       l.monthly_rent, 350, l.monthly_rent + 350,
       'On Hold', NOW() + INTERVAL '24 hours'
FROM public.listings l
WHERE l.id='YOUR_PUBLISHED_LISTING_ID'
  AND l.status='Published';
ROLLBACK;

-- ========================= ROLLBACK CHECK =========================
-- A non-overlapping insert is visible inside this transaction, then disappears after rollback.
BEGIN;
INSERT INTO public.reservations
(id, listing_id, renter_id, host_id, start_date, end_date, guests, months,
 monthly_rent, service_fee, total_amount, status, expires_at)
SELECT 'RSVROLLBACKDEMO001', l.id, 'YOUR_RENTER_B_ID', l.host_id,
       DATE '2032-05-01', DATE '2032-06-01', 1, 1,
       l.monthly_rent, 350, l.monthly_rent + 350,
       'On Hold', NOW() + INTERVAL '24 hours'
FROM public.listings l
WHERE l.id='YOUR_PUBLISHED_LISTING_ID'
  AND l.status='Published';
SELECT COUNT(*) AS visible_inside_transaction FROM public.reservations WHERE id='RSVROLLBACKDEMO001'; -- expected 1
ROLLBACK;
SELECT COUNT(*) AS visible_after_rollback FROM public.reservations WHERE id='RSVROLLBACKDEMO001'; -- expected 0

-- Remove Session A's committed classroom row when finished; this also cascades its audit log.
-- Run only after the demonstration is complete and no student needs the row:
-- DELETE FROM public.reservations WHERE id='RSVLOCKSESSIONA001';
