-- Use only on a fresh database with no existing administrator.
-- First register your own account normally through BOARDz, then replace the email below.
-- Run as the Supabase project owner in SQL Editor. Never promote an account you do not control.
UPDATE public.users
SET role='admin', verification_status='Verified', verification_reason=NULL, is_active=TRUE
WHERE LOWER(email)=LOWER('YOUR_ADMIN_EMAIL@example.com');

SELECT id,full_name,email,role,verification_status,is_active
FROM public.users
WHERE LOWER(email)=LOWER('YOUR_ADMIN_EMAIL@example.com');
