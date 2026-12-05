-- Apply this migration to an existing BOARDz Supabase database before deploying the matching app branch.
-- It is safe to re-run. It does not alter existing accounts, listings, or reservations.

ALTER TABLE public.listings
  ADD COLUMN IF NOT EXISTS view_count INTEGER NOT NULL DEFAULT 0;

DO $$
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM pg_constraint
    WHERE conname='listings_view_count_nonnegative'
      AND conrelid='public.listings'::regclass
  ) THEN
    ALTER TABLE public.listings
      ADD CONSTRAINT listings_view_count_nonnegative CHECK (view_count >= 0);
  END IF;
END $$;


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


-- Continue the existing deny-all policy used by the server-side PHP connection.
ALTER TABLE public.notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.notifications FORCE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.notifications FROM anon, authenticated;
ALTER TABLE public.listing_reports ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.listing_reports FORCE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.listing_reports FROM anon, authenticated;
