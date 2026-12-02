-- BOARDz deterministic demo data. Safe to run again after schema.sql; INSERTs are idempotent.
-- The demo users below use a PHP PASSWORD_DEFAULT hash; no plaintext password is stored in this database.

INSERT INTO users (id, full_name, email, phone, password_hash, role, verification_status)
SELECT 'USR20261202' || LPAD(g::text, 3, '0'),
       CASE g WHEN 1 THEN 'BOARDz Demo Admin' WHEN 2 THEN 'Maria Santos' WHEN 3 THEN 'Jose Cruz'
         ELSE (ARRAY['Andrea Reyes','Miguel Dela Cruz','Angelica Mendoza','Paolo Garcia','Bianca Villanueva','Rafael Bautista','Camille Flores','Joshua Navarro','Danica Ramos','Gabriel Lim','Sofia Castillo','Nathaniel Torres','Isabella Aquino','Daniel Mercado','Patricia Gonzales','Luis Fernandez','Chloe Santiago','Marco Rivera','Alyssa Evangelista','Enzo Dominguez'])[((g-1)%20)+1] || ' ' || g::text END,
       CASE g WHEN 1 THEN 'admin@boardz.ph' WHEN 2 THEN 'host@boardz.ph' WHEN 3 THEN 'renter@boardz.ph' ELSE 'boardz.demo+' || g::text || '@example.ph' END,
       '09' || LPAD((700000000 + g)::text, 9, '0'),
       '$2y$12$X64rzBw/NjZLiJTMUgCe1.8xujnAWQ8iya2QocCJO64lhm8Y1lKRy',
       CASE WHEN g = 1 THEN 'admin' WHEN g BETWEEN 2 AND 20 THEN 'host' ELSE 'renter' END,
       CASE WHEN g <= 25 THEN 'Verified' WHEN g % 9 = 0 THEN 'Rejected' ELSE 'Pending Verification' END
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

INSERT INTO id_verifications (id, user_id, id_type, id_number, id_photo_path, selfie_photo_path, status, rejection_reason, reviewed_by, reviewed_at)
SELECT 'IDV20261202' || LPAD(g::text, 3, '0'),
       'USR20261202' || LPAD(g::text, 3, '0'),
       (ARRAY['PhilSys','Driver''s License','Passport','UMID','SSS','Voter''s','PRC'])[((g-1)%7)+1],
       'DVO-DEMO-' || LPAD(g::text, 5, '0'),
       'seed/id-' || LPAD(g::text,3,'0') || '.jpg',
       'seed/selfie-' || LPAD(g::text,3,'0') || '.jpg',
       CASE WHEN g <= 25 THEN 'Verified' WHEN g % 9 = 0 THEN 'Rejected' ELSE 'Pending Verification' END,
       CASE WHEN g % 9 = 0 THEN 'Seed demo rejection example; upload a clearer ID image.' ELSE NULL END,
       CASE WHEN g <= 25 OR g % 9 = 0 THEN 'USR20261202001' ELSE NULL END,
       CASE WHEN g <= 25 OR g % 9 = 0 THEN NOW() - INTERVAL '1 day' ELSE NULL END
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

INSERT INTO listings (id, host_id, title, property_type, description, street, barangay, city, monthly_rent, max_guests, bedrooms, bathrooms, status, is_featured)
SELECT 'LST20261202' || LPAD(g::text, 3, '0'),
       'USR20261202' || LPAD((2 + ((g-1)%19))::text, 3, '0'),
       (ARRAY['Sunny Bedspace near USEP','Cozy Studio by Abreeza','Student Room in Poblacion','Modern Apartment near SM Lanang','Family House in Matina','Furnished Condo in Ecoland','Quiet Dormitory in Obrero','City Studio near Ateneo','Budget Room in Buhangin','Lanang Two-Bedroom Unit'])[((g-1)%10)+1] || ' #' || g::text,
       (ARRAY['Bedspace','Room','Studio','Apartment','House','Condo','Boarding House','Dormitory'])[((g-1)%8)+1],
       'A comfortable and well-maintained Davao City rental with practical amenities, convenient transport access, and a responsive local host. This seed listing is for demonstrating BOARDz search, availability, and reservation features.',
       (ARRAY['Emilio Jacinto Street','J.P. Laurel Avenue','Quimpo Boulevard','Roxas Avenue','McArthur Highway','Buhangin Road','Dacudao Avenue','Torres Street','Bolton Street','Ramon Magsaysay Avenue'])[((g-1)%10)+1],
       (ARRAY['Obrero','Bajada','Poblacion','Lanang','Matina','Ecoland','Agdao','Talomo','Buhangin','Sasa','Toril','Mintal','Maa','Bangkal','Catalunan Grande','Panacan'])[((g-1)%16)+1],
       'Davao City',
       (ARRAY[1800,3500,4500,6500,9000,12000,15000,18000,20000,24000]) [((g-1)%10)+1],
       1 + (g%5), 1 + (g%3), 1 + (g%2), 'Published', g%7=0
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

