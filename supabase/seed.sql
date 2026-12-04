-- BOARDz fresh-install seed data.
-- Creates 20 amenities, one initial admin, two DEMO hosts, two DEMO renters,
-- and four sample Davao rental listings owned by the demo host accounts.
-- Demo profiles are synthetic training accounts, not real verified people.
-- Sample listing photographs are illustrative Unsplash URLs, not actual property photos.
-- Remove/change demo accounts and listings before presenting BOARDz as a live marketplace.

INSERT INTO amenities (id, name, icon, category) VALUES
('AMT001','Wi-Fi','wifi','Connectivity'),
('AMT002','Air conditioning','snowflake','Comfort'),
('AMT003','Electric fan','fan','Comfort'),
('AMT004','Private bathroom','bath','Bathroom'),
('AMT005','Shared bathroom','bath','Bathroom'),
('AMT006','Water included','droplet','Utilities'),
('AMT007','Electricity included','zap','Utilities'),
('AMT008','Cooking allowed','utensils','Kitchen'),
('AMT009','Parking','car','Building'),
('AMT010','CCTV','camera','Safety'),
('AMT011','Laundry area','washing-machine','Utilities'),
('AMT012','Study desk','book-open','Furnishings'),
('AMT013','Bed frame','bed','Furnishings'),
('AMT014','Wardrobe / cabinet','archive','Furnishings'),
('AMT015','24-hour security','shield-check','Safety'),
('AMT016','Pet friendly','paw-print','Lifestyle'),
('AMT017','Balcony','sun','Lifestyle'),
('AMT018','Kitchenette','chef-hat','Kitchen'),
('AMT019','Elevator','arrow-up-down','Building'),
('AMT020','Swimming pool','waves','Lifestyle')
ON CONFLICT DO NOTHING;

-- Initial administrator. Password: BzAdmin!F7Eg7At-y-J9W59!sYbQ
-- Change this password before public launch.
INSERT INTO users (
  id, full_name, email, phone, password_hash, role,
  verification_status, is_active
) VALUES (
  'USR20261204001',
  'BOARDz Administrator',
  'admin@boardz.ph',
  '09170000000',
  '$2y$12$zb7gS8M.r7JkPw9WRU6PNuFaWNmleeHTdFRkQoRkvbmQFcFJs7Hqq',
  'admin',
  'Verified',
  TRUE
)
ON CONFLICT (email) DO NOTHING;

-- DEMO host and renter profiles for testing only.
-- Demo host password: DemoHost!2026
-- Demo renter password: DemoRenter!2026
-- Their verification status is pre-set to Verified only to support a school demo.
-- These are synthetic identities and do not represent real ID-verified people.
INSERT INTO users (
  id, full_name, email, phone, password_hash, role,
  verification_status, is_active
) VALUES
(
  'USR20261204002','Demo Host - Maria Santos','demo.host.maria@boardz.ph','09170000001',
  '$2y$12$sgf/0OEnT6uSfnE7L.6UR.XFRCRk7sezHTk3iMeAqBgymECTGf1jK','host','Verified',TRUE
),
(
  'USR20261204003','Demo Host - Juan Dela Cruz','demo.host.juan@boardz.ph','09170000002',
  '$2y$12$sgf/0OEnT6uSfnE7L.6UR.XFRCRk7sezHTk3iMeAqBgymECTGf1jK','host','Verified',TRUE
),
(
  'USR20261204004','Demo Renter - Ana Reyes','demo.renter.ana@boardz.ph','09170000003',
  '$2y$12$lIzbZauOOO7fzDTI/Af.Bu9uui8MPvqeUGMpf838BwcBJ/JlOBWGK','renter','Verified',TRUE
),
(
  'USR20261204005','Demo Renter - Marco Garcia','demo.renter.marco@boardz.ph','09170000004',
  '$2y$12$lIzbZauOOO7fzDTI/Af.Bu9uui8MPvqeUGMpf838BwcBJ/JlOBWGK','renter','Verified',TRUE
)
ON CONFLICT (email) DO NOTHING;

-- Sample rental listings are owned by the seeded host demo accounts.
-- They appear in the host's My Listings dashboard and in public Explore.
INSERT INTO listings (
  id, host_id, title, property_type, description, street, barangay, city,
  monthly_rent, max_guests, bedrooms, bathrooms, status, is_featured
) VALUES
(
  'LST20261204001','USR20261204002','Demo - Furnished room near Abreeza', 'Room',
  'Illustrative furnished room for a student or young professional. The sample listing includes a bed, study area, Wi-Fi, and nearby access to shops and public transport. Contact the demo host to discuss actual availability.',
  'J.P. Laurel Avenue','Bajada','Davao City',6500,1,1,1,'Published',TRUE
),
(
  'LST20261204002','USR20261204002','Demo - Shared bedspace near USEP', 'Bedspace',
  'Illustrative shared bedspace listing for students near the University of Southeastern Philippines. The sample description demonstrates amenities, monthly pricing, and host contact features. Confirm all actual details with a real host before using a property.',
  'Claro M. Recto Street','Obrero','Davao City',3800,1,0,1,'Published',TRUE
),
(
  'LST20261204003','USR20261204003','Demo - Modern studio near SM Lanang', 'Studio',
  'Illustrative studio unit with a compact kitchen area, private bathroom, air conditioning, and a bright living space. This is sample content for testing gallery, amenities, messaging, and reservation flows.',
  'J.P. Laurel Avenue','Lanang','Davao City',12500,2,1,1,'Published',FALSE
),
(
  'LST20261204004','USR20261204003','Demo - Comfortable apartment in Matina', 'Apartment',
  'Illustrative apartment listing with a separate sleeping area, kitchenette, laundry access, and parking. It is included as a sample property owned by the demo host account for demonstrating host listing management.',
  'MacArthur Highway','Matina','Davao City',9500,2,1,1,'Published',FALSE
)
ON CONFLICT (id) DO NOTHING;

