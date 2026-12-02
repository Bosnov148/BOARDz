-- Run after enabling Supabase Storage. These buckets are used only by the PHP service.
INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES
  ('id-verifications', 'id-verifications', FALSE, 3145728, ARRAY['image/jpeg','image/png']),
  ('listing-photos', 'listing-photos', TRUE, 3145728, ARRAY['image/jpeg','image/png'])
ON CONFLICT (id) DO UPDATE SET
  public = EXCLUDED.public,
  file_size_limit = EXCLUDED.file_size_limit,
  allowed_mime_types = EXCLUDED.allowed_mime_types;

-- Do not add anon/authenticated INSERT/UPDATE/DELETE policies.
-- PHP uses SUPABASE_SERVICE_ROLE_KEY on the server for both buckets.
-- ID-verifications must remain private; PHP produces short-lived signed URLs for admin review.
