-- DESTRUCTIVE DATA RESET. REVIEW BEFORE RUNNING.
-- Preserves the oldest active administrator account and the 20 canonical amenities.
-- Removes all other accounts and all user-generated/demo transactional records.
-- Does NOT delete Storage objects; empty the two buckets manually after verifying backup.
-- Run only after backup and after applying upgrade_messaging_photos_triggers.sql if upgrading an existing database.

BEGIN;
DO $$
DECLARE
  keep_admin_id TEXT;
BEGIN
  SELECT id INTO keep_admin_id
  FROM public.users
  WHERE role='admin' AND is_active=TRUE
  ORDER BY created_at ASC, id ASC
  LIMIT 1;

  IF keep_admin_id IS NULL THEN
    RAISE EXCEPTION 'Reset stopped: no active admin account exists. Create/verify an admin first.';
  END IF;

  -- A single retained administrator is the only account that survives this reset.
  DELETE FROM public.notifications;
  DELETE FROM public.listing_reports;
  DELETE FROM public.service_requests;
  DELETE FROM public.receipts;
  DELETE FROM public.payments;
  DELETE FROM public.reservation_status_log;
  DELETE FROM public.reviews;
  DELETE FROM public.favorites;
  DELETE FROM public.messages;
  DELETE FROM public.message_threads;
  DELETE FROM public.reservations;
  DELETE FROM public.listing_amenities;
  DELETE FROM public.listing_photos;
  DELETE FROM public.listings;
  DELETE FROM public.id_verifications;
  DELETE FROM public.php_sessions;
  DELETE FROM public.login_attempts;
  DELETE FROM public.users WHERE id <> keep_admin_id;

  -- Replace the amenity reference catalogue with one clean, predictable set.
  -- listing_amenities and listings were removed above, so this does not orphan links.
  DELETE FROM public.amenities;

  INSERT INTO public.amenities (id,name,icon,category) VALUES
  ('AMT001','Wi-Fi','wifi','Connectivity'),
  ('AMT002','Air conditioning','snowflake','Comfort'),
  ('AMT003','Electric fan','fan','Comfort'),
  ('AMT004','Private bathroom','bath','Bathroom'),
  ('AMT005','Shared bathroom','bath','Bathroom'),
  ('AMT006','Water included','droplet','Utilities'),
  ('AMT007','Electricity included','zap','Utilities'),
  ('AMT008','Cooking allowed','utensils','Kitchen'),
  ('AMT009','Parking','car','Building'),
  ('AMT010','CCTV','camera','Safety'),
  ('AMT011','Laundry area','washing-machine','Utilities'),
  ('AMT012','Study desk','book-open','Furnishings'),
  ('AMT013','Bed frame','bed','Furnishings'),
  ('AMT014','Wardrobe / cabinet','archive','Furnishings'),
  ('AMT015','24-hour security','shield-check','Safety'),
  ('AMT016','Pet friendly','paw-print','Lifestyle'),
  ('AMT017','Balcony','sun','Lifestyle'),
  ('AMT018','Kitchenette','chef-hat','Kitchen'),
  ('AMT019','Elevator','arrow-up-down','Building'),
  ('AMT020','Swimming pool','waves','Lifestyle');

  -- Sequences are intentionally retained to avoid reusing an existing ID prefix.
  RAISE NOTICE 'BOARDz reset completed. Preserved administrator ID: %', keep_admin_id;
END $$;
COMMIT;

-- Verify what remains.
SELECT id, full_name, email, role, verification_status, is_active FROM public.users;
SELECT COUNT(*) AS listing_count FROM public.listings;
SELECT COUNT(*) AS reservation_count FROM public.reservations;
SELECT COUNT(*) AS message_count FROM public.messages;
SELECT COUNT(*) AS amenity_count FROM public.amenities;
