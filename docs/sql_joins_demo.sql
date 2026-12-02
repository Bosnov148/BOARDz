-- BOARDz SQL JOIN demonstrations.
-- These query shapes are used by the PHP UI endpoints (Explore, listing details,
-- My Trips, Host dashboard, Admin, and Messages). All values are parameterized in PHP.

-- 1) Explore cards: listings + verified host + review aggregate + computed availability.
-- INNER JOIN = host profile; LEFT JOIN = listings may have zero reviews / availability record.
SELECT l.id, l.title, l.property_type, l.barangay, l.monthly_rent,
       h.full_name AS host_name, h.verification_status,
       COALESCE(rv.avg_rating, 0) AS average_rating,
       COALESCE(rv.review_count, 0) AS review_count,
       av.is_booked_now, av.available_again, av.booked_ranges
FROM listings l
INNER JOIN users h ON h.id = l.host_id
LEFT JOIN (
  SELECT listing_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
  FROM reviews GROUP BY listing_id
) rv ON rv.listing_id = l.id
LEFT JOIN listing_availability av ON av.listing_id = l.id
WHERE l.status = 'Published'
ORDER BY l.is_featured DESC, average_rating DESC, l.created_at DESC
LIMIT 12;

-- 2) Listing details: amenities and photos are independently joined to a listing.
SELECT l.id, l.title, a.name AS amenity, a.category, p.storage_path, p.sort_order
FROM listings l
LEFT JOIN listing_amenities la ON la.listing_id = l.id
LEFT JOIN amenities a ON a.id = la.amenity_id
LEFT JOIN listing_photos p ON p.listing_id = l.id
WHERE l.id = 'LST20261202001'
ORDER BY a.category, a.name, p.sort_order;

-- 3) My Trips: INNER JOIN reservation/listing/renter/host and LEFT JOIN payment/receipt,
-- because a newly created On Hold reservation may not yet have a payment or receipt.
SELECT r.id AS reservation_id, r.start_date, r.end_date, r.status,
       l.title AS listing_title, renter.full_name AS renter_name,
       host.full_name AS host_name, pay.status AS payment_status,
       pay.provider, receipt.id AS receipt_id, receipt.status AS receipt_status
FROM reservations r
INNER JOIN listings l ON l.id = r.listing_id
INNER JOIN users renter ON renter.id = r.renter_id
INNER JOIN users host ON host.id = r.host_id
LEFT JOIN LATERAL (
  SELECT p.* FROM payments p WHERE p.reservation_id = r.id
  ORDER BY p.created_at DESC LIMIT 1
) pay ON TRUE
LEFT JOIN receipts receipt ON receipt.reservation_id = r.id
WHERE r.renter_id = 'USR20261202003'
ORDER BY r.created_at DESC;

-- 4) Host dashboard: own listings, aggregate reviews and current reservations.
SELECT l.id, l.title, l.monthly_rent,
       COALESCE(rv.average_rating, 0) AS rating,
       COALESCE(rv.review_count, 0) AS reviews,
       COUNT(r.id) FILTER (WHERE r.status = 'On Hold') AS on_hold_count,
       COUNT(r.id) FILTER (WHERE r.status = 'Reserved') AS reserved_count,
       COUNT(r.id) FILTER (WHERE r.status = 'Confirmed') AS confirmed_count
FROM listings l
INNER JOIN users host ON host.id = l.host_id
LEFT JOIN (
  SELECT listing_id, AVG(rating) AS average_rating, COUNT(*) AS review_count
  FROM reviews GROUP BY listing_id
) rv ON rv.listing_id = l.id
LEFT JOIN reservations r ON r.listing_id = l.id
WHERE l.host_id = 'USR20261202002'
GROUP BY l.id, l.title, l.monthly_rent, rv.average_rating, rv.review_count
ORDER BY l.created_at DESC;

-- 5) Admin dashboard: aggregate related tables with subqueries so zero-count entities remain visible.
SELECT
  (SELECT COUNT(*) FROM users) AS users_total,
  (SELECT COUNT(*) FROM listings WHERE status = 'Published') AS published_listings,
  (SELECT COUNT(*) FROM reservations) AS reservations_total,
  (SELECT COUNT(*) FROM reservations WHERE status = 'On Hold') AS on_hold_total,
  (SELECT COUNT(*) FROM id_verifications WHERE status = 'Pending Verification') AS pending_id_reviews,
  (SELECT COUNT(*) FROM payments WHERE status = 'Paid') AS paid_payment_count,
  (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Paid') AS paid_total;

-- 6) Messages inbox: INNER JOIN message participants and listing title.
SELECT m.id, l.title AS listing_title, sender.full_name AS sender_name,
       recipient.full_name AS recipient_name, m.body, m.is_read, m.created_at
FROM messages m
INNER JOIN listings l ON l.id = m.listing_id
INNER JOIN users sender ON sender.id = m.from_user_id
INNER JOIN users recipient ON recipient.id = m.to_user_id
WHERE m.from_user_id = 'USR20261202003' OR m.to_user_id = 'USR20261202003'
ORDER BY m.created_at DESC;
