
INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES
  ('id-verifications', 'id-verifications', FALSE, 3145728, ARRAY['image/jpeg','image/png']),
  ('listing-photos', 'listing-photos', TRUE, 3145728, ARRAY['image/jpeg','image/png'])
ON CONFLICT (id) DO UPDATE SET
  public = EXCLUDED.public,
  file_size_limit = EXCLUDED.file_size_limit,
  allowed_mime_types = EXCLUDED.allowed_mime_types;
