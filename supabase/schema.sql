-- BOARDz schema. Run in Supabase SQL Editor as project owner.
CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE IF NOT EXISTS sequences (
  sequence_key TEXT PRIMARY KEY,
  last_value BIGINT NOT NULL CHECK (last_value >= 0),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS users (
  id TEXT PRIMARY KEY,
  full_name TEXT NOT NULL CHECK (length(full_name) BETWEEN 2 AND 120),
  email TEXT NOT NULL UNIQUE,
  phone TEXT NOT NULL CHECK (phone ~ '^09[0-9]{9}$'),
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'renter' CHECK (role IN ('renter','host','admin')),
  verification_status TEXT NOT NULL DEFAULT 'Pending Verification' CHECK (verification_status IN ('Pending Verification','Verified','Rejected')),
  verification_reason TEXT,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_users_role_status ON users(role, verification_status);

CREATE TABLE IF NOT EXISTS id_verifications (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
  id_type TEXT NOT NULL CHECK (id_type IN ('PhilSys','Driver''s License','Passport','UMID','SSS','Voter''s','PRC')),
  id_number TEXT NOT NULL UNIQUE,
  id_photo_path TEXT NOT NULL,
  selfie_photo_path TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'Pending Verification' CHECK (status IN ('Pending Verification','Verified','Rejected')),
  rejection_reason TEXT,
  reviewed_by TEXT REFERENCES users(id) ON DELETE SET NULL,
  reviewed_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_id_verifications_status ON id_verifications(status, created_at);

CREATE TABLE IF NOT EXISTS listings (
  id TEXT PRIMARY KEY,
  host_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  title TEXT NOT NULL CHECK (length(title) BETWEEN 8 AND 150),
  property_type TEXT NOT NULL CHECK (property_type IN ('Bedspace','Room','Studio','Apartment','House','Condo','Boarding House','Dormitory')),
  description TEXT NOT NULL CHECK (length(description) BETWEEN 20 AND 5000),
  street TEXT NOT NULL,
  barangay TEXT NOT NULL,
  city TEXT NOT NULL DEFAULT 'Davao City',
  monthly_rent NUMERIC(10,2) NOT NULL CHECK (monthly_rent > 0),
  max_guests SMALLINT NOT NULL DEFAULT 1 CHECK (max_guests BETWEEN 1 AND 30),
  bedrooms SMALLINT NOT NULL DEFAULT 1 CHECK (bedrooms BETWEEN 0 AND 20),
  bathrooms SMALLINT NOT NULL DEFAULT 1 CHECK (bathrooms BETWEEN 0 AND 20),
  status TEXT NOT NULL DEFAULT 'Published' CHECK (status IN ('Draft','Published','Archived')),
  is_featured BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_listings_search ON listings(status, property_type, barangay, monthly_rent);
CREATE INDEX IF NOT EXISTS idx_listings_host ON listings(host_id, created_at DESC);

CREATE TABLE IF NOT EXISTS listing_photos (
  id TEXT PRIMARY KEY,
  listing_id TEXT NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
  storage_path TEXT NOT NULL,
  alt_text TEXT NOT NULL DEFAULT 'Rental property photo',
  sort_order SMALLINT NOT NULL DEFAULT 0,
  is_cover BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_listing_photos_listing ON listing_photos(listing_id, sort_order);

CREATE TABLE IF NOT EXISTS amenities (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  icon TEXT NOT NULL DEFAULT 'check',
  category TEXT NOT NULL DEFAULT 'General'
);
CREATE TABLE IF NOT EXISTS listing_amenities (
  listing_id TEXT NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
  amenity_id TEXT NOT NULL REFERENCES amenities(id) ON DELETE CASCADE,
  PRIMARY KEY (listing_id, amenity_id)
);

CREATE TABLE IF NOT EXISTS reservations (
  id TEXT PRIMARY KEY,
  listing_id TEXT NOT NULL REFERENCES listings(id) ON DELETE RESTRICT,
  renter_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  host_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  guests SMALLINT NOT NULL DEFAULT 1 CHECK (guests BETWEEN 1 AND 30),
  months SMALLINT NOT NULL DEFAULT 1 CHECK (months BETWEEN 1 AND 36),
  monthly_rent NUMERIC(10,2) NOT NULL CHECK (monthly_rent > 0),
  service_fee NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (service_fee >= 0),
  total_amount NUMERIC(12,2) NOT NULL CHECK (total_amount > 0),
  status TEXT NOT NULL DEFAULT 'On Hold' CHECK (status IN ('Confirmed','Reserved','On Hold','Cancelled')),
  expires_at TIMESTAMPTZ,
  cancelled_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CHECK (end_date > start_date),
  CHECK (renter_id <> host_id)
);
CREATE INDEX IF NOT EXISTS idx_reservations_renter ON reservations(renter_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_reservations_host ON reservations(host_id, status, start_date);
CREATE INDEX IF NOT EXISTS idx_reservations_listing_dates ON reservations(listing_id, start_date, end_date);
ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_no_active_overlap;
ALTER TABLE reservations ADD CONSTRAINT reservations_no_active_overlap
  EXCLUDE USING gist (listing_id WITH =, daterange(start_date, end_date, '[)') WITH &&)
  WHERE (status IN ('Confirmed','Reserved','On Hold'));

CREATE TABLE IF NOT EXISTS reservation_status_log (
  id TEXT PRIMARY KEY,
  reservation_id TEXT NOT NULL REFERENCES reservations(id) ON DELETE CASCADE,
  old_status TEXT CHECK (old_status IS NULL OR old_status IN ('Confirmed','Reserved','On Hold','Cancelled')),
  new_status TEXT NOT NULL CHECK (new_status IN ('Confirmed','Reserved','On Hold','Cancelled')),
  changed_by TEXT REFERENCES users(id) ON DELETE SET NULL,
  reason TEXT NOT NULL DEFAULT '',
  changed_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_reservation_log_reservation ON reservation_status_log(reservation_id, changed_at);

CREATE TABLE IF NOT EXISTS payments (
  id TEXT PRIMARY KEY,
  reservation_id TEXT NOT NULL REFERENCES reservations(id) ON DELETE RESTRICT,
  payer_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  provider TEXT NOT NULL CHECK (provider IN ('GCash','Maya','PayPal','COD','GrabPay','Bank Transfer')),
  payment_method TEXT NOT NULL CHECK (payment_method IN ('Online','COD')),
  amount NUMERIC(12,2) NOT NULL CHECK (amount > 0),
  status TEXT NOT NULL CHECK (status IN ('Pending','Paid','Failed','Refunded')),
  reference_number TEXT NOT NULL UNIQUE,
  gateway_payload JSONB NOT NULL DEFAULT '{}'::jsonb,
  paid_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_payments_reservation ON payments(reservation_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_payments_status ON payments(status, created_at DESC);

CREATE TABLE IF NOT EXISTS receipts (
  id TEXT PRIMARY KEY,
  reservation_id TEXT NOT NULL UNIQUE REFERENCES reservations(id) ON DELETE RESTRICT,
  payment_id TEXT NOT NULL REFERENCES payments(id) ON DELETE RESTRICT,
  receipt_number TEXT NOT NULL UNIQUE,
  reference_code TEXT NOT NULL UNIQUE,
  status TEXT NOT NULL CHECK (status IN ('PENDING','PAID','REFUNDED')),
  issued_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS reviews (
  id TEXT PRIMARY KEY,
  reservation_id TEXT NOT NULL UNIQUE REFERENCES reservations(id) ON DELETE RESTRICT,
  listing_id TEXT NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
  renter_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  rating NUMERIC(2,1) NOT NULL CHECK (rating >= 1 AND rating <= 5),
  title TEXT NOT NULL DEFAULT '',
  body TEXT NOT NULL CHECK (length(body) BETWEEN 5 AND 1500),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_reviews_listing ON reviews(listing_id, created_at DESC);

CREATE TABLE IF NOT EXISTS favorites (
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  listing_id TEXT NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  PRIMARY KEY (user_id, listing_id)
);

CREATE TABLE IF NOT EXISTS messages (
  id TEXT PRIMARY KEY,
  listing_id TEXT NOT NULL REFERENCES listings(id) ON DELETE CASCADE,
  from_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  to_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  body TEXT NOT NULL CHECK (length(body) BETWEEN 1 AND 2000),
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CHECK (from_user_id <> to_user_id)
);
CREATE INDEX IF NOT EXISTS idx_messages_thread ON messages(listing_id, from_user_id, to_user_id, created_at);

CREATE TABLE IF NOT EXISTS service_requests (
  id TEXT PRIMARY KEY,
  reservation_id TEXT NOT NULL REFERENCES reservations(id) ON DELETE CASCADE,
  requester_id TEXT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  request_type TEXT NOT NULL CHECK (request_type IN ('Cleaning','Maintenance','Extra bed','Other')),
  description TEXT NOT NULL CHECK (length(description) BETWEEN 5 AND 1000),
  status TEXT NOT NULL DEFAULT 'New' CHECK (status IN ('New','In Progress','Done')),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS login_attempts (
  email TEXT PRIMARY KEY,
  failed_attempts SMALLINT NOT NULL DEFAULT 0 CHECK (failed_attempts BETWEEN 0 AND 5),
  locked_until TIMESTAMPTZ,
  last_attempt_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS php_sessions (
  id TEXT PRIMARY KEY,
  data BYTEA NOT NULL,
  user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
  expires_at TIMESTAMPTZ NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_php_sessions_expiry ON php_sessions(expires_at);

-- Audit-friendly view: current booking badge and the upcoming/active date ranges.
CREATE OR REPLACE VIEW listing_availability AS
SELECT l.id AS listing_id,
       EXISTS (
         SELECT 1 FROM reservations r
         WHERE r.listing_id = l.id AND r.status IN ('Confirmed','Reserved','On Hold')
           AND CURRENT_DATE >= r.start_date AND CURRENT_DATE < r.end_date
       ) AS is_booked_now,
       (SELECT MAX(r.end_date) FROM reservations r
         WHERE r.listing_id = l.id AND r.status IN ('Confirmed','Reserved','On Hold')
           AND r.start_date <= CURRENT_DATE AND r.end_date > CURRENT_DATE) AS available_again,
       COALESCE((SELECT json_agg(json_build_object('start_date', r.start_date, 'end_date', r.end_date, 'status', r.status)
                    ORDER BY r.start_date)
         FROM reservations r WHERE r.listing_id = l.id
           AND r.status IN ('Confirmed','Reserved','On Hold') AND r.end_date > CURRENT_DATE), '[]'::json) AS booked_ranges
FROM listings l;