-- Illustrative remote stock photographs. Production hosts upload their own images
-- to Supabase Storage through BOARDz; these seed URLs are not user-uploaded photos.
INSERT INTO listing_photos (id, listing_id, storage_path, alt_text, sort_order, is_cover) VALUES
('LPH20261204001','LST20261204001','https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?w=1200&auto=format&fit=crop&q=80','Demo furnished room - main view',0,TRUE),
('LPH20261204002','LST20261204001','https://images.unsplash.com/photo-1540518614846-7eded433c457?w=1200&auto=format&fit=crop&q=80','Demo furnished room - bedroom',1,FALSE),
('LPH20261204003','LST20261204001','https://images.unsplash.com/photo-1484154218962-a197022b5858?w=1200&auto=format&fit=crop&q=80','Demo furnished room - kitchen area',2,FALSE),
('LPH20261204004','LST20261204002','https://images.unsplash.com/photo-1502672260266-1c1ef2d93688?w=1200&auto=format&fit=crop&q=80','Demo shared bedspace - room view',0,TRUE),
('LPH20261204005','LST20261204002','https://images.unsplash.com/photo-1554995207-c18c203602cb?w=1200&auto=format&fit=crop&q=80','Demo shared bedspace - sleeping area',1,FALSE),
('LPH20261204006','LST20261204003','https://images.unsplash.com/photo-1560185008-b033106af5c3?w=1200&auto=format&fit=crop&q=80','Demo studio - main view',0,TRUE),
('LPH20261204007','LST20261204003','https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?w=1200&auto=format&fit=crop&q=80','Demo studio - living area',1,FALSE),
('LPH20261204008','LST20261204003','https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=1200&auto=format&fit=crop&q=80','Demo studio - interior detail',2,FALSE),
('LPH20261204009','LST20261204003','https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?w=1200&auto=format&fit=crop&q=80','Demo studio - kitchen detail',3,FALSE),
('LPH20261204010','LST20261204004','https://images.unsplash.com/photo-1564013799919-ab600027ffc6?w=1200&auto=format&fit=crop&q=80','Demo apartment - exterior view',0,TRUE),
('LPH20261204011','LST20261204004','https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=1200&auto=format&fit=crop&q=80','Demo apartment - living area',1,FALSE),
('LPH20261204012','LST20261204004','https://images.unsplash.com/photo-1484154218962-a197022b5858?w=1200&auto=format&fit=crop&q=80','Demo apartment - kitchen',2,FALSE)
ON CONFLICT (id) DO NOTHING;

-- Connect each sample listing to relevant clean amenities.
INSERT INTO listing_amenities (listing_id, amenity_id) VALUES
('LST20261204001','AMT001'),('LST20261204001','AMT002'),('LST20261204001','AMT012'),('LST20261204001','AMT013'),('LST20261204001','AMT014'),
('LST20261204002','AMT001'),('LST20261204002','AMT003'),('LST20261204002','AMT005'),('LST20261204002','AMT006'),('LST20261204002','AMT015'),
('LST20261204003','AMT001'),('LST20261204003','AMT002'),('LST20261204003','AMT004'),('LST20261204003','AMT018'),('LST20261204003','AMT019'),
('LST20261204004','AMT001'),('LST20261204004','AMT002'),('LST20261204004','AMT009'),('LST20261204004','AMT011'),('LST20261204004','AMT018')
ON CONFLICT DO NOTHING;

-- Reserve ID ranges for the seeded accounts, listings, and photos.
INSERT INTO sequences (sequence_key,last_value) VALUES
('USR20261204',5),('LST20261204',4),('LPH20261204',12)
ON CONFLICT (sequence_key) DO UPDATE SET
  last_value=GREATEST(sequences.last_value,EXCLUDED.last_value),updated_at=NOW();

SELECT 'amenities' AS table_name, COUNT(*) AS rows FROM amenities;
SELECT 'users' AS table_name, COUNT(*) AS rows FROM users;
SELECT 'listings' AS table_name, COUNT(*) AS rows FROM listings;
SELECT 'listing_photos' AS table_name, COUNT(*) AS rows FROM listing_photos;
