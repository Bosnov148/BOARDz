-- PHP connects through the Supabase session-mode pooler using server-only credentials.
-- The public anon/authenticated API is intentionally denied all table access.
DO $$
DECLARE tbl TEXT;
BEGIN
  FOREACH tbl IN ARRAY ARRAY[
    'sequences','users','id_verifications','listings','listing_photos','amenities','listing_amenities',
    'reservations','reservation_status_log','payments','receipts','reviews','favorites','message_threads','messages',
    'service_requests','login_attempts','php_sessions','notifications','listing_reports'
  ] LOOP
    EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', tbl);
    EXECUTE format('ALTER TABLE public.%I FORCE ROW LEVEL SECURITY', tbl);
    EXECUTE format('REVOKE ALL ON TABLE public.%I FROM anon, authenticated', tbl);
  END LOOP;
END $$;
REVOKE ALL ON TABLE public.listing_availability FROM anon, authenticated;
-- No policies are created. RLS is deny-all for the Supabase API roles.
