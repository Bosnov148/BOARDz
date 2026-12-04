-- Apply to an EXISTING BOARDz database before deploying the updated PHP/JS files.
-- Safe migration: existing listing messages are assigned a conversation thread.
BEGIN;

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
CREATE INDEX IF NOT EXISTS idx_message_threads_one ON message_threads(participant_one_id,last_message_at DESC);
CREATE INDEX IF NOT EXISTS idx_message_threads_two ON message_threads(participant_two_id,last_message_at DESC);

ALTER TABLE messages ALTER COLUMN listing_id DROP NOT NULL;
ALTER TABLE messages ADD COLUMN IF NOT EXISTS thread_id TEXT;

-- Preserve/backfill any pre-migration listing conversations.
INSERT INTO message_threads(id,thread_type,listing_id,participant_one_id,participant_two_id,subject,created_by,created_at,last_message_at)
SELECT 'CNVLEGACY' || SUBSTR(MD5(m.listing_id || ':' || LEAST(m.from_user_id,m.to_user_id) || ':' || GREATEST(m.from_user_id,m.to_user_id)),1,20),
       'listing',m.listing_id,LEAST(m.from_user_id,m.to_user_id),GREATEST(m.from_user_id,m.to_user_id),
       COALESCE(l.title,'Existing listing conversation'),LEAST(m.from_user_id,m.to_user_id),MIN(m.created_at),MAX(m.created_at)
FROM messages m
JOIN listings l ON l.id=m.listing_id
GROUP BY m.listing_id,LEAST(m.from_user_id,m.to_user_id),GREATEST(m.from_user_id,m.to_user_id),l.title
ON CONFLICT DO NOTHING;

UPDATE messages m
SET thread_id = t.id
FROM message_threads t
WHERE m.thread_id IS NULL AND t.thread_type='listing' AND t.listing_id=m.listing_id
  AND t.participant_one_id=LEAST(m.from_user_id,m.to_user_id)
  AND t.participant_two_id=GREATEST(m.from_user_id,m.to_user_id);

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM messages WHERE thread_id IS NULL) THEN
    RAISE EXCEPTION 'Some legacy messages could not be assigned to a thread. Review messages before continuing.';
  END IF;
END $$;

ALTER TABLE messages ALTER COLUMN thread_id SET NOT NULL;
DO $$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname='messages_thread_id_fkey') THEN
    ALTER TABLE messages ADD CONSTRAINT messages_thread_id_fkey FOREIGN KEY(thread_id) REFERENCES message_threads(id) ON DELETE CASCADE;
  END IF;
END $$;
DROP INDEX IF EXISTS idx_messages_thread;
CREATE INDEX idx_messages_thread ON messages(thread_id,created_at);
CREATE INDEX IF NOT EXISTS idx_messages_unread ON messages(to_user_id,is_read,created_at DESC);

-- New conversation records follow the same deny-all public RLS policy as other application tables.
ALTER TABLE public.message_threads ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.message_threads FORCE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.message_threads FROM anon, authenticated;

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

CREATE OR REPLACE FUNCTION boardz_touch_updated_at()
RETURNS TRIGGER LANGUAGE plpgsql AS $$ BEGIN NEW.updated_at:=NOW(); RETURN NEW; END $$;
DO $$
DECLARE t TEXT;
BEGIN
  FOREACH t IN ARRAY ARRAY['users','listings','reservations','service_requests','message_threads'] LOOP
    EXECUTE FORMAT('DROP TRIGGER IF EXISTS trg_%I_updated_at ON %I',t,t);
    EXECUTE FORMAT('CREATE TRIGGER trg_%I_updated_at BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION boardz_touch_updated_at()',t,t);
  END LOOP;
END $$;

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
DECLARE v_count INTEGER;
BEGIN
  PERFORM 1 FROM listings WHERE id=NEW.listing_id FOR UPDATE;
  IF TG_OP='INSERT' THEN
    SELECT COUNT(*) INTO v_count FROM listing_photos WHERE listing_id=NEW.listing_id;
    IF v_count>=10 THEN RAISE EXCEPTION 'A listing may have no more than 10 photos.' USING ERRCODE='23514'; END IF;
  ELSIF TG_OP='UPDATE' AND OLD.listing_id IS DISTINCT FROM NEW.listing_id THEN
    SELECT COUNT(*) INTO v_count FROM listing_photos WHERE listing_id=NEW.listing_id;
    IF v_count>=10 THEN RAISE EXCEPTION 'A listing may have no more than 10 photos.' USING ERRCODE='23514'; END IF;
  END IF;
  RETURN NEW;
END $$;
DROP TRIGGER IF EXISTS trg_listing_photo_limit ON listing_photos;
CREATE TRIGGER trg_listing_photo_limit BEFORE INSERT OR UPDATE OF listing_id ON listing_photos
FOR EACH ROW EXECUTE FUNCTION boardz_limit_listing_photos();

COMMIT;
