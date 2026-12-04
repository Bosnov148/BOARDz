-- Safe, read-only preflight. Run this BEFORE reset_demo_data_keep_admin.sql.
-- The reset script will preserve the first row returned by the query below.
SELECT id, full_name, email, role, verification_status, is_active, created_at
FROM public.users
WHERE role = 'admin' AND is_active = TRUE
ORDER BY created_at ASC, id ASC
LIMIT 1;

-- Count current rows for a before/after comparison.
SELECT 'users' AS table_name, COUNT(*) AS current_rows FROM public.users
UNION ALL SELECT 'listings', COUNT(*) FROM public.listings
UNION ALL SELECT 'reservations', COUNT(*) FROM public.reservations
UNION ALL SELECT 'messages', COUNT(*) FROM public.messages
UNION ALL SELECT 'payments', COUNT(*) FROM public.payments
UNION ALL SELECT 'amenities', COUNT(*) FROM public.amenities
ORDER BY table_name;
