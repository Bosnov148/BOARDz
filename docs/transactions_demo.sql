-- BOARDz transaction and row-lock demonstration.
-- Use two separate psql/SQL Editor sessions. Seeded sample references:
-- listing: LST20261202001; host: USR20261202002; renter A: USR20261202021; renter B: USR20261202022.
-- Choose a future date pair that is not already reserved (2031-02-10 to 2031-03-10 is a demo range).

-- ========================= SESSION A =========================
-- A1. Begin one atomic booking transaction and lock the listing row.
BEGIN;
SELECT id, host_id, monthly_rent
FROM listings
WHERE id = 'LST20261202001'
FOR UPDATE;

-- A2. Check overlap while holding the listing lock. Expected: no row for the demo dates.
SELECT id, status, start_date, end_date
FROM reservations
WHERE listing_id = 'LST20261202001'
  AND status IN ('Confirmed','Reserved','On Hold')
  AND daterange(start_date,end_date,'[)') && daterange(DATE '2031-02-10',DATE '2031-03-10','[)');

-- A3. Insert a hold. The PHP API generates this alphanumeric ID from the sequences table.
INSERT INTO reservations
(id, listing_id, renter_id, host_id, start_date, end_date, guests, months,
 monthly_rent, service_fee, total_amount, status, expires_at)
SELECT 'RSVLOCKSESSIONA001', l.id, 'USR20261202021', l.host_id,
       DATE '2031-02-10', DATE '2031-03-10', 1, 1,
       l.monthly_rent, 350, l.monthly_rent + 350,
       'On Hold', NOW() + INTERVAL '24 hours'
FROM listings l WHERE l.id='LST20261202001';
-- Keep this transaction open while Session B attempts to lock the same listing.
-- Then commit:
COMMIT;

-- ========================= SESSION B =========================
-- B1. Run while Session A is still open. This SELECT waits for A's row lock.
BEGIN;
SELECT id FROM listings WHERE id='LST20261202001' FOR UPDATE;

-- B2. After A commits, this overlap check returns Session A's reservation.
SELECT id, status, start_date, end_date
FROM reservations
WHERE listing_id='LST20261202001'
  AND status IN ('Confirmed','Reserved','On Hold')
  AND daterange(start_date,end_date,'[)') && daterange(DATE '2031-02-10',DATE '2031-03-10','[)');
-- Do not insert a second reservation. If a second insert is attempted despite the check,
-- reservations_no_active_overlap rejects it with SQLSTATE 23P01 (exclusion_violation).
ROLLBACK;

-- ========================= EXCLUSION-CONSTRAINT CHECK =========================
-- This demonstrates the second guard independently of the PHP overlap query.
-- Run after Session A committed. The attempted overlapping row must fail with 23P01.
BEGIN;
INSERT INTO reservations
(id, listing_id, renter_id, host_id, start_date, end_date, guests, months,
 monthly_rent, service_fee, total_amount, status, expires_at)
SELECT 'RSVLOCKSESSIONB001', l.id, 'USR20261202022', l.host_id,
       DATE '2031-02-12', DATE '2031-03-12', 1, 1,
       l.monthly_rent, 350, l.monthly_rent + 350,
       'On Hold', NOW() + INTERVAL '24 hours'
FROM listings l WHERE l.id='LST20261202001';
ROLLBACK;

-- ========================= ROLLBACK CHECK =========================
-- A non-overlapping insert is visible inside this transaction, then disappears after rollback.
BEGIN;
INSERT INTO reservations
(id, listing_id, renter_id, host_id, start_date, end_date, guests, months,
 monthly_rent, service_fee, total_amount, status, expires_at)
SELECT 'RSVROLLBACKDEMO001', l.id, 'USR20261202023', l.host_id,
       DATE '2032-05-01', DATE '2032-06-01', 1, 1,
       l.monthly_rent, 350, l.monthly_rent + 350,
       'On Hold', NOW() + INTERVAL '24 hours'
FROM listings l WHERE l.id='LST20261202001';
SELECT COUNT(*) AS visible_inside_transaction FROM reservations WHERE id='RSVROLLBACKDEMO001'; -- expected 1
ROLLBACK;
SELECT COUNT(*) AS visible_after_rollback FROM reservations WHERE id='RSVROLLBACKDEMO001'; -- expected 0
