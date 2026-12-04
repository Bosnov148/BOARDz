-- Optional migration for a BOARDz database where the email-OTP schema was already installed.
-- Run this only after deploying the no-email-OTP PHP/JS build during a maintenance window.
-- It removes pending OTP records and the email-verification timestamp column.
BEGIN;
DROP TABLE IF EXISTS public.registration_otps;
ALTER TABLE public.users DROP COLUMN IF EXISTS email_verified_at;
COMMIT;