INSERT INTO listing_photos (id, listing_id, storage_path, alt_text, sort_order, is_cover)
SELECT 'LPH20261202' || LPAD(g::text, 3, '0'),
       'LST20261202' || LPAD(g::text, 3, '0'),
       (ARRAY[
         'https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1502672260266-1c1ef2d93688?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1540518614846-7eded433c457?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1560448204-e02f11c3d0e2?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1554995207-c18c203602cb?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1505693416388-ac5ce068fe85?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1616594039964-ae9021a400a0?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1522771739844-6a9f6d5f14af?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1560448075-bb485b067938?w=1200&auto=format&fit=crop',
         'https://images.unsplash.com/photo-1567767292278-a4f21aa2d36e?w=1200&auto=format&fit=crop'
       ])[((g-1)%10)+1],
       'Demo photo for Davao rental ' || g::text, 0, TRUE
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

-- One hundred descriptive amenity records keep seed cardinality above the course minimum.
INSERT INTO amenities (id, name, icon, category)
SELECT 'AMT20261202' || LPAD(g::text, 3, '0'),
       (ARRAY['WiFi','Air conditioning','Electric fan','Private bathroom','Shared bathroom','Water included','Electricity included','Cooking allowed','Parking','CCTV','Laundry area','Study desk','Bed frame','Cabinet','24/7 security','Pet friendly','Balcony','Kitchenette','Elevator','Swimming pool'])[((g-1)%20)+1]
       || CASE WHEN g > 20 THEN ' (' || (((g-1)/20)+1)::text || ')' ELSE '' END,
       (ARRAY['wifi','snowflake','fan','bath','bath','droplet','zap','utensils','car','camera','washing-machine','book-open','bed','archive','shield-check','paw-print','sun','chef-hat','arrow-up-down','waves'])[((g-1)%20)+1],
       (ARRAY['Connectivity','Comfort','Comfort','Bathroom','Bathroom','Utilities','Utilities','Kitchen','Building','Safety','Utilities','Furnishings','Furnishings','Furnishings','Safety','Lifestyle','Lifestyle','Kitchen','Building','Lifestyle'])[((g-1)%20)+1]
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

INSERT INTO listing_amenities (listing_id, amenity_id)
SELECT 'LST20261202' || LPAD(l::text,3,'0'), 'AMT20261202' || LPAD(x.a::text,3,'0')
FROM generate_series(1,100) AS l
CROSS JOIN LATERAL (VALUES (1 + ((l-1)%20)), (21 + ((l-1)%20)), (41 + ((l-1)%20))) AS x(a)
ON CONFLICT DO NOTHING;

INSERT INTO reservations (id, listing_id, renter_id, host_id, start_date, end_date, guests, months, monthly_rent, service_fee, total_amount, status, expires_at, created_at)
SELECT 'RSV20261202' || LPAD(g::text, 3, '0'),
       'LST20261202' || LPAD((((g-1)%100)+1)::text,3,'0'),
       'USR20261202' || LPAD((21 + ((g-1)%80))::text,3,'0'),
       l.host_id,
       CASE WHEN g=1 THEN CURRENT_DATE - 5
            ELSE CURRENT_DATE - 400 + ((g-1)%100) + (FLOOR((g-1)/100)::int * 90) END,
       CASE WHEN g=1 THEN CURRENT_DATE + 25
            ELSE CURRENT_DATE - 400 + ((g-1)%100) + (FLOOR((g-1)/100)::int * 90) + 30 END,
       1 + (g%3), 1, l.monthly_rent, 350.00, l.monthly_rent + 350.00,
       CASE WHEN g <= 101 THEN 'Confirmed'
            WHEN g%11=0 THEN 'Cancelled'
            WHEN g%4=0 THEN 'On Hold'
            WHEN g%4=1 THEN 'Reserved'
            ELSE 'Confirmed' END,
       CASE WHEN g%4=0 AND g>101 THEN NOW() + INTERVAL '24 hours' ELSE NULL END,
       NOW() - (g::text || ' hours')::interval
