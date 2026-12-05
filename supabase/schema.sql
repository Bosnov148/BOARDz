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
  view_count INTEGER NOT NULL DEFAULT 0 CHECK (view_count >= 0),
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
CREATE UNIQUE INDEX IF NOT EXISTS uq_amenities_name_ci ON amenities (LOWER(name));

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

CREATE TABLE IF NOT EXISTS message_threads (
  id TEXT PRIMARY KEY,
  thread_type TEXT NOT NULL CHECK (thread_type IN ('listing','support')),
  listing_id TEXT REFERENCES listings(id) ON DELETE CASCADE,
  participant_one_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  participant_two_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  subject TEXT NOT NULL DEFAULT '',
  created_by TEXT REFERENCES users(id) ON DELETE SET NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  last_message_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CHECK (participant_one_id <> participant_two_id),
  CHECK ((thread_type='listing' AND listing_id IS NOT NULL) OR (thread_type='support' AND listing_id IS NULL))
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_message_listing_thread_pair
  ON message_threads(listing_id, LEAST(participant_one_id, participant_two_id), GREATEST(participant_one_id, participant_two_id))
  WHERE thread_type='listing';
CREATE UNIQUE INDEX IF NOT EXISTS uq_message_support_thread_pair
  ON message_threads(LEAST(participant_one_id, participant_two_id), GREATEST(participant_one_id, participant_two_id))
  WHERE thread_type='support';
CREATE INDEX IF NOT EXISTS idx_message_threads_one ON message_threads(participant_one_id, last_message_at DESC);
CREATE INDEX IF NOT EXISTS idx_message_threads_two ON message_threads(participant_two_id, last_message_at DESC);

CREATE TABLE IF NOT EXISTS messages (
  id TEXT PRIMARY KEY,
  thread_id TEXT NOT NULL REFERENCES message_threads(id) ON DELETE CASCADE,
  listing_id TEXT REFERENCES listings(id) ON DELETE CASCADE,
  from_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  to_user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  body TEXT NOT NULL CHECK (length(body) BETWEEN 1 AND 2000),
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CHECK (from_user_id <> to_user_id)
);
CREATE INDEX IF NOT EXISTS idx_messages_thread ON messages(thread_id, created_at);
CREATE INDEX IF NOT EXISTS idx_messages_unread ON messages(to_user_id, is_read, created_at DESC);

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


-- Automatically audit reservation status changes. PHP sets transaction-local context
-- with set_config('boardz.actor_id', ... , true) and set_config('boardz.status_reason', ... , true).
CREATE OR REPLACE FUNCTION boardz_log_reservation_status()
RETURNS TRIGGER LANGUAGE plpgsql AS $$
DECLARE
  v_actor TEXT;
  v_reason TEXT;
  v_key TEXT;
  v_seq BIGINT;
  v_log_id TEXT;
  v_old_status TEXT;
BEGIN
  v_actor := NULLIF(current_setting('boardz.actor_id', true), '');

  IF TG_OP = 'INSERT' THEN
    v_old_status := NULL;
    v_reason := COALESCE(NULLIF(current_setting('boardz.status_reason', true), ''), 'Reservation created.');
  ELSIF OLD.status IS DISTINCT FROM NEW.status THEN
    v_old_status := OLD.status;
    v_reason := COALESCE(NULLIF(current_setting('boardz.status_reason', true), ''), 'Reservation status updated.');
  ELSE
    RETURN NEW;
  END IF;

  v_key := 'RSL' || TO_CHAR(CLOCK_TIMESTAMP() AT TIME ZONE 'Asia/Manila', 'YYYYMMDD');
  INSERT INTO sequences(sequence_key,last_value)
  VALUES (v_key,1)
  ON CONFLICT(sequence_key) DO UPDATE SET last_value=sequences.last_value+1,updated_at=NOW()
  RETURNING last_value INTO v_seq;
  v_log_id := v_key || LPAD(v_seq::TEXT,3,'0');

  INSERT INTO reservation_status_log(id,reservation_id,old_status,new_status,changed_by,reason)
  VALUES (v_log_id,NEW.id,v_old_status,NEW.status,v_actor,v_reason);
  RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS trg_reservation_status_audit ON reservations;
CREATE TRIGGER trg_reservation_status_audit
AFTER INSERT OR UPDATE OF status ON reservations
FOR EACH ROW EXECUTE FUNCTION boardz_log_reservation_status();

-- Maintain updated_at consistently even when updates do not originate in the PHP UI.
CREATE OR REPLACE FUNCTION boardz_touch_updated_at()
RETURNS TRIGGER LANGUAGE plpgsql AS $$
BEGIN
  NEW.updated_at := NOW();
  RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at();
DROP TRIGGER IF EXISTS trg_listings_updated_at ON listings;
CREATE TRIGGER trg_listings_updated_at BEFORE UPDATE ON listings FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at();
DROP TRIGGER IF EXISTS trg_reservations_updated_at ON reservations;
CREATE TRIGGER trg_reservations_updated_at BEFORE UPDATE ON reservations FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at();
DROP TRIGGER IF EXISTS trg_service_requests_updated_at ON service_requests;
CREATE TRIGGER trg_service_requests_updated_at BEFORE UPDATE ON service_requests FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at();
DROP TRIGGER IF EXISTS trg_message_threads_updated_at ON message_threads;
CREATE TRIGGER trg_message_threads_updated_at BEFORE UPDATE ON message_threads FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at();

-- Database-level guard: no listing can receive more than ten property photos.
-- Keep the inbox order current for every message insert, including direct SQL inserts.
CREATE OR REPLACE FUNCTION boardz_update_message_thread_activity()
RETURNS TRIGGER LANGUAGE plpgsql AS $$
BEGIN
  UPDATE message_threads
  SET last_message_at = GREATEST(last_message_at, CLOCK_TIMESTAMP())
  WHERE id = NEW.thread_id;
  RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS trg_message_thread_activity ON messages;
CREATE TRIGGER trg_message_thread_activity
AFTER INSERT ON messages
FOR EACH ROW EXECUTE FUNCTION boardz_update_message_thread_activity();

CREATE OR REPLACE FUNCTION boardz_limit_listing_photos()
RETURNS TRIGGER LANGUAGE plpgsql AS $$
DECLARE
  v_count INTEGER;
BEGIN
  PERFORM 1 FROM listings WHERE id=NEW.listing_id FOR UPDATE;
  IF TG_OP='INSERT' THEN
    SELECT COUNT(*) INTO v_count FROM listing_photos WHERE listing_id=NEW.listing_id;
    IF v_count >= 10 THEN
      RAISE EXCEPTION 'A listing may have no more than 10 photos.' USING ERRCODE='23514';
    END IF;
  ELSIF TG_OP='UPDATE' AND OLD.listing_id IS DISTINCT FROM NEW.listing_id THEN
    SELECT COUNT(*) INTO v_count FROM listing_photos WHERE listing_id=NEW.listing_id;
    IF v_count >= 10 THEN
      RAISE EXCEPTION 'A listing may have no more than 10 photos.' USING ERRCODE='23514';
    END IF;
  END IF;
  RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS trg_listing_photo_limit ON listing_photos;
CREATE TRIGGER trg_listing_photo_limit
BEFORE INSERT OR UPDATE OF listing_id ON listing_photos
FOR EACH ROW EXECUTE FUNCTION boardz_limit_listing_photos();


-- BOARDz growth and trust features: notifications and user-submitted reports.
CREATE TABLE IF NOT EXISTS notifications (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  actor_id TEXT REFERENCES users(id) ON DELETE SET NULL,
  notification_type TEXT NOT NULL CHECK (notification_type IN ('message','reservation','system')),
  title TEXT NOT NULL CHECK (length(title) BETWEEN 1 AND 120),
  body TEXT NOT NULL DEFAULT '' CHECK (length(body) <= 500),
  action_url TEXT NOT NULL DEFAULT '/',
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_notifications_user_created ON notifications(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_notifications_user_unread ON notifications(user_id, is_read, created_at DESC);

CREATE TABLE IF NOT EXISTS listing_reports (
  id TEXT PRIMARY KEY,
  reporter_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  target_type TEXT NOT NULL CHECK (target_type IN ('listing','user')),
  target_listing_id TEXT REFERENCES listings(id) ON DELETE CASCADE,
  target_user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
  reason TEXT NOT NULL CHECK (reason IN ('Suspicious or scam','Misleading information','Incorrect price or availability','Inappropriate content','Harassment or unsafe behavior','Other')),
  details TEXT NOT NULL DEFAULT '' CHECK (length(details) <= 1000),
  status TEXT NOT NULL DEFAULT 'Open' CHECK (status IN ('Open','Under Review','Resolved','Dismissed')),
  admin_note TEXT NOT NULL DEFAULT '' CHECK (length(admin_note) <= 1000),
  reviewed_by TEXT REFERENCES users(id) ON DELETE SET NULL,
  reviewed_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  CHECK (
    (target_type='listing' AND target_listing_id IS NOT NULL AND target_user_id IS NULL)
    OR
    (target_type='user' AND target_user_id IS NOT NULL AND target_listing_id IS NULL)
  )
);
CREATE INDEX IF NOT EXISTS idx_listing_reports_status_created ON listing_reports(status, created_at DESC);
CREATE UNIQUE INDEX IF NOT EXISTS uq_listing_reports_active_listing
  ON listing_reports(reporter_id, target_listing_id)
  WHERE target_type='listing' AND status IN ('Open','Under Review');
CREATE UNIQUE INDEX IF NOT EXISTS uq_listing_reports_active_user
  ON listing_reports(reporter_id, target_user_id)
  WHERE target_type='user' AND status IN ('Open','Under Review');

-- Keep hosts informed about reservation requests and status changes.
CREATE OR REPLACE FUNCTION boardz_notify_reservation_change()
RETURNS TRIGGER LANGUAGE plpgsql AS $$
DECLARE
  v_actor TEXT;
  v_listing_title TEXT;
BEGIN
  v_actor := NULLIF(current_setting('boardz.actor_id', true), '');
  SELECT title INTO v_listing_title FROM listings WHERE id=NEW.listing_id;

  IF TG_OP='INSERT' THEN
    INSERT INTO notifications(id,user_id,actor_id,notification_type,title,body,action_url)
    VALUES (
      'NTF-' || upper(left(replace(gen_random_uuid()::text,'-',''),24)),
      NEW.renter_id, NEW.host_id, 'reservation', 'Reservation request submitted',
      'Your request for ' || COALESCE(v_listing_title,'a rental listing') || ' was submitted.',
      '/trips.html'
    );
    INSERT INTO notifications(id,user_id,actor_id,notification_type,title,body,action_url)
    VALUES (
      'NTF-' || upper(left(replace(gen_random_uuid()::text,'-',''),24)),
      NEW.host_id, NEW.renter_id, 'reservation', 'New reservation request',
      'A renter submitted a request for ' || COALESCE(v_listing_title,'your listing') || '.',
      '/host.html'
    );
  ELSIF OLD.status IS DISTINCT FROM NEW.status THEN
    IF v_actor IS DISTINCT FROM NEW.renter_id THEN
      INSERT INTO notifications(id,user_id,actor_id,notification_type,title,body,action_url)
      VALUES (
        'NTF-' || upper(left(replace(gen_random_uuid()::text,'-',''),24)),
        NEW.renter_id, v_actor, 'reservation', 'Reservation updated',
        'Your reservation for ' || COALESCE(v_listing_title,'a rental listing') || ' is now ' || NEW.status || '.',
        '/trips.html'
      );
    END IF;
    IF v_actor IS DISTINCT FROM NEW.host_id THEN
      INSERT INTO notifications(id,user_id,actor_id,notification_type,title,body,action_url)
      VALUES (
        'NTF-' || upper(left(replace(gen_random_uuid()::text,'-',''),24)),
        NEW.host_id, v_actor, 'reservation', 'Reservation status changed',
        'A reservation for ' || COALESCE(v_listing_title,'your listing') || ' is now ' || NEW.status || '.',
        '/host.html'
      );
    END IF;
  END IF;
  RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS trg_reservation_notifications ON reservations;
CREATE TRIGGER trg_reservation_notifications
AFTER INSERT OR UPDATE OF status ON reservations
FOR EACH ROW EXECUTE FUNCTION boardz_notify_reservation_change();

-- Notify the recipient whenever a message is saved.
CREATE OR REPLACE FUNCTION boardz_notify_message_recipient()
RETURNS TRIGGER LANGUAGE plpgsql AS $$
DECLARE
  v_sender_name TEXT;
BEGIN
  SELECT full_name INTO v_sender_name FROM users WHERE id=NEW.from_user_id;
  INSERT INTO notifications(id,user_id,actor_id,notification_type,title,body,action_url)
  VALUES (
    'NTF-' || upper(left(replace(gen_random_uuid()::text,'-',''),24)),
    NEW.to_user_id, NEW.from_user_id, 'message',
    'New message from ' || COALESCE(v_sender_name,'a BOARDz member'),
    left(NEW.body,180),
    '/messages.html?thread_id=' || NEW.thread_id
  );
  RETURN NEW;
END;
$$;
DROP TRIGGER IF EXISTS trg_message_notification ON messages;
CREATE TRIGGER trg_message_notification
AFTER INSERT ON messages
FOR EACH ROW EXECUTE FUNCTION boardz_notify_message_recipient();

DROP TRIGGER IF EXISTS trg_listing_reports_updated_at ON listing_reports;
CREATE TRIGGER trg_listing_reports_updated_at
BEFORE UPDATE ON listing_reports
FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at();