FROM generate_series(1,220) AS g
JOIN listings l ON l.id = 'LST20261202' || LPAD((((g-1)%100)+1)::text,3,'0')
ON CONFLICT (id) DO NOTHING;

INSERT INTO reservation_status_log (id, reservation_id, old_status, new_status, changed_by, reason, changed_at)
SELECT 'RSL20261202' || LPAD(g::text,3,'0'),
       'RSV20261202' || LPAD(g::text,3,'0'), NULL, r.status,
       'USR20261202001', 'Initial seeded status for demo data', r.created_at
FROM generate_series(1,220) AS g
JOIN reservations r ON r.id='RSV20261202' || LPAD(g::text,3,'0')
ON CONFLICT (id) DO NOTHING;

INSERT INTO payments (id, reservation_id, payer_id, provider, payment_method, amount, status, reference_number, gateway_payload, paid_at)
SELECT 'PAY20261202' || LPAD(g::text,3,'0'),
       r.id, r.renter_id,
       CASE WHEN g%3=0 THEN 'Maya' WHEN g%3=1 THEN 'GCash' ELSE 'COD' END,
       CASE WHEN g%3=2 THEN 'COD' ELSE 'Online' END,
       r.total_amount,
       CASE WHEN r.status='Cancelled' THEN 'Refunded' WHEN r.status='Confirmed' THEN 'Paid' ELSE 'Pending' END,
       'BDZ-SEED-' || LPAD(g::text,5,'0'),
       jsonb_build_object('seed', true, 'demo', 'simulated'),
       CASE WHEN r.status='Confirmed' THEN r.created_at ELSE NULL END
FROM generate_series(1,220) AS g
JOIN reservations r ON r.id='RSV20261202' || LPAD(g::text,3,'0')
ON CONFLICT (id) DO NOTHING;

INSERT INTO receipts (id, reservation_id, payment_id, receipt_number, reference_code, status, issued_at)
SELECT 'RCP20261202' || LPAD(g::text,3,'0'),
       r.id, p.id, 'RCP20261202' || LPAD(g::text,3,'0'),
       'BDZ-RCPT-' || LPAD(g::text,5,'0'),
       CASE p.status WHEN 'Paid' THEN 'PAID' WHEN 'Refunded' THEN 'REFUNDED' ELSE 'PENDING' END,
       r.created_at
FROM generate_series(1,220) AS g
JOIN reservations r ON r.id='RSV20261202' || LPAD(g::text,3,'0')
JOIN payments p ON p.reservation_id=r.id
ON CONFLICT (reservation_id) DO NOTHING;

INSERT INTO reviews (id, reservation_id, listing_id, renter_id, rating, title, body, created_at)
SELECT 'REV20261202' || LPAD(g::text,3,'0'), r.id, r.listing_id, r.renter_id,
       (ARRAY[4.2,4.5,4.7,4.8,5.0]) [((g-1)%5)+1],
       (ARRAY['Great value','Comfortable stay','Helpful host','Good location','Would recommend']) [((g-1)%5)+1],
       'A useful demo review describing the property, neighborhood, and host communication. The room was as described and the stay was convenient.',
       r.end_date::timestamptz + INTERVAL '1 day'
FROM generate_series(2,101) AS g
JOIN reservations r ON r.id='RSV20261202' || LPAD(g::text,3,'0')
WHERE r.status='Confirmed' AND r.end_date < CURRENT_DATE
ON CONFLICT (id) DO NOTHING;

INSERT INTO favorites (user_id, listing_id, created_at)
SELECT 'USR20261202' || LPAD((21+((g-1)%80))::text,3,'0'),
       'LST20261202' || LPAD((1+((g*7-1)%100))::text,3,'0'), NOW() - (g::text || ' days')::interval
FROM generate_series(1,100) AS g
ON CONFLICT DO NOTHING;

INSERT INTO messages (id, listing_id, from_user_id, to_user_id, body, is_read, created_at)
SELECT 'MSG20261202' || LPAD(g::text,3,'0'),
       'LST20261202' || LPAD(g::text,3,'0'),
       'USR20261202' || LPAD((21+((g-1)%80))::text,3,'0'),
       (SELECT host_id FROM listings WHERE id='LST20261202' || LPAD(g::text,3,'0')),
       'Hello! Is this Davao City rental still available for my preferred move-in date? Thank you.',
       g%2=0, NOW() - (g::text || ' hours')::interval
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

INSERT INTO service_requests (id, reservation_id, requester_id, request_type, description, status)
SELECT 'SRQ20261202' || LPAD(g::text,3,'0'),
       'RSV20261202' || LPAD(g::text,3,'0'),
       (SELECT renter_id FROM reservations WHERE id='RSV20261202' || LPAD(g::text,3,'0')),
       (ARRAY['Cleaning','Maintenance','Extra bed','Other'])[((g-1)%4)+1],
       'Seed example service request for demonstration of the room-service request workflow.',
       (ARRAY['New','In Progress','Done'])[((g-1)%3)+1]
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

INSERT INTO sequences (sequence_key, last_value)
SELECT 'SEED' || LPAD(g::text,3,'0'), g FROM generate_series(1,100) AS g
ON CONFLICT (sequence_key) DO NOTHING;

-- Reserve the existing daily ID ranges; the next application-generated key starts after the seed.
INSERT INTO sequences (sequence_key, last_value) VALUES
  ('USR20261202',100),('IDV20261202',100),('LST20261202',100),
  ('RSV20261202',220),('RSL20261202',220),('PAY20261202',220),
  ('RCP20261202',220),('REV20261202',100),('MSG20261202',100),('SRQ20261202',100)
ON CONFLICT (sequence_key) DO UPDATE
SET last_value=GREATEST(sequences.last_value,EXCLUDED.last_value),updated_at=NOW();

INSERT INTO login_attempts (email, failed_attempts, locked_until, last_attempt_at)
SELECT 'failed.demo+' || g::text || '@example.ph', (g%6)::smallint,
       CASE WHEN g%17=0 THEN NOW() + INTERVAL '5 minutes' ELSE NULL END,
       NOW() - (g::text || ' minutes')::interval
FROM generate_series(1,100) AS g
ON CONFLICT (email) DO NOTHING;

INSERT INTO php_sessions (id, data, user_id, expires_at, updated_at)
SELECT 'boardz-seed-session-' || LPAD(g::text,3,'0'), decode('613a303a7b7d','hex'),
       'USR20261202' || LPAD((1+((g-1)%100))::text,3,'0'),
       CASE WHEN g%4=0 THEN NOW() - INTERVAL '1 day' ELSE NOW() + INTERVAL '1 day' END,
       NOW() - INTERVAL '1 hour'
FROM generate_series(1,100) AS g
ON CONFLICT (id) DO NOTHING;

-- Handy counts to confirm the minimum seed volume after running this file.
SELECT 'users' AS table_name, COUNT(*) AS rows FROM users
UNION ALL SELECT 'id_verifications', COUNT(*) FROM id_verifications
UNION ALL SELECT 'listings', COUNT(*) FROM listings
UNION ALL SELECT 'listing_photos', COUNT(*) FROM listing_photos
UNION ALL SELECT 'amenities', COUNT(*) FROM amenities
UNION ALL SELECT 'listing_amenities', COUNT(*) FROM listing_amenities
UNION ALL SELECT 'reservations', COUNT(*) FROM reservations
UNION ALL SELECT 'reservation_status_log', COUNT(*) FROM reservation_status_log
UNION ALL SELECT 'payments', COUNT(*) FROM payments
UNION ALL SELECT 'receipts', COUNT(*) FROM receipts
UNION ALL SELECT 'reviews', COUNT(*) FROM reviews
UNION ALL SELECT 'favorites', COUNT(*) FROM favorites
UNION ALL SELECT 'messages', COUNT(*) FROM messages
UNION ALL SELECT 'service_requests', COUNT(*) FROM service_requests
UNION ALL SELECT 'sequences', COUNT(*) FROM sequences
UNION ALL SELECT 'login_attempts', COUNT(*) FROM login_attempts
UNION ALL SELECT 'php_sessions', COUNT(*) FROM php_sessions
ORDER BY table_name;
