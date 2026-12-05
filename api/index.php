<?php
declare(strict_types=1);

// Never let PHP diagnostics corrupt API JSON or expose server paths to visitors.
// All diagnostics remain available in the Vercel function logs.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('html_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/session_handler.php';
require_once __DIR__ . '/../src/security.php';
require_once __DIR__ . '/../src/storage.php';
require_once __DIR__ . '/../src/payments.php';

date_default_timezone_set('Asia/Manila');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/api', PHP_URL_PATH) ?: '/api';
$path = preg_replace('#^/api#', '', $path) ?: '/';
$path = '/' . trim($path, '/');
if ($path === '//') $path = '/';

function expire_holds(PDO $pdo): int
{
    $pdo->beginTransaction();
    try {
        set_reservation_audit_context($pdo, null, 'On Hold expired after 24 hours.');
        $stmt = $pdo->prepare("UPDATE reservations SET status='Cancelled', cancelled_at=NOW(), updated_at=NOW() WHERE status='On Hold' AND expires_at IS NOT NULL AND expires_at < NOW() RETURNING id");
        $stmt->execute();
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $pdo->commit();
        return count($ids);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function photo_url(string $path): string
{
    if (preg_match('#^https?://#i', $path)) return $path;
    $base = rtrim((string)getenv('SUPABASE_URL'), '/');
    return $base . '/storage/v1/object/public/listing-photos/' . implode('/', array_map('rawurlencode', explode('/', $path)));
}

function listing_base_sql(): string
{
    return "SELECT l.id, l.host_id, l.title, l.property_type, l.description, l.street, l.barangay, l.city,
                   l.monthly_rent, l.max_guests, l.bedrooms, l.bathrooms, l.status, l.is_featured, l.created_at,
                   u.full_name AS host_name, u.verification_status AS host_verification,
                   COALESCE(rv.avg_rating, 0)::numeric(2,1) AS rating, COALESCE(rv.review_count, 0)::int AS review_count,
                   av.is_booked_now, av.available_again, av.booked_ranges,
                   (SELECT storage_path FROM listing_photos p WHERE p.listing_id=l.id ORDER BY p.is_cover DESC, p.sort_order LIMIT 1) AS cover_path,
                   (SELECT COUNT(*) FROM listing_photos pc WHERE pc.listing_id=l.id)::int AS photo_count
            FROM listings l
            INNER JOIN users u ON u.id=l.host_id
            LEFT JOIN (SELECT listing_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count FROM reviews GROUP BY listing_id) rv ON rv.listing_id=l.id
            LEFT JOIN listing_availability av ON av.listing_id=l.id";
}

function listing_shape(array $row): array
{
    $ranges = $row['booked_ranges'] ?? '[]';
    if (is_string($ranges)) $ranges = json_decode($ranges, true) ?: [];
    $cover = $row['cover_path'] ?? null;
    return [
        'id' => $row['id'], 'host_id' => $row['host_id'], 'title' => $row['title'],
        'property_type' => $row['property_type'], 'description' => $row['description'],
        'street' => $row['street'], 'barangay' => $row['barangay'], 'city' => $row['city'],
        'monthly_rent' => (float)$row['monthly_rent'], 'max_guests' => (int)$row['max_guests'],
        'bedrooms' => (int)$row['bedrooms'], 'bathrooms' => (int)$row['bathrooms'], 'status' => $row['status'],
        'host_name' => $row['host_name'], 'host_verified' => $row['host_verification'] === 'Verified',
        'rating' => (float)$row['rating'], 'review_count' => (int)$row['review_count'],
        'cover_url' => $cover ? photo_url((string)$cover) : '', 'photo_count' => (int)($row['photo_count'] ?? 0),
        'availability' => [
            'status' => !empty($row['is_booked_now']) ? 'Booked' : 'Available',
            'available_again' => $row['available_again'] ? (string)$row['available_again'] : null,
            'booked_ranges' => $ranges,
        ],
        'is_featured' => (bool)$row['is_featured'], 'created_at' => $row['created_at'],
    ];
}

function fetch_listing(PDO $pdo, string $id, bool $allowNonPublished = false): ?array
{
    $sql = listing_base_sql() . ' WHERE l.id=:id' . ($allowNonPublished ? '' : " AND l.status='Published'");
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $listing = listing_shape($row);

    $photos = $pdo->prepare('SELECT id, storage_path, alt_text, sort_order, is_cover FROM listing_photos WHERE listing_id=:id ORDER BY is_cover DESC, sort_order');
    $photos->execute(['id' => $id]);
    $listing['photos'] = array_map(static fn(array $p): array => [
        'id' => $p['id'], 'url' => photo_url((string)$p['storage_path']), 'alt' => $p['alt_text'], 'sort_order' => (int)$p['sort_order'], 'is_cover' => (bool)$p['is_cover'],
    ], $photos->fetchAll());

    $amenities = $pdo->prepare('SELECT a.id, a.name, a.icon, a.category FROM listing_amenities la INNER JOIN amenities a ON a.id=la.amenity_id WHERE la.listing_id=:id ORDER BY a.category, a.name');
    $amenities->execute(['id' => $id]);
    $listing['amenities'] = $amenities->fetchAll();

    $reviews = $pdo->prepare('SELECT r.id, r.rating, r.title, r.body, r.created_at, u.full_name AS renter_name FROM reviews r INNER JOIN users u ON u.id=r.renter_id WHERE r.listing_id=:id ORDER BY r.created_at DESC LIMIT 30');
    $reviews->execute(['id' => $id]);
    $listing['reviews'] = $reviews->fetchAll();
    return $listing;
}


function find_or_create_message_thread(PDO $pdo, string $type, ?string $listingId, string $one, string $two, string $createdBy, string $subject=''): string
{
    $find = $pdo->prepare("SELECT id FROM message_threads WHERE thread_type=:type AND listing_id IS NOT DISTINCT FROM CAST(:listing AS TEXT) AND ((participant_one_id=:one_a AND participant_two_id=:two_a) OR (participant_one_id=:two_b AND participant_two_id=:one_b)) LIMIT 1");
    $find->execute(['type'=>$type,'listing'=>$listingId,'one_a'=>$one,'two_a'=>$two,'two_b'=>$two,'one_b'=>$one]);
    $existing = $find->fetchColumn();
    if ($existing) return (string)$existing;
    $id = new_id($pdo, 'conversation');
    try {
        $insert = $pdo->prepare('INSERT INTO message_threads(id,thread_type,listing_id,participant_one_id,participant_two_id,subject,created_by) VALUES(:id,:type,:listing,:one,:two,:subject,:created_by)');
        $insert->execute(['id'=>$id,'type'=>$type,'listing'=>$listingId,'one'=>$one,'two'=>$two,'subject'=>$subject,'created_by'=>$createdBy]);
        return $id;
    } catch (PDOException $e) {
        if ($e->getCode() !== '23505') throw $e;
        $find->execute(['type'=>$type,'listing'=>$listingId,'one_a'=>$one,'two_a'=>$two,'two_b'=>$two,'one_b'=>$one]);
        $existing = $find->fetchColumn();
        if ($existing) return (string)$existing;
        throw $e;
    }
}

function require_json_method(string $expected, string $actual): void
{
    if ($actual !== $expected) json_response(['error' => 'Method not allowed.'], 405);
}

function set_login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function api_reservation_row(PDO $pdo, string $id): ?array
{
    $stmt = $pdo->prepare("SELECT r.*, l.title AS listing_title, l.street, l.barangay, l.monthly_rent AS current_monthly_rent,
                                  h.full_name AS host_name, h.email AS host_email, h.phone AS host_phone,
                                  u.full_name AS renter_name, u.email AS renter_email, u.phone AS renter_phone
                           FROM reservations r
                           INNER JOIN listings l ON l.id=r.listing_id
                           INNER JOIN users h ON h.id=r.host_id
                           INNER JOIN users u ON u.id=r.renter_id
                           WHERE r.id=:id");
    $stmt->execute(['id' => $id]);
    $result = $stmt->fetch();
    return $result ?: null;
}

function boardz_table_exists(PDO $pdo, string $table): bool
{
    $allowed = ['notifications', 'listing_reports'];
    if (!in_array($table, $allowed, true)) return false;
    $stmt = $pdo->prepare("SELECT CASE WHEN to_regclass(:qualified_table) IS NULL THEN 0 ELSE 1 END");
    $stmt->execute(['qualified_table' => 'public.' . $table]);
    return (int)$stmt->fetchColumn() === 1;
}

function boardz_column_exists(PDO $pdo, string $table, string $column): bool
{
    if ($table !== 'listings' || $column !== 'view_count') return false;
    $stmt = $pdo->prepare("SELECT CASE WHEN EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema='public' AND table_name=:table_name AND column_name=:column_name
    ) THEN 1 ELSE 0 END");
    $stmt->execute(['table_name' => $table, 'column_name' => $column]);
    return (int)$stmt->fetchColumn() === 1;
}

try {
    // Health is deliberately independent of session initialization.
    if ($path === '/health' && $method === 'GET') {
        $pdoPgsqlAvailable = extension_loaded('pdo_pgsql');
        $curlAvailable = function_exists('curl_init');
        $curlMultiAvailable = function_exists('curl_multi_init');
        if (!$pdoPgsqlAvailable) {
            json_response([
                'ok' => false,
                'service' => 'BOARDz PHP API',
                'php' => PHP_VERSION,
                'pdo_pgsql' => false,
                'curl' => $curlAvailable,
                'curl_multi' => $curlMultiAvailable,
                'database' => 'not_checked',
                'error' => 'The PHP pdo_pgsql extension is missing from this runtime.',
            ], 503);
        }
        $pdo = db();
        $probe = $pdo->prepare('SELECT 1');
        $probe->execute();
        $probe->fetchColumn();
        $schemaCheck = $pdo->prepare("SELECT to_regclass('public.php_sessions') IS NOT NULL AND to_regclass('public.reservations') IS NOT NULL AND to_regclass('public.message_threads') IS NOT NULL AND to_regclass('public.listing_photos') IS NOT NULL");
        $schemaCheck->execute();
        $tablesRaw = $schemaCheck->fetchColumn();
        $tables = $tablesRaw === true || $tablesRaw === 't' || $tablesRaw === '1';
        json_response([
            'ok' => true,
            'service' => 'BOARDz PHP API',
            'php' => PHP_VERSION,
            'pdo_pgsql' => extension_loaded('pdo_pgsql'),
            'curl' => $curlAvailable,
            'curl_multi' => $curlMultiAvailable,
            'database' => 'connected',
            'schema_ready' => (bool)$tables,
            'storage_configured' => $curlAvailable && $curlMultiAvailable && (getenv('SUPABASE_URL') ?: '') !== '' && (getenv('SUPABASE_SERVICE_ROLE_KEY') ?: '') !== '',
            'pooler' => 'Configure DB_HOST/DB_PORT/DB_USER for Supabase session mode (5432).',
            'time' => date(DATE_ATOM),
        ]);
    }

    if ($path === '/cron/cleanup' && $method === 'GET') {
        $secret = (string)(getenv('CRON_SECRET') ?: '');
        $provided = (string)($_SERVER['HTTP_X_CRON_SECRET'] ?? '');
        $authHeader = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if ($secret === '' || (!hash_equals($secret, $provided) && !hash_equals('Bearer ' . $secret, $authHeader))) {
            json_response(['error' => 'Forbidden.'], 403);
        }
        $pdo = db();
        $expired = expire_holds($pdo);
        $sessionCleanup = $pdo->prepare('DELETE FROM php_sessions WHERE expires_at < NOW()');
        $sessionCleanup->execute();
        $sessions = $sessionCleanup->rowCount();
        $attemptCleanup = $pdo->prepare("DELETE FROM login_attempts WHERE last_attempt_at < NOW() - INTERVAL '90 days'");
        $attemptCleanup->execute();
        $attempts = $attemptCleanup->rowCount();
        json_response(['ok' => true, 'expired_holds' => $expired, 'deleted_sessions' => $sessions, 'deleted_login_attempts' => $attempts]);
    }

    $pdo = db();
    start_boardz_session($pdo);

    if ($path === '/auth/csrf' && $method === 'GET') {
        json_response(['csrf' => csrf_token(), 'user' => current_user($pdo)]);
    }
    if ($path === '/auth/me' && $method === 'GET') {
        json_response(['user' => current_user($pdo), 'csrf' => csrf_token()]);
    }

    // Optional feature detection is read-only and keeps older databases compatible.
    if ($path === '/feature-status' && $method === 'GET') {
        json_response([
            'notifications' => boardz_table_exists($pdo, 'notifications'),
            'reports' => boardz_table_exists($pdo, 'listing_reports'),
            'view_count' => boardz_column_exists($pdo, 'listings', 'view_count'),
        ]);
    }

    if ($path === '/auth/register' && $method === 'POST') {
        require_csrf();
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $idType = (string)($_POST['id_type'] ?? '');
        $idNumber = trim((string)($_POST['id_number'] ?? ''));
        $role = (string)($_POST['account_type'] ?? 'renter');
        $allowedIds = ['PhilSys', "Driver's License", 'Passport', 'UMID', 'SSS', "Voter's", 'PRC'];

        if (text_length($name) < 2 || text_length($name) > 120) throw new InvalidArgumentException('Enter your full name.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address.');
        if (!validate_phone($phone)) throw new InvalidArgumentException('Use a Philippine mobile number in 09XXXXXXXXX format.');
        if (strlen($password) < 10) throw new InvalidArgumentException('Password must contain at least 10 characters.');
        if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            throw new InvalidArgumentException('Password must include uppercase and lowercase letters and at least one number.');
        }
        if (!in_array($idType, $allowedIds, true) || $idNumber === '' || text_length($idNumber) > 80) {
            throw new InvalidArgumentException('Select an accepted ID type and enter a valid ID number.');
        }
        if (!in_array($role, ['renter','host'], true)) $role = 'renter';

        $idPhotoFile = $_FILES['id_photo'] ?? [];
        $selfieFile = $_FILES['selfie_photo'] ?? [];
        $idBytes = (int)($idPhotoFile['size'] ?? 0);
        $selfieBytes = (int)($selfieFile['size'] ?? 0);
        if ($idBytes > 3 * 1024 * 1024 || $selfieBytes > 3 * 1024 * 1024) {
            throw new InvalidArgumentException('Each ID image must be 3 MB or smaller.');
        }
        if ($idBytes < 1 || $selfieBytes < 1) {
            throw new InvalidArgumentException('Upload both your government ID photo and your selfie holding the ID.');
        }
        if ($idBytes + $selfieBytes > (int)(3.5 * 1024 * 1024)) {
            throw new InvalidArgumentException('The ID photo and selfie must total 3.5 MB or less per request.');
        }

        $existingUser = $pdo->prepare('SELECT 1 FROM users WHERE email=:email LIMIT 1');
        $existingUser->execute(['email' => $email]);
        if ($existingUser->fetchColumn()) json_response(['error' => 'An account with this email already exists. Please log in instead.'], 409);
        $existingId = $pdo->prepare('SELECT 1 FROM id_verifications WHERE id_number=:number LIMIT 1');
        $existingId->execute(['number' => $idNumber]);
        if ($existingId->fetchColumn()) json_response(['error' => 'This government ID number is already registered.'], 409);

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash) || $passwordHash === '') throw new RuntimeException('The password could not be securely processed.');

        $storedObjects = [];
        try {
            $storedObjects = upload_image_batch([
                ['file' => $idPhotoFile, 'folder' => 'ids'],
                ['file' => $selfieFile, 'folder' => 'selfies'],
            ], 'id-verifications');
            [$idPhoto, $selfiePhoto] = $storedObjects;

            $pdo->beginTransaction();
            // Recheck inside the transaction. Unique constraints provide the final concurrency guard.
            $existingUser->execute(['email' => $email]);
            if ($existingUser->fetchColumn()) throw new DomainException('An account with this email already exists. Please log in instead.');
            $existingId->execute(['number' => $idNumber]);
            if ($existingId->fetchColumn()) throw new DomainException('This government ID number is already registered.');

            $userId = new_id($pdo, 'user');
            $insertUser = $pdo->prepare("INSERT INTO users (id, full_name, email, phone, password_hash, role, verification_status) VALUES (:id, :name, :email, :phone, :hash, :role, 'Pending Verification')");
            $insertUser->execute([
                'id' => $userId,
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'hash' => $passwordHash,
                'role' => $role,
            ]);

            $verificationId = new_id($pdo, 'verification');
            $insertVerification = $pdo->prepare('INSERT INTO id_verifications (id, user_id, id_type, id_number, id_photo_path, selfie_photo_path) VALUES (:id, :user, :type, :number, :photo, :selfie)');
            $insertVerification->execute([
                'id' => $verificationId,
                'user' => $userId,
                'type' => $idType,
                'number' => $idNumber,
                'photo' => $idPhoto,
                'selfie' => $selfiePhoto,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($storedObjects as $object) delete_storage_object('id-verifications', $object);
            if ($e instanceof PDOException && $e->getCode() === '23505') {
                throw new InvalidArgumentException('That email or government ID number is already registered.');
            }
            throw $e;
        }

        $user = [
            'id' => $userId,
            'full_name' => $name,
            'email' => $email,
            'phone' => $phone,
            'role' => $role,
            'verification_status' => 'Pending Verification',
        ];
        set_login_session($user);
        json_response([
            'user' => $user,
            'csrf' => csrf_token(),
            'message' => 'Account created successfully. Your ID verification is pending admin review.',
        ], 201);
    }

    if ($path === '/auth/login' && $method === 'POST') {
        require_csrf();
        $data = request_data();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') throw new InvalidArgumentException('Enter your email and password.');
        $attempt = $pdo->prepare('SELECT failed_attempts, locked_until FROM login_attempts WHERE email=:email');
        $attempt->execute(['email'=>$email]);
        $lock = $attempt->fetch();
        if ($lock && $lock['locked_until'] && strtotime((string)$lock['locked_until']) > time()) json_response(['error'=>'Too many failed attempts. Try again after the lockout period.'], 429);
        $stmt = $pdo->prepare('SELECT id,full_name,email,phone,password_hash,role,verification_status,is_active FROM users WHERE email=:email');
        $stmt->execute(['email'=>$email]);
        $userRow = $stmt->fetch();
        if (!$userRow || !$userRow['is_active'] || !password_verify($password, (string)$userRow['password_hash'])) {
            $pdo->prepare("INSERT INTO login_attempts(email,failed_attempts,last_attempt_at) VALUES(:email,1,NOW()) ON CONFLICT(email) DO UPDATE SET failed_attempts=LEAST(5,login_attempts.failed_attempts+1), locked_until=CASE WHEN login_attempts.failed_attempts+1>=5 THEN NOW()+INTERVAL '15 minutes' ELSE NULL END,last_attempt_at=NOW()")
                ->execute(['email'=>$email]);
            json_response(['error'=>'Email or password is incorrect.'], 401);
        }
        $pdo->prepare('INSERT INTO login_attempts(email,failed_attempts,locked_until,last_attempt_at) VALUES(:email,0,NULL,NOW()) ON CONFLICT(email) DO UPDATE SET failed_attempts=0,locked_until=NULL,last_attempt_at=NOW()')->execute(['email'=>$email]);
        unset($userRow['password_hash'], $userRow['is_active']);
        set_login_session($userRow);
        json_response(['user'=>$userRow,'csrf'=>csrf_token(),'message'=>'Welcome back.']);
    }

    if ($path === '/auth/logout' && $method === 'POST') {
        require_csrf();
        $_SESSION = [];
        session_destroy();
        json_response(['ok'=>true]);
    }

    if ($path === '/listings' && $method === 'GET') {
        expire_holds($pdo); // Lazy safety net for On Hold expiry.
        $q = trim((string)($_GET['q'] ?? ''));
        $type = trim((string)($_GET['type'] ?? ''));
        $barangay = trim((string)($_GET['barangay'] ?? ''));
        $maxPrice = (float)($_GET['max_price'] ?? 9999999);
        $minPrice = max(0, (float)($_GET['min_price'] ?? 0));
        $rating = max(0, min(5, (float)($_GET['rating'] ?? 0)));
        $guests = max(1, (int)($_GET['guests'] ?? 1));
        $checkIn = trim((string)($_GET['check_in'] ?? ''));
        $checkOut = trim((string)($_GET['check_out'] ?? ''));
        $sort = (string)($_GET['sort'] ?? 'recommended');
        $sortSql = match ($sort) {
            'price_asc' => 'l.monthly_rent ASC, l.created_at DESC',
            'price_desc' => 'l.monthly_rent DESC, l.created_at DESC',
            'top_rated' => 'rating DESC, review_count DESC, l.created_at DESC',
            'newest' => 'l.created_at DESC',
            default => 'l.is_featured DESC, rating DESC, l.created_at DESC',
        };
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(24, max(6, (int)($_GET['limit'] ?? 12)));
        $where = ["l.status='Published'", 'l.monthly_rent BETWEEN :min_price AND :max_price', 'l.max_guests >= :guests', 'COALESCE(rv.avg_rating,0) >= :rating'];
        $params = ['min_price'=>$minPrice,'max_price'=>$maxPrice,'guests'=>$guests,'rating'=>$rating];
        if ($q !== '') { $where[] = '(l.title ILIKE :q_title OR l.barangay ILIKE :q_barangay OR l.street ILIKE :q_street OR l.description ILIKE :q_description)'; $params['q_title']='%'.$q.'%'; $params['q_barangay']='%'.$q.'%'; $params['q_street']='%'.$q.'%'; $params['q_description']='%'.$q.'%'; }
        if (($_GET['verified_host'] ?? '') === '1') { $where[] = "u.verification_status='Verified'"; }
        if ($type !== '' && $type !== 'all') { $where[]='l.property_type=:type'; $params['type']=$type; }
        if ($barangay !== '' && $barangay !== 'all') { $where[]='l.barangay=:barangay'; $params['barangay']=$barangay; }
        $amenityRaw = trim((string)($_GET['amenities'] ?? ''));
        if ($amenityRaw !== '') {
            $amenityIds = array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', $amenityRaw)), static fn($v) => $v !== '' && strlen($v) <= 80))), 0, 10);
            foreach ($amenityIds as $i => $amenityId) { $key = 'amenity_' . $i; $where[] = 'EXISTS (SELECT 1 FROM listing_amenities la_filter WHERE la_filter.listing_id=l.id AND la_filter.amenity_id=:' . $key . ')'; $params[$key] = $amenityId; }
        }
        if ($checkIn !== '' && $checkOut !== '' && validate_date($checkIn) && validate_date($checkOut) && $checkOut > $checkIn) {
            $where[] = "NOT EXISTS (SELECT 1 FROM reservations ar WHERE ar.listing_id=l.id AND ar.status IN ('Confirmed','Reserved','On Hold') AND daterange(ar.start_date,ar.end_date,'[)') && daterange(CAST(:check_in AS date),CAST(:check_out AS date),'[)'))";
            $params['check_in']=$checkIn; $params['check_out']=$checkOut;
        }
        $base = listing_base_sql() . ' WHERE ' . implode(' AND ', $where);
        $count = $pdo->prepare('SELECT COUNT(*) FROM (' . $base . ') found');
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $query = $pdo->prepare($base . ' ORDER BY ' . $sortSql . ' LIMIT :limit OFFSET :offset');
        foreach ($params as $key=>$value) $query->bindValue(':' . $key, $value);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page-1)*$limit, PDO::PARAM_INT);
        $query->execute();
        $rows = array_map('listing_shape', $query->fetchAll());
        $viewer = current_user($pdo);
        if ($viewer && $rows) { $favStmt = $pdo->prepare('SELECT listing_id FROM favorites WHERE user_id=:user'); $favStmt->execute(['user'=>$viewer['id']]); $favIds = array_flip($favStmt->fetchAll(PDO::FETCH_COLUMN)); foreach ($rows as &$row) { $row['is_favorite'] = isset($favIds[$row['id']]); } unset($row); }
        json_response(['items'=>$rows,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/$limit)]);
    }

    if (preg_match('#^/listings/([A-Za-z0-9_-]+)$#', $path, $m) && $method === 'GET') {
        expire_holds($pdo);
        $user = current_user($pdo);
        $item = fetch_listing($pdo, $m[1]);
        if ($item && $item['status']==='Published' && boardz_column_exists($pdo, 'listings', 'view_count') && (!isset($_SESSION['viewed_listings'][$m[1]]) || $_SESSION['viewed_listings'][$m[1]] < time()-1800)) {
            $pdo->prepare("UPDATE listings SET view_count=view_count+1 WHERE id=:id AND status='Published'")->execute(['id'=>$m[1]]);
            $_SESSION['viewed_listings'][$m[1]]=time();
        }
        if (!$item && $user && ($user['role']==='admin' || (($_GET['manage'] ?? '')==='1'))) {
            $item = fetch_listing($pdo, $m[1], true);
            if ($item && $user['role']!=='admin' && $item['host_id']!==$user['id']) $item=null;
        }
        if (!$item) json_response(['error'=>'Listing not found.'], 404);
        if ($user) {
            $fav = $pdo->prepare('SELECT 1 FROM favorites WHERE user_id=:user AND listing_id=:listing');
            $fav->execute(['user'=>$user['id'],'listing'=>$m[1]]);
            $item['is_favorite'] = (bool)$fav->fetchColumn();
        } else $item['is_favorite'] = false;
        json_response(['item'=>$item]);
    }

    if ($path === '/listings' && $method === 'POST') {
        require_csrf();
        $user = require_verified($pdo, ['host','admin']);
        $data = request_data();
        $title = trim((string)($data['title'] ?? ''));
        $type = (string)($data['property_type'] ?? '');
        $description = trim((string)($data['description'] ?? ''));
        $street = trim((string)($data['street'] ?? ''));
        $barangay = trim((string)($data['barangay'] ?? ''));
        $rent = (float)($data['monthly_rent'] ?? 0);
        $allowedTypes = ['Bedspace','Room','Studio','Apartment','House','Condo','Boarding House','Dormitory'];
        if (text_length($title)<8 || text_length($title)>150 || text_length($description)<20 || text_length($description)>5000 || $street==='' || $barangay==='' || $rent<=0 || !in_array($type,$allowedTypes,true)) {
            throw new InvalidArgumentException('Complete the listing details with a valid property type and monthly rent.');
        }
        $amenityIds = $data['amenities'] ?? [];
        if (!is_array($amenityIds)) $amenityIds = [];
        $pdo->beginTransaction();
        try {
            $id = new_id($pdo,'listing');
            $stmt = $pdo->prepare("INSERT INTO listings(id,host_id,title,property_type,description,street,barangay,monthly_rent,max_guests,bedrooms,bathrooms,status) VALUES(:id,:host,:title,:type,:description,:street,:barangay,:rent,:guests,:bedrooms,:bathrooms,'Draft')");
            $stmt->execute(['id'=>$id,'host'=>$user['id'],'title'=>$title,'type'=>$type,'description'=>$description,'street'=>$street,'barangay'=>$barangay,'rent'=>$rent,'guests'=>max(1,min(30,(int)($data['max_guests']??1))),'bedrooms'=>max(0,min(20,(int)($data['bedrooms']??1))),'bathrooms'=>max(0,min(20,(int)($data['bathrooms']??1)))]);
            $link = $pdo->prepare('INSERT INTO listing_amenities(listing_id,amenity_id) SELECT :listing,id FROM amenities WHERE id=:amenity ON CONFLICT DO NOTHING');
            foreach (array_slice(array_unique(array_filter($amenityIds,'is_string')),0,40) as $amenityId) $link->execute(['listing'=>$id,'amenity'=>$amenityId]);
            $pdo->commit();
        } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
        json_response(['id'=>$id,'status'=>'Draft','message'=>'Listing details saved. Upload at least one photo to publish.'],201);
    }

    if (preg_match('#^/listings/([A-Za-z0-9_-]+)/photos$#',$path,$m) && $method==='POST') {
        require_csrf();
        $user=require_verified($pdo,['host','admin']);
        $listingId=$m[1];
        $pdo->beginTransaction();
        $stored=null;
        try {
            $lock=$pdo->prepare('SELECT id,host_id,status,title FROM listings WHERE id=:id FOR UPDATE');
            $lock->execute(['id'=>$listingId]);$listing=$lock->fetch();
            if(!$listing) json_response(['error'=>'Listing not found.'],404);
            require_owner_or_admin($user,(string)$listing['host_id']);
            if($listing['status']==='Archived') throw new DomainException('Archived listings cannot receive photos.');
            $countStmt=$pdo->prepare('SELECT COUNT(*) AS photo_count, COALESCE(MAX(sort_order),-1)+1 AS next_sort FROM listing_photos WHERE listing_id=:id');$countStmt->execute(['id'=>$listingId]);$photoStats=$countStmt->fetch();$count=(int)$photoStats['photo_count'];$nextSort=(int)$photoStats['next_sort'];
            if($count>=10) throw new DomainException('A listing can contain up to 10 photos.');
            $stored=upload_image($_FILES['photo']??[],'listing-photos','listings/'.$listingId);
            $photoId=new_id($pdo,'photo');
            $insert=$pdo->prepare('INSERT INTO listing_photos(id,listing_id,storage_path,alt_text,sort_order,is_cover) VALUES(:id,:listing,:path,:alt,:sort,:cover)');
            $insert->execute(['id'=>$photoId,'listing'=>$listingId,'path'=>$stored,'alt'=>$listing['title'].' property photo','sort'=>$nextSort,'cover'=>$count===0]);
            $pdo->commit();
            json_response(['id'=>$photoId,'storage_path'=>$stored,'sort_order'=>$nextSort,'is_cover'=>$count===0,'photo_count'=>$count+1],201);
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            if($stored) delete_storage_object('listing-photos',$stored);
            throw $e;
        }
    }

    if (preg_match('#^/listings/([A-Za-z0-9_-]+)/publish$#',$path,$m) && $method==='POST') {
        require_csrf();$user=require_verified($pdo,['host','admin']);
        $pdo->beginTransaction();
        try {
            $lock=$pdo->prepare('SELECT id,host_id,status FROM listings WHERE id=:id FOR UPDATE');$lock->execute(['id'=>$m[1]]);$listing=$lock->fetch();
            if(!$listing)json_response(['error'=>'Listing not found.'],404);
            require_owner_or_admin($user,(string)$listing['host_id']);
            $count=$pdo->prepare('SELECT COUNT(*) FROM listing_photos WHERE listing_id=:id');$count->execute(['id'=>$m[1]]);
            if((int)$count->fetchColumn()<1)throw new DomainException('Upload at least one photo before publishing this place.');
            $pdo->prepare("UPDATE listings SET status='Published' WHERE id=:id")->execute(['id'=>$m[1]]);
            $pdo->commit();
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        json_response(['item'=>fetch_listing($pdo,$m[1],true),'message'=>'Your place is now published.']);
    }

    if (preg_match('#^/listings/([A-Za-z0-9_-]+)/photos/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='DELETE') {
        require_csrf();$user=require_verified($pdo,['host','admin']);
        $stmt=$pdo->prepare('SELECT l.host_id,p.storage_path,p.is_cover FROM listing_photos p INNER JOIN listings l ON l.id=p.listing_id WHERE p.listing_id=:listing AND p.id=:photo');
        $stmt->execute(['listing'=>$m[1],'photo'=>$m[2]]);$photo=$stmt->fetch();
        if(!$photo)json_response(['error'=>'Photo not found.'],404);
        require_owner_or_admin($user,(string)$photo['host_id']);
        $remaining=$pdo->prepare('SELECT COUNT(*) FROM listing_photos WHERE listing_id=:listing');$remaining->execute(['listing'=>$m[1]]);
        $listingStatus=$pdo->prepare('SELECT status FROM listings WHERE id=:id');$listingStatus->execute(['id'=>$m[1]]);
        if((int)$remaining->fetchColumn()<=1 && $listingStatus->fetchColumn()==='Published')throw new DomainException('A published listing must keep at least one photo.');
        $pdo->prepare('DELETE FROM listing_photos WHERE id=:id')->execute(['id'=>$m[2]]);
        delete_storage_object('listing-photos',(string)$photo['storage_path']);
        if($photo['is_cover']){$next=$pdo->prepare('SELECT id FROM listing_photos WHERE listing_id=:listing ORDER BY sort_order,id LIMIT 1');$next->execute(['listing'=>$m[1]]);$nextId=$next->fetchColumn();if($nextId)$pdo->prepare('UPDATE listing_photos SET is_cover=TRUE WHERE id=:id')->execute(['id'=>$nextId]);}
        json_response(['ok'=>true]);
    }

    if (preg_match('#^/listings/([A-Za-z0-9_-]+)$#', $path, $m) && $method === 'PATCH') {
        require_csrf();
        $user = require_verified($pdo,['host','admin']);
        $data = request_data();
        $stmt = $pdo->prepare('SELECT host_id FROM listings WHERE id=:id'); $stmt->execute(['id'=>$m[1]]); $owner=$stmt->fetchColumn();
        if (!$owner) json_response(['error'=>'Listing not found.'],404);
        require_owner_or_admin($user,(string)$owner);
        $title=trim((string)($data['title']??''));$type=(string)($data['property_type']??'');$description=trim((string)($data['description']??''));$street=trim((string)($data['street']??''));$barangay=trim((string)($data['barangay']??''));$rent=(float)($data['monthly_rent']??0);
        if(text_length($title)<8||text_length($title)>150||text_length($description)<20||text_length($description)>5000||$street===''||$barangay===''||$rent<=0||!in_array($type,['Bedspace','Room','Studio','Apartment','House','Condo','Boarding House','Dormitory'],true))throw new InvalidArgumentException('Complete the listing details with a valid property type and monthly rent.');
        $stmt=$pdo->prepare('UPDATE listings SET title=:title,property_type=:type,description=:description,street=:street,barangay=:barangay,monthly_rent=:rent,max_guests=:guests,updated_at=NOW() WHERE id=:id');
        $stmt->execute(['title'=>$title,'type'=>$type,'description'=>$description,'street'=>$street,'barangay'=>$barangay,'rent'=>$rent,'guests'=>max(1,min(30,(int)($data['max_guests']??1))),'id'=>$m[1]]);
        json_response(['item'=>fetch_listing($pdo,$m[1],true)]);
    }

    if (preg_match('#^/listings/([A-Za-z0-9_-]+)$#', $path, $m) && $method === 'DELETE') {
        require_csrf(); $user=require_verified($pdo,['host','admin']);
        $stmt=$pdo->prepare('SELECT host_id FROM listings WHERE id=:id');$stmt->execute(['id'=>$m[1]]);$owner=$stmt->fetchColumn();
        if(!$owner)json_response(['error'=>'Listing not found.'],404); require_owner_or_admin($user,(string)$owner);
        $pdo->prepare("UPDATE listings SET status='Archived',updated_at=NOW() WHERE id=:id")->execute(['id'=>$m[1]]);
        json_response(['ok'=>true]);
    }

    if ($path === '/favorites' && $method === 'GET') {
        $user=require_verified($pdo);
        expire_holds($pdo);
        $stmt=$pdo->prepare(listing_base_sql() . ' INNER JOIN favorites f ON f.listing_id=l.id WHERE f.user_id=:user ORDER BY f.created_at DESC');
        $stmt->execute(['user'=>$user['id']]);
        json_response(['items'=>array_map('listing_shape',$stmt->fetchAll())]);
    }
    if (preg_match('#^/favorites/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='POST') {
        require_csrf();$user=require_verified($pdo);
        $stmt=$pdo->prepare('INSERT INTO favorites(user_id,listing_id) VALUES(:user,:listing) ON CONFLICT DO NOTHING');$stmt->execute(['user'=>$user['id'],'listing'=>$m[1]]);
        json_response(['saved'=>true]);
    }
    if (preg_match('#^/favorites/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='DELETE') {
        require_csrf();$user=require_verified($pdo);
        $pdo->prepare('DELETE FROM favorites WHERE user_id=:user AND listing_id=:listing')->execute(['user'=>$user['id'],'listing'=>$m[1]]);
        json_response(['saved'=>false]);
    }

    if ($path === '/reservations' && $method === 'GET') {
        expire_holds($pdo); $user=require_user($pdo);
        $where = $user['role']==='admin' ? 'TRUE' : '(r.renter_id=:uid_renter OR r.host_id=:uid_host)';
        $stmt=$pdo->prepare("SELECT r.*, l.title AS listing_title,l.street,l.barangay,
             h.full_name AS host_name,u.full_name AS renter_name,
             p.id AS payment_id,p.provider,p.status AS payment_status,rc.id AS receipt_id,rc.status AS receipt_status
             FROM reservations r INNER JOIN listings l ON l.id=r.listing_id
             INNER JOIN users h ON h.id=r.host_id INNER JOIN users u ON u.id=r.renter_id
             LEFT JOIN LATERAL (SELECT * FROM payments px WHERE px.reservation_id=r.id ORDER BY px.created_at DESC LIMIT 1) p ON TRUE
             LEFT JOIN receipts rc ON rc.reservation_id=r.id WHERE $where ORDER BY r.created_at DESC");
        $stmt->execute($user['role']==='admin'?[]:['uid_renter'=>$user['id'],'uid_host'=>$user['id']]);
        json_response(['items'=>$stmt->fetchAll()]);
    }

    if ($path === '/reservations' && $method === 'POST') {
        require_csrf();$user=require_verified($pdo,['renter','admin']);$data=request_data();
        $listingId=trim((string)($data['listing_id']??''));$start=trim((string)($data['start_date']??''));$end=trim((string)($data['end_date']??''));$guests=max(1,(int)($data['guests']??1));
        if($listingId===''||!validate_date($start)||!validate_date($end)||$start<date('Y-m-d')||$end<=$start)throw new InvalidArgumentException('Choose valid future check-in and check-out dates.');
        $days=(int)((new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days);
        $months=max(1,(int)ceil($days/30));
        $pdo->beginTransaction();
        try {
            $lock=$pdo->prepare("SELECT id,host_id,monthly_rent,max_guests,status FROM listings WHERE id=:id FOR UPDATE");$lock->execute(['id'=>$listingId]);$listing=$lock->fetch();
            if(!$listing||$listing['status']!=='Published')throw new InvalidArgumentException('This listing is no longer available.');
            if($listing['host_id']===$user['id'])throw new InvalidArgumentException('You cannot reserve your own listing.');
            if($guests>(int)$listing['max_guests'])throw new InvalidArgumentException('Guest count exceeds this listing limit.');
            $overlap=$pdo->prepare("SELECT 1 FROM reservations WHERE listing_id=:listing AND status IN ('Confirmed','Reserved','On Hold') AND daterange(start_date,end_date,'[)') && daterange(CAST(:start AS date),CAST(:end AS date),'[)') LIMIT 1");
            $overlap->execute(['listing'=>$listingId,'start'=>$start,'end'=>$end]);
            if($overlap->fetchColumn())throw new DomainException('Those dates are already reserved. Try different dates.');
            $reservationId=new_id($pdo,'reservation');$rent=(float)$listing['monthly_rent'];$fee=350.00;$total=$rent*$months+$fee;
            $insert=$pdo->prepare("INSERT INTO reservations(id,listing_id,renter_id,host_id,start_date,end_date,guests,months,monthly_rent,service_fee,total_amount,status,expires_at) VALUES(:id,:listing,:renter,:host,:start,:end,:guests,:months,:rent,:fee,:total,'On Hold',NOW()+INTERVAL '24 hours')");
            set_reservation_audit_context($pdo,$user['id'],'Renter created a 24-hour hold.');
            $insert->execute(['id'=>$reservationId,'listing'=>$listingId,'renter'=>$user['id'],'host'=>$listing['host_id'],'start'=>$start,'end'=>$end,'guests'=>$guests,'months'=>$months,'rent'=>$rent,'fee'=>$fee,'total'=>$total]);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); if($e instanceof PDOException && $e->getCode()==='23P01')throw new DomainException('Those dates were just reserved by another user.'); throw $e; }
        json_response(['reservation'=>api_reservation_row($pdo,$reservationId),'message'=>'Your dates are on hold for 24 hours.'],201);
    }

    if (preg_match('#^/reservations/([A-Za-z0-9_-]+)/accept$#',$path,$m) && $method==='POST') {
        require_csrf();$user=require_verified($pdo,['host','admin']);$pdo->beginTransaction();
        try{$r=lock_reservation($pdo,$m[1]);if(!$r)json_response(['error'=>'Reservation not found.'],404);require_owner_or_admin($user,$r['host_id']);if($r['status']!=='On Hold')throw new DomainException('Only an On Hold reservation can become Reserved.');if($r['expires_at'] && strtotime($r['expires_at'])<time())throw new DomainException('This hold has expired.');set_reservation_audit_context($pdo,$user['id'],'Host accepted the reservation.');$pdo->prepare("UPDATE reservations SET status='Reserved',expires_at=NULL,updated_at=NOW() WHERE id=:id")->execute(['id'=>$m[1]]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        json_response(['reservation'=>api_reservation_row($pdo,$m[1])]);
    }

    if (preg_match('#^/reservations/([A-Za-z0-9_-]+)/cancel$#',$path,$m) && $method==='POST') {
        require_csrf();$user=require_verified($pdo);$pdo->beginTransaction();
        try{$r=lock_reservation($pdo,$m[1]);if(!$r)json_response(['error'=>'Reservation not found.'],404);if($user['role']!=='admin'&&!in_array($user['id'],[$r['renter_id'],$r['host_id']],true))json_response(['error'=>'You cannot cancel this reservation.'],403);if($r['status']==='Cancelled')throw new DomainException('Reservation is already cancelled.');set_reservation_audit_context($pdo,$user['id'],'Reservation cancelled.');$pdo->prepare("UPDATE reservations SET status='Cancelled',cancelled_at=NOW(),expires_at=NULL,updated_at=NOW() WHERE id=:id")->execute(['id'=>$m[1]]);$pdo->prepare("UPDATE payments SET status='Refunded' WHERE reservation_id=:id AND status='Paid'")->execute(['id'=>$m[1]]);$pdo->prepare("UPDATE receipts SET status='REFUNDED' WHERE reservation_id=:receipt_id AND EXISTS(SELECT 1 FROM payments p WHERE p.reservation_id=:payment_id AND p.status='Refunded')")->execute(['receipt_id'=>$m[1],'payment_id'=>$m[1]]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        json_response(['ok'=>true,'reservation'=>api_reservation_row($pdo,$m[1])]);
    }

    if (preg_match('#^/payments/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='POST') {
        require_csrf();$user=require_verified($pdo,['renter','admin']);$data=request_data();$methodChoice=(string)($data['payment_method']??'Online');$reservationId=$m[1];
        if(!in_array($methodChoice,['Online','COD'],true))throw new InvalidArgumentException('Choose Online or COD.');
        $pdo->beginTransaction();
        try{
            $r=lock_reservation($pdo,$reservationId);if(!$r)json_response(['error'=>'Reservation not found.'],404);if($r['renter_id']!==$user['id']&&$user['role']!=='admin')json_response(['error'=>'You can only pay for your own reservation.'],403);
            if($r['status']==='On Hold')throw new DomainException('Your reservation is still On Hold. Wait for the host to accept it before paying.');
            if($r['status']!=='Reserved')throw new DomainException('Only a host-accepted Reserved reservation can be paid.');
            if($methodChoice==='COD'){
                $existing=$pdo->prepare("SELECT p.id,rc.id AS receipt_id FROM payments p LEFT JOIN receipts rc ON rc.reservation_id=p.reservation_id WHERE p.reservation_id=:reservation AND p.payment_method='COD' AND p.status='Pending' ORDER BY p.created_at DESC LIMIT 1");
                $existing->execute(['reservation'=>$reservationId]);$existingCod=$existing->fetch();
                if($existingCod){$pdo->commit();json_response(['payment_status'=>'Pending','reservation_status'=>'Reserved','receipt_id'=>$existingCod['receipt_id'],'message'=>'A pending COD receipt already exists.']);}
            } else {
                $pendingCod=$pdo->prepare("SELECT 1 FROM payments WHERE reservation_id=:reservation AND payment_method='COD' AND status='Pending' LIMIT 1");
                $pendingCod->execute(['reservation'=>$reservationId]);
                if($pendingCod->fetchColumn())throw new DomainException('A pending COD payment is already recorded for this reservation.');
            }
            $paymentId=new_id($pdo,'payment');
            if($methodChoice==='COD'){
                $reference='BDZ-COD-' . strtoupper(bin2hex(random_bytes(5)));
                $pdo->prepare("INSERT INTO payments(id,reservation_id,payer_id,provider,payment_method,amount,status,reference_number,gateway_payload) VALUES(:id,:reservation,:payer,'COD','COD',:amount,'Pending',:reference,'{}'::jsonb)")->execute(['id'=>$paymentId,'reservation'=>$reservationId,'payer'=>$user['id'],'amount'=>$r['total_amount'],'reference'=>$reference]);
                $receiptId=create_receipt($pdo,$reservationId,$paymentId,'PENDING');
                $pdo->commit();
                json_response(['payment_status'=>'Pending','reservation_status'=>'Reserved','receipt_id'=>$receiptId,'reservation'=>api_reservation_row($pdo,$reservationId),'message'=>'COD selected. Pay the host on move-in; your receipt is ready.'],201);
            }
            $gateway=new SimulatedPaymentGateway();$result=$gateway->charge($data,(int)round((float)$r['total_amount']*100));
            $reference=$result['reference'];
            $p=$pdo->prepare('INSERT INTO payments(id,reservation_id,payer_id,provider,payment_method,amount,status,reference_number,gateway_payload,paid_at) VALUES(:id,:reservation,:payer,:provider,\'Online\',:amount,:status_value,:reference,CAST(:payload AS jsonb),CASE WHEN :status_case=\'Paid\' THEN NOW() ELSE NULL END)');
            $p->execute(['id'=>$paymentId,'reservation'=>$reservationId,'payer'=>$user['id'],'provider'=>$result['provider'],'amount'=>$r['total_amount'],'status_value'=>$result['status'],'status_case'=>$result['status'],'reference'=>$reference,'payload'=>json_encode(['simulated'=>true,'message'=>$result['message']])]);
            $receiptId=null;
            if($result['status']==='Paid'){
                set_reservation_audit_context($pdo,$user['id'],'Simulated online payment succeeded.');
                $pdo->prepare("UPDATE reservations SET status='Confirmed',updated_at=NOW() WHERE id=:id")->execute(['id'=>$reservationId]);
                $receiptId=create_receipt($pdo,$reservationId,$paymentId,'PAID');
            }
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        json_response(['payment_status'=>$result['status'],'reservation_status'=>$result['status']==='Paid'?'Confirmed':'Reserved','receipt_id'=>$receiptId,'reference'=>$reference,'message'=>$result['message']],201);
    }

    if (preg_match('#^/reservations/([A-Za-z0-9_-]+)/cod-paid$#',$path,$m) && $method==='POST') {
        require_csrf();$user=require_verified($pdo,['host','admin']);$pdo->beginTransaction();
        try{$r=lock_reservation($pdo,$m[1]);if(!$r)json_response(['error'=>'Reservation not found.'],404);require_owner_or_admin($user,$r['host_id']);if($r['status']!=='Reserved')throw new DomainException('Only a Reserved COD booking can be marked paid.');$p=$pdo->prepare("SELECT * FROM payments WHERE reservation_id=:id AND payment_method='COD' AND status='Pending' ORDER BY created_at DESC LIMIT 1 FOR UPDATE");$p->execute(['id'=>$m[1]]);$payment=$p->fetch();if(!$payment)throw new DomainException('No pending COD payment was found.');$pdo->prepare("UPDATE payments SET status='Paid',paid_at=NOW() WHERE id=:id")->execute(['id'=>$payment['id']]);set_reservation_audit_context($pdo,$user['id'],'Host confirmed COD payment.');$pdo->prepare("UPDATE reservations SET status='Confirmed',updated_at=NOW() WHERE id=:id")->execute(['id'=>$m[1]]);$pdo->prepare("UPDATE receipts SET status='PAID' WHERE reservation_id=:id")->execute(['id'=>$m[1]]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        json_response(['ok'=>true,'reservation'=>api_reservation_row($pdo,$m[1])]);
    }

    if (preg_match('#^/receipts/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='GET') {
        $user=require_user($pdo);
        $stmt=$pdo->prepare("SELECT rc.*,r.*,l.title AS listing_title,l.street,l.barangay,h.full_name AS host_name,h.phone AS host_phone,u.full_name AS renter_name,u.phone AS renter_phone,p.provider,p.payment_method,p.amount,p.status AS payment_status,p.reference_number AS payment_reference
          FROM receipts rc INNER JOIN reservations r ON r.id=rc.reservation_id INNER JOIN listings l ON l.id=r.listing_id
          INNER JOIN users h ON h.id=r.host_id INNER JOIN users u ON u.id=r.renter_id INNER JOIN payments p ON p.id=rc.payment_id WHERE rc.id=:id");
        $stmt->execute(['id'=>$m[1]]);$receipt=$stmt->fetch();if(!$receipt)json_response(['error'=>'Receipt not found.'],404);if($user['role']!=='admin'&&!in_array($user['id'],[$receipt['renter_id'],$receipt['host_id']],true))json_response(['error'=>'Receipt access denied.'],403);json_response(['receipt'=>$receipt]);
    }

    if ($path === '/messages/threads' && $method === 'POST') {
        require_csrf();
        $user = current_user($pdo);
        if (!$user) json_response(['error'=>'Please log in to continue.'],401);
        if ($user['role']!=='admin') $user=require_verified($pdo,['renter','host']);
        $data=request_data();
        $type=(string)($data['thread_type']??'listing');
        $subject=trim((string)($data['subject']??''));
        if(text_length($subject)>120)throw new InvalidArgumentException('Conversation subject must be 120 characters or fewer.');
        if($type==='support'){
            if($user['role']==='admin'){
                $recipient=trim((string)($data['recipient_id']??''));
                $target=$pdo->prepare("SELECT id FROM users WHERE id=:id AND is_active=TRUE AND role<>'admin'");$target->execute(['id'=>$recipient]);
                if(!$target->fetchColumn())throw new InvalidArgumentException('Choose an active renter or host for the support conversation.');
                $one=$recipient;$two=$user['id'];
            } else {
                $adminStmt=$pdo->prepare("SELECT id FROM users WHERE role='admin' AND is_active=TRUE ORDER BY created_at,id LIMIT 1");$adminStmt->execute();$adminId=$adminStmt->fetchColumn();
                if(!$adminId)throw new RuntimeException('BOARDz support is not available because no active administrator is configured.');
                $one=$user['id'];$two=(string)$adminId;
            }
            $threadId=find_or_create_message_thread($pdo,'support',null,$one,$two,$user['id'],$subject!==''?$subject:'BOARDz Support');
        } elseif($type==='listing') {
            if($user['role']==='admin')json_response(['error'=>'Administrators should use BOARDz Support to contact members.'],403);
            $listingId=trim((string)($data['listing_id']??''));
            $recipient=trim((string)($data['recipient_id']??''));
            $stmt=$pdo->prepare("SELECT id,host_id FROM listings WHERE id=:id AND status='Published'");$stmt->execute(['id'=>$listingId]);$listing=$stmt->fetch();
            if(!$listing)json_response(['error'=>'Published listing not found.'],404);
            if($user['role']==='renter'){
                $one=$user['id'];$two=(string)$listing['host_id'];
            } elseif($user['role']==='host') {
                if($listing['host_id']!==$user['id'])json_response(['error'=>'You can only contact renters about your own listing.'],403);
                if($recipient==='')throw new InvalidArgumentException('Choose a renter for this conversation.');
                $allowed=$pdo->prepare('SELECT 1 FROM reservations WHERE listing_id=:listing AND host_id=:host AND renter_id=:renter');$allowed->execute(['listing'=>$listingId,'host'=>$user['id'],'renter'=>$recipient]);
                if(!$allowed->fetchColumn())json_response(['error'=>'Host conversations must be associated with a renter who reserved or requested this listing.'],403);
                $one=$recipient;$two=$user['id'];
            } else {
                if($recipient==='')throw new InvalidArgumentException('Choose a conversation participant.');
                $target=$pdo->prepare('SELECT id FROM users WHERE id=:id AND is_active=TRUE');$target->execute(['id'=>$recipient]);if(!$target->fetchColumn())throw new InvalidArgumentException('The selected participant is unavailable.');
                $one=$recipient;$two=$user['id'];
            }
            if($one===$two)throw new InvalidArgumentException('You cannot start a conversation with yourself.');
            $threadId=find_or_create_message_thread($pdo,'listing',$listingId,$one,$two,$user['id'],$subject!==''?$subject:(string)$listingId);
        } else {
            throw new InvalidArgumentException('Choose a listing or support conversation.');
        }
        json_response(['thread_id'=>$threadId,'message'=>'Conversation is ready.'],201);
    }

    if ($path === '/messages/read' && $method === 'POST') {
        require_csrf();$user=require_user($pdo);$data=request_data();$threadId=(string)($data['thread_id']??'');
        if($threadId==='')throw new InvalidArgumentException('Choose a conversation first.');
        $thread=$pdo->prepare('SELECT participant_one_id,participant_two_id,thread_type FROM message_threads WHERE id=:id');$thread->execute(['id'=>$threadId]);$t=$thread->fetch();
        if(!$t)json_response(['error'=>'Conversation not found.'],404);
        if(!in_array($user['id'],[$t['participant_one_id'],$t['participant_two_id']],true)||($user['role']==='admin'&&$t['thread_type']!=='support'))json_response(['error'=>'Conversation access denied.'],403);
        $pdo->prepare('UPDATE messages SET is_read=TRUE WHERE thread_id=:thread AND to_user_id=:me')->execute(['thread'=>$threadId,'me'=>$user['id']]);
        json_response(['ok'=>true]);
    }

    if ($path === '/messages' && $method === 'GET') {
        $user=require_user($pdo);
        if($user['role']!=='admin')$user=require_verified($pdo,['renter','host']);
        $threadId=trim((string)($_GET['thread_id']??''));
        if($threadId!==''){
            $threadStmt=$pdo->prepare("SELECT t.id,t.thread_type,t.listing_id,t.subject,t.participant_one_id,t.participant_two_id,
                p1.full_name AS participant_one_name,p1.role AS participant_one_role,
                p2.full_name AS participant_two_name,p2.role AS participant_two_role,
                COALESCE(l.title,CASE WHEN t.thread_type='support' THEN 'BOARDz Support' ELSE 'Listing conversation' END) AS listing_title
                FROM message_threads t INNER JOIN users p1 ON p1.id=t.participant_one_id INNER JOIN users p2 ON p2.id=t.participant_two_id LEFT JOIN listings l ON l.id=t.listing_id WHERE t.id=:id");
            $threadStmt->execute(['id'=>$threadId]);$thread=$threadStmt->fetch();
            if(!$thread)json_response(['error'=>'Conversation not found.'],404);
            if(!in_array($user['id'],[$thread['participant_one_id'],$thread['participant_two_id']],true) || ($user['role']==='admin' && $thread['thread_type']!=='support'))json_response(['error'=>'Conversation access denied.'],403);
            $msg=$pdo->prepare('SELECT m.id,m.thread_id,m.from_user_id,m.to_user_id,m.body,m.is_read,m.created_at,u.full_name AS from_name FROM messages m INNER JOIN users u ON u.id=m.from_user_id WHERE m.thread_id=:thread ORDER BY m.created_at ASC LIMIT 500');
            $msg->execute(['thread'=>$threadId]);
            $thread['is_admin_view']=$user['role']==='admin';
            json_response(['thread'=>$thread,'items'=>$msg->fetchAll()]);
        }
        // Build a fixed role-specific WHERE clause. Do not bind PHP booleans to
        // PostgreSQL boolean comparisons: PDO native prepares can serialize false
        // as an empty string, which PostgreSQL rejects as boolean input and turns
        // the renter/host inbox request into HTTP 500.
        $isAdmin = $user['role'] === 'admin';
        if ($isAdmin) {
            $threadFilter = "t.thread_type='support' AND (t.participant_one_id=:participant_one OR t.participant_two_id=:participant_two)";
            $listParams = ['me_unread'=>$user['id'], 'participant_one'=>$user['id'], 'participant_two'=>$user['id']];
        } else {
            $threadFilter = '(t.participant_one_id=:participant_one OR t.participant_two_id=:participant_two)';
            $listParams = ['me_unread'=>$user['id'], 'participant_one'=>$user['id'], 'participant_two'=>$user['id']];
        }
        $listSql = "SELECT t.id AS thread_id,t.thread_type,t.listing_id,t.subject,t.last_message_at,
            t.participant_one_id,t.participant_two_id,p1.full_name AS participant_one_name,p2.full_name AS participant_two_name,
            COALESCE(l.title,CASE WHEN t.thread_type='support' THEN 'BOARDz Support' ELSE 'Listing conversation' END) AS listing_title,
            latest.body,latest.created_at AS message_created_at,
            (SELECT COUNT(*) FROM messages unread WHERE unread.thread_id=t.id AND unread.to_user_id=:me_unread AND unread.is_read=FALSE) AS unread_count
            FROM message_threads t INNER JOIN users p1 ON p1.id=t.participant_one_id INNER JOIN users p2 ON p2.id=t.participant_two_id
            LEFT JOIN listings l ON l.id=t.listing_id
            LEFT JOIN LATERAL (SELECT body,created_at FROM messages WHERE thread_id=t.id ORDER BY created_at DESC LIMIT 1) latest ON TRUE
            WHERE " . $threadFilter . "
            ORDER BY COALESCE(latest.created_at,t.last_message_at) DESC LIMIT 200";
        $list=$pdo->prepare($listSql);
        $list->execute($listParams);
        json_response(['items'=>$list->fetchAll(),'is_admin'=>$user['role']==='admin']);
    }

    if ($path === '/messages' && $method === 'POST') {
        require_csrf();$user=require_user($pdo);if($user['role']!=='admin')$user=require_verified($pdo,['renter','host']);
        $data=request_data();$threadId=(string)($data['thread_id']??'');$body=trim((string)($data['body']??''));$requestedTo=trim((string)($data['to_user_id']??''));
        if($threadId==='')throw new InvalidArgumentException('Choose a conversation first.');
        if($body===''||text_length($body)>2000)throw new InvalidArgumentException('Message must be between 1 and 2,000 characters.');
        $stmt=$pdo->prepare('SELECT id,listing_id,participant_one_id,participant_two_id FROM message_threads WHERE id=:id');$stmt->execute(['id'=>$threadId]);$thread=$stmt->fetch();
        if(!$thread)json_response(['error'=>'Conversation not found.'],404);
        $participants=[$thread['participant_one_id'],$thread['participant_two_id']];
        if($user['role']==='admin'){
            if($thread['listing_id']!==null || !in_array($user['id'],$participants,true))json_response(['error'=>'Administrators can message users through BOARDz Support conversations only.'],403);
            $to=$requestedTo;
            if($to==='' && in_array($user['id'],$participants,true))$to=$participants[0]===$user['id']?$participants[1]:$participants[0];
            if($to===''||!in_array($to,$participants,true))throw new InvalidArgumentException('Select one participant to receive this administrator message.');
        } else {
            if(!in_array($user['id'],$participants,true))json_response(['error'=>'You cannot send messages to this conversation.'],403);
            $to=$participants[0]===$user['id']?$participants[1]:$participants[0];
        }
        $id=new_id($pdo,'message');
        $insert=$pdo->prepare('INSERT INTO messages(id,thread_id,listing_id,from_user_id,to_user_id,body) VALUES(:id,:thread,:listing,:from,:to,:body)');
        $insert->execute(['id'=>$id,'thread'=>$threadId,'listing'=>$thread['listing_id'],'from'=>$user['id'],'to'=>$to,'body'=>$body]);
        // PostgreSQL's message-insert trigger updates message_threads.last_message_at.
        json_response(['id'=>$id,'thread_id'=>$threadId],201);
    }

    if (preg_match('#^/messages/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='PATCH') {
        require_csrf();$user=require_user($pdo);$data=request_data();$body=trim((string)($data['body']??''));
        if($body===''||text_length($body)>2000)throw new InvalidArgumentException('Message must be between 1 and 2,000 characters.');
        $stmt=$pdo->prepare('SELECT m.from_user_id,m.thread_id,t.thread_type,t.participant_one_id,t.participant_two_id FROM messages m INNER JOIN message_threads t ON t.id=m.thread_id WHERE m.id=:id');$stmt->execute(['id'=>$m[1]]);$row=$stmt->fetch();
        if(!$row)json_response(['error'=>'Message not found.'],404);
        $member=in_array($user['id'],[$row['participant_one_id'],$row['participant_two_id']],true);
        if(!$member||($user['role']==='admin'&&$row['thread_type']!=='support')||($user['role']!=='admin'&&$row['from_user_id']!==$user['id']))json_response(['error'=>'You cannot edit this message.'],403);
        $pdo->prepare('UPDATE messages SET body=:body WHERE id=:id')->execute(['body'=>$body,'id'=>$m[1]]);$pdo->prepare('UPDATE message_threads SET last_message_at=NOW() WHERE id=:id')->execute(['id'=>$row['thread_id']]);json_response(['ok'=>true]);
    }
    if (preg_match('#^/messages/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='DELETE') {
        require_csrf();$user=require_user($pdo);$stmt=$pdo->prepare('SELECT m.from_user_id,m.to_user_id,t.thread_type,t.participant_one_id,t.participant_two_id FROM messages m INNER JOIN message_threads t ON t.id=m.thread_id WHERE m.id=:id');$stmt->execute(['id'=>$m[1]]);$row=$stmt->fetch();
        if(!$row)json_response(['error'=>'Message not found.'],404);$member=in_array($user['id'],[$row['participant_one_id'],$row['participant_two_id']],true);if(!$member||($user['role']==='admin'&&$row['thread_type']!=='support')||($user['role']!=='admin'&&!in_array($user['id'],[$row['from_user_id'],$row['to_user_id']],true)))json_response(['error'=>'You cannot delete this message.'],403);
        $pdo->prepare('DELETE FROM messages WHERE id=:id')->execute(['id'=>$m[1]]);json_response(['ok'=>true]);
    }

    if ($path === '/reviews' && $method === 'POST') {
        require_csrf();$user=require_verified($pdo,['renter']);$data=request_data();$reservationId=(string)($data['reservation_id']??'');$rating=(float)($data['rating']??0);$body=trim((string)($data['body']??''));$title=trim((string)($data['title']??''));if($rating<1||$rating>5||$body===''||text_length($body)>1500)throw new InvalidArgumentException('Choose a rating from 1 to 5 and write a review.');$stmt=$pdo->prepare("SELECT * FROM reservations WHERE id=:id AND renter_id=:user AND status='Confirmed' AND end_date<=CURRENT_DATE");$stmt->execute(['id'=>$reservationId,'user'=>$user['id']]);$r=$stmt->fetch();if(!$r)throw new DomainException('Reviews are available only after a confirmed stay has ended.');$id=new_id($pdo,'review');$pdo->prepare('INSERT INTO reviews(id,reservation_id,listing_id,renter_id,rating,title,body) VALUES(:id,:reservation,:listing,:renter,:rating,:title,:body)')->execute(['id'=>$id,'reservation'=>$reservationId,'listing'=>$r['listing_id'],'renter'=>$user['id'],'rating'=>$rating,'title'=>$title,'body'=>$body]);json_response(['id'=>$id],201);
    }

    if (preg_match('#^/reviews/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='PATCH') {
        require_csrf();$user=require_verified($pdo,['renter','admin']);$data=request_data();$rating=(float)($data['rating']??0);$title=trim((string)($data['title']??''));$body=trim((string)($data['body']??''));
        if($rating<1||$rating>5||$body===''||text_length($body)>1500||text_length($title)>100)throw new InvalidArgumentException('Choose a rating from 1 to 5 and provide a review under 1,500 characters.');
        $stmt=$pdo->prepare('SELECT renter_id FROM reviews WHERE id=:id');$stmt->execute(['id'=>$m[1]]);$owner=$stmt->fetchColumn();if(!$owner)json_response(['error'=>'Review not found.'],404);if($user['role']!=='admin'&&$owner!==$user['id'])json_response(['error'=>'You can only edit your own review.'],403);
        $pdo->prepare('UPDATE reviews SET rating=:rating,title=:title,body=:body WHERE id=:id')->execute(['rating'=>$rating,'title'=>$title,'body'=>$body,'id'=>$m[1]]);json_response(['ok'=>true]);
    }
    if (preg_match('#^/reviews/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='DELETE') {
        require_csrf();$user=require_user($pdo);$stmt=$pdo->prepare('SELECT renter_id FROM reviews WHERE id=:id');$stmt->execute(['id'=>$m[1]]);$owner=$stmt->fetchColumn();if(!$owner)json_response(['error'=>'Review not found.'],404);if($user['role']!=='admin'&&$owner!==$user['id'])json_response(['error'=>'You can only delete your own review.'],403);
        $pdo->prepare('DELETE FROM reviews WHERE id=:id')->execute(['id'=>$m[1]]);json_response(['ok'=>true]);
    }


    // User notifications: only the signed-in recipient can read or mark them.
    if ($path === '/notifications' && $method === 'GET') {
        if (!boardz_table_exists($pdo, 'notifications')) json_response(['items'=>[], 'unread_count'=>0, 'available'=>false]);
        $user = require_user($pdo);
        $stmt = $pdo->prepare('SELECT id,notification_type,title,body,action_url,is_read,created_at FROM notifications WHERE user_id=:user ORDER BY created_at DESC LIMIT 50');
        $stmt->execute(['user'=>$user['id']]);
        $items = $stmt->fetchAll();
        foreach ($items as &$item) { $item['is_read'] = in_array($item['is_read'], [true, 1, '1', 't', 'true'], true); }
        unset($item);
        $unread = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=:user AND is_read=FALSE');
        $unread->execute(['user'=>$user['id']]);
        json_response(['items'=>$items,'unread_count'=>(int)$unread->fetchColumn(),'available'=>true]);
    }
    if ($path === '/notifications/read-all' && $method === 'POST') {
        if (!boardz_table_exists($pdo, 'notifications')) json_response(['error'=>'Notifications are unavailable because the optional database tables are not installed.'],503);
        require_csrf(); $user = require_user($pdo);
        $pdo->prepare('UPDATE notifications SET is_read=TRUE WHERE user_id=:user AND is_read=FALSE')->execute(['user'=>$user['id']]);
        json_response(['ok'=>true]);
    }
    if (preg_match('#^/notifications/([A-Za-z0-9_-]+)/read$#',$path,$m) && $method==='POST') {
        if (!boardz_table_exists($pdo, 'notifications')) json_response(['error'=>'Notifications are unavailable because the optional database tables are not installed.'],503);
        require_csrf(); $user = require_user($pdo);
        $stmt=$pdo->prepare('UPDATE notifications SET is_read=TRUE WHERE id=:id AND user_id=:user');
        $stmt->execute(['id'=>$m[1],'user'=>$user['id']]);
        json_response(['ok'=>true]);
    }

    // Member reports are private to their author and the admin moderation queue.
    if ($path === '/reports' && $method === 'POST') {
        if (!boardz_table_exists($pdo, 'listing_reports')) json_response(['error'=>'Reporting is unavailable because the optional database tables are not installed.'],503);
        require_csrf(); $user = require_verified($pdo,['renter','host']);
        $data=request_data();
        $targetType=(string)($data['target_type']??'listing');
        $listingId=trim((string)($data['listing_id']??''));
        $targetUserId=trim((string)($data['user_id']??''));
        $reason=(string)($data['reason']??'');
        $details=trim((string)($data['details']??''));
        $allowed=['Suspicious or scam','Misleading information','Incorrect price or availability','Inappropriate content','Harassment or unsafe behavior','Other'];
        if(!in_array($reason,$allowed,true)||text_length($details)>1000) throw new InvalidArgumentException('Choose a report reason and keep details under 1,000 characters.');
        if($targetType==='listing') {
            if($listingId===''||$targetUserId!=='') throw new InvalidArgumentException('Choose a valid listing to report.');
            $check=$pdo->prepare("SELECT id FROM listings WHERE id=:id AND status='Published' AND host_id<>:reporter");
            $check->execute(['id'=>$listingId,'reporter'=>$user['id']]);
            if(!$check->fetchColumn()) throw new DomainException('That listing cannot be reported.');
            $targetUserId=null;
        } elseif($targetType==='user') {
            if($targetUserId===''||$listingId!=='') throw new InvalidArgumentException('Choose a valid member to report.');
            $check=$pdo->prepare("SELECT id FROM users WHERE id=:id AND is_active=TRUE AND id<>:reporter");
            $check->execute(['id'=>$targetUserId,'reporter'=>$user['id']]);
            if(!$check->fetchColumn()) throw new DomainException('That member cannot be reported.');
            $listingId=null;
        } else throw new InvalidArgumentException('Invalid report target.');
        $id=new_id($pdo,'report');
        try {
            $stmt=$pdo->prepare('INSERT INTO listing_reports(id,reporter_id,target_type,target_listing_id,target_user_id,reason,details) VALUES(:id,:reporter,:type,:listing,:target_user,:reason,:details)');
            $stmt->execute(['id'=>$id,'reporter'=>$user['id'],'type'=>$targetType,'listing'=>$listingId,'target_user'=>$targetUserId,'reason'=>$reason,'details'=>$details]);
        } catch (PDOException $e) {
            if (($e->errorInfo[0]??'')==='23505') throw new DomainException('You already have an open report for this item.');
            throw $e;
        }
        json_response(['id'=>$id,'message'=>'Your report was sent to the BOARDz moderation team.'],201);
    }
    if ($path === '/admin/reports' && $method === 'GET') {
        if (!boardz_table_exists($pdo, 'listing_reports')) json_response(['items'=>[], 'available'=>false]);
        require_role($pdo,['admin']);
        $status=(string)($_GET['status']??'all');
        $where=$status==='all'?'TRUE':'rp.status=:status';
        $stmt=$pdo->prepare("SELECT rp.*, reporter.full_name AS reporter_name,
            l.title AS listing_title, l.barangay,
            target.full_name AS target_user_name
            FROM listing_reports rp
            INNER JOIN users reporter ON reporter.id=rp.reporter_id
            LEFT JOIN listings l ON l.id=rp.target_listing_id
            LEFT JOIN users target ON target.id=rp.target_user_id
            WHERE {$where}
            ORDER BY CASE rp.status WHEN 'Open' THEN 0 WHEN 'Under Review' THEN 1 ELSE 2 END, rp.created_at DESC
            LIMIT 200");
        $stmt->execute($status==='all'?[]:['status'=>$status]);
        json_response(['items'=>$stmt->fetchAll()]);
    }
    if (preg_match('#^/admin/reports/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='PATCH') {
        if (!boardz_table_exists($pdo, 'listing_reports')) json_response(['error'=>'Reporting is unavailable because the optional database tables are not installed.'],503);
        require_csrf(); $admin=require_role($pdo,['admin']); $data=request_data();
        $status=(string)($data['status']??''); $note=trim((string)($data['admin_note']??''));
        if(!in_array($status,['Open','Under Review','Resolved','Dismissed'],true)||text_length($note)>1000) throw new InvalidArgumentException('Choose a valid report status and keep the admin note under 1,000 characters.');
        $stmt=$pdo->prepare("UPDATE listing_reports SET status=:status,admin_note=:note,reviewed_by=:admin,reviewed_at=NOW() WHERE id=:id");
        $stmt->execute(['status'=>$status,'note'=>$note,'admin'=>$admin['id'],'id'=>$m[1]]);
        if(!$stmt->rowCount()) json_response(['error'=>'Report not found.'],404);
        json_response(['ok'=>true]);
    }

    if ($path === '/amenities' && $method === 'GET') {
        $stmt=$pdo->prepare('SELECT id,name,icon,category FROM amenities ORDER BY category,name');$stmt->execute();json_response(['items'=>$stmt->fetchAll()]);
    }

    if ($path === '/service-requests' && $method === 'GET') {
        $user=require_verified($pdo);$where=$user['role']==='admin'?'TRUE':'(r.renter_id=:renter OR r.host_id=:host)';
        $stmt=$pdo->prepare('SELECT s.*,l.title AS listing_title,r.host_id,r.renter_id FROM service_requests s INNER JOIN reservations r ON r.id=s.reservation_id INNER JOIN listings l ON l.id=r.listing_id WHERE '.$where.' ORDER BY s.created_at DESC');
        $stmt->execute($user['role']==='admin'?[]:['renter'=>$user['id'],'host'=>$user['id']]);json_response(['items'=>$stmt->fetchAll()]);
    }
    if ($path === '/service-requests' && $method === 'POST') {
        require_csrf(); $user=require_verified($pdo); $data=request_data(); $reservationId=(string)($data['reservation_id']??''); $type=(string)($data['request_type']??''); $body=trim((string)($data['description']??''));
        if(!in_array($type,['Cleaning','Maintenance','Extra bed','Other'],true)||text_length($body)<5||text_length($body)>1000) throw new InvalidArgumentException('Choose a service type and provide a short description.');
        $stmt=$pdo->prepare('SELECT renter_id,host_id FROM reservations WHERE id=:id');$stmt->execute(['id'=>$reservationId]);$r=$stmt->fetch();if(!$r||!in_array($user['id'],[$r['renter_id'],$r['host_id']],true))json_response(['error'=>'You cannot request service for this reservation.'],403);
        $id=new_id($pdo,'service_request');$pdo->prepare('INSERT INTO service_requests(id,reservation_id,requester_id,request_type,description) VALUES(:id,:reservation,:requester,:type,:body)')->execute(['id'=>$id,'reservation'=>$reservationId,'requester'=>$user['id'],'type'=>$type,'body'=>$body]);json_response(['id'=>$id],201);
    }
    if (preg_match('#^/service-requests/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='PATCH') {
        require_csrf();$user=require_verified($pdo,['host','admin']);$data=request_data();$status=(string)($data['status']??'');if(!in_array($status,['New','In Progress','Done'],true))throw new InvalidArgumentException('Invalid service request status.');
        $stmt=$pdo->prepare('SELECT r.host_id FROM service_requests s INNER JOIN reservations r ON r.id=s.reservation_id WHERE s.id=:id');$stmt->execute(['id'=>$m[1]]);$host=$stmt->fetchColumn();if(!$host)json_response(['error'=>'Service request not found.'],404);require_owner_or_admin($user,(string)$host);$pdo->prepare('UPDATE service_requests SET status=:status,updated_at=NOW() WHERE id=:id')->execute(['status'=>$status,'id'=>$m[1]]);json_response(['ok'=>true]);
    }

    if ($path === '/host/dashboard' && $method === 'GET') {
        $user=require_verified($pdo,['host','admin']);
        expire_holds($pdo);$uid=$user['id'];
        $stats=$pdo->prepare("SELECT COUNT(*) AS listing_count, COALESCE(SUM(monthly_rent),0) AS monthly_value FROM listings WHERE host_id=:id AND status<>'Archived'");$stats->execute(['id'=>$uid]);
        $res=$pdo->prepare("SELECT COUNT(*) FILTER (WHERE status='On Hold') AS on_hold,COUNT(*) FILTER (WHERE status='Reserved') AS reserved,COUNT(*) FILTER (WHERE status='Confirmed') AS confirmed FROM reservations WHERE host_id=:id");$res->execute(['id'=>$uid]);
        $hasViewCount = boardz_column_exists($pdo, 'listings', 'view_count');
        $viewsExpression = $hasViewCount
            ? "COALESCE((SELECT SUM(view_count) FROM listings WHERE host_id=:views_host AND status<>'Archived'),0)"
            : "0";
        $analytics=$pdo->prepare("SELECT
            {$viewsExpression} AS listing_views,
            (SELECT COUNT(*) FROM reservations WHERE host_id=:reservations_host) AS total_reservations,
            (SELECT COUNT(*) FROM reservations WHERE host_id=:active_host AND status IN ('Confirmed','Reserved','On Hold')) AS active_reservations,
            COALESCE((SELECT SUM(p.amount) FROM payments p INNER JOIN reservations r ON r.id=p.reservation_id WHERE r.host_id=:payments_host AND p.status='Paid'),0) AS paid_total,
            (SELECT COUNT(DISTINCT m.thread_id) FROM messages m INNER JOIN listings l ON l.id=m.listing_id WHERE l.host_id=:messages_host) AS listing_inquiries");
        $analyticsParams = ['reservations_host'=>$uid,'active_host'=>$uid,'payments_host'=>$uid,'messages_host'=>$uid];
        if ($hasViewCount) $analyticsParams['views_host'] = $uid;
        $analytics->execute($analyticsParams);
        $analyticsRow=$analytics->fetch() ?: [];
        $listings=$pdo->prepare(listing_base_sql() . ' WHERE l.host_id=:id ORDER BY l.created_at DESC');$listings->execute(['id'=>$uid]);
        $reservations=$pdo->prepare("SELECT r.*,l.title AS listing_title,u.full_name AS renter_name,u.phone AS renter_phone,p.payment_method,p.status AS payment_status FROM reservations r INNER JOIN listings l ON l.id=r.listing_id INNER JOIN users u ON u.id=r.renter_id LEFT JOIN LATERAL(SELECT payment_method,status FROM payments px WHERE px.reservation_id=r.id ORDER BY px.created_at DESC LIMIT 1)p ON TRUE WHERE r.host_id=:id ORDER BY r.created_at DESC LIMIT 100");$reservations->execute(['id'=>$uid]);
        json_response(['stats'=>$stats->fetch(),'reservation_stats'=>$res->fetch(),'analytics'=>$analyticsRow,'listings'=>array_map('listing_shape',$listings->fetchAll()),'reservations'=>$reservations->fetchAll()]);
    }

    if ($path === '/admin/stack-check' && $method === 'GET') {
        require_role($pdo,['admin']);
        $stmt=$pdo->prepare('SELECT user_id,expires_at FROM php_sessions WHERE id=:id');$stmt->execute(['id'=>session_id()]);$row=$stmt->fetch();
        json_response(['session_marker'=>$_SESSION['stack_probe']??null,'session_row_exists'=>(bool)$row,'session_user_id'=>$row['user_id']??null,'session_expires_at'=>$row['expires_at']??null]);
    }
    if ($path === '/admin/stack-check' && $method === 'POST') {
        require_csrf();require_role($pdo,['admin']);
        $token=bin2hex(random_bytes(16));$_SESSION['stack_probe']=$token;
        $pdo->beginTransaction();
        try{$lockProbe=$pdo->prepare('SELECT id FROM listings ORDER BY id LIMIT 1 FOR UPDATE');$lockProbe->execute();$row=$lockProbe->fetch();if(!$row)throw new RuntimeException('Seed a listing before running the row-lock test.');$probe=$pdo->prepare('SELECT 1');$probe->execute();$probe->fetchColumn();$lockedListing=$row['id'];$pdo->rollBack();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        $probe=upload_image($_FILES['probe_photo']??[],'id-verifications','stack-probes');
        json_response(['ok'=>true,'session_marker'=>$token,'row_lock'=>'acquired_and_rolled_back','listing_id'=>$lockedListing,'private_upload_path'=>$probe,'private_signed_url'=>signed_storage_url('id-verifications',$probe,300),'message'=>'Repeat GET /api/admin/stack-check to confirm the marker persisted in php_sessions.'],201);
    }

    if ($path === '/admin/stats' && $method === 'GET') {
        require_role($pdo,['admin']);
        expire_holds($pdo);
        $statsQuery=$pdo->prepare("SELECT (SELECT COUNT(*) FROM users) AS users,(SELECT COUNT(*) FROM listings WHERE status='Published') AS listings,(SELECT COUNT(*) FROM reservations) AS reservations,(SELECT COUNT(*) FROM reservations WHERE status='On Hold') AS on_hold,(SELECT COUNT(*) FROM id_verifications WHERE status='Pending Verification') AS pending_verifications,(SELECT COUNT(*) FROM payments WHERE status='Paid') AS paid_payments,(SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='Paid') AS paid_total");$statsQuery->execute();$stats=$statsQuery->fetch();json_response(['stats'=>$stats]);
    }
    if ($path === '/admin/verifications' && $method === 'GET') {
        require_role($pdo,['admin']);
        $pageNo = max(1, (int)($_GET['page'] ?? 1));
        $pageSize = 12;
        $totalQuery = $pdo->prepare('SELECT COUNT(*) FROM id_verifications');
        $totalQuery->execute();
        $total = (int)$totalQuery->fetchColumn();
        $stmt = $pdo->prepare("SELECT v.*,u.full_name,u.email,u.phone,u.role
            FROM id_verifications v INNER JOIN users u ON u.id=v.user_id
            ORDER BY CASE v.status WHEN 'Pending Verification' THEN 0 ELSE 1 END,v.created_at DESC
            LIMIT :limit OFFSET :offset");
        $stmt->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($pageNo - 1) * $pageSize, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        $specs = [];
        foreach ($rows as $index => $row) {
            $specs[] = ['bucket' => 'id-verifications', 'object' => (string)$row['id_photo_path']];
            $specs[] = ['bucket' => 'id-verifications', 'object' => (string)$row['selfie_photo_path']];
        }
        $signedUrls = signed_storage_urls($specs, 300);
        foreach ($rows as $index => &$row) {
            $row['id_photo_url'] = $signedUrls[$index * 2] ?? null;
            $row['selfie_photo_url'] = $signedUrls[$index * 2 + 1] ?? null;
        }
        unset($row);
        json_response(['items' => $rows, 'page' => $pageNo, 'pages' => (int)ceil($total / $pageSize), 'total' => $total]);
    }
    if (preg_match('#^/admin/verifications/([A-Za-z0-9_-]+)$#',$path,$m)&&$method==='PATCH') {
        require_csrf();$admin=require_role($pdo,['admin']);$data=request_data();$status=(string)($data['status']??'');$reason=trim((string)($data['reason']??''));if(!in_array($status,['Verified','Rejected'],true))throw new InvalidArgumentException('Choose Verified or Rejected.');if($status==='Rejected'&&$reason==='')throw new InvalidArgumentException('A rejection reason is required.');$pdo->beginTransaction();try{$stmt=$pdo->prepare('SELECT user_id FROM id_verifications WHERE id=:id FOR UPDATE');$stmt->execute(['id'=>$m[1]]);$uid=$stmt->fetchColumn();if(!$uid)json_response(['error'=>'Verification not found.'],404);$pdo->prepare('UPDATE id_verifications SET status=:status,rejection_reason=:reason,reviewed_by=:admin,reviewed_at=NOW() WHERE id=:id')->execute(['status'=>$status,'reason'=>$status==='Rejected'?$reason:null,'admin'=>$admin['id'],'id'=>$m[1]]);$pdo->prepare('UPDATE users SET verification_status=:status,verification_reason=:reason,updated_at=NOW() WHERE id=:user')->execute(['status'=>$status,'reason'=>$status==='Rejected'?$reason:null,'user'=>$uid]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}json_response(['ok'=>true]);
    }
    if ($path === '/admin/users' && $method === 'GET') {
        require_role($pdo,['admin']);$stmt=$pdo->prepare('SELECT id,full_name,email,phone,role,verification_status,is_active,created_at FROM users ORDER BY created_at DESC');$stmt->execute();json_response(['items'=>$stmt->fetchAll()]);
    }
    if (preg_match('#^/admin/users/([A-Za-z0-9_-]+)$#',$path,$m) && in_array($method,['PATCH','DELETE'],true)) {
        require_csrf(); require_role($pdo,['admin']);
        $data=$method==='PATCH'?request_data():[];
        $pdo->beginTransaction();
        try {
            // Lock active administrator rows in a consistent order before testing the invariant.
            // This prevents two concurrent admin changes from removing the last administrator.
            $lockAdmins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=TRUE ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            $targetStmt=$pdo->prepare('SELECT id,role,is_active FROM users WHERE id=:id FOR UPDATE');$targetStmt->execute(['id'=>$m[1]]);$target=$targetStmt->fetch();
            if(!$target)throw new DomainException('User not found.');
            if ($method==='DELETE') {
                $willRemoveAdmin=$target['role']==='admin' && (bool)$target['is_active'];
                if($willRemoveAdmin && count($lockAdmins)<=1)throw new DomainException('The last active administrator cannot be deactivated. Create another administrator first.');
                $pdo->prepare('UPDATE users SET is_active=FALSE,updated_at=NOW() WHERE id=:id')->execute(['id'=>$m[1]]);
                $pdo->commit();json_response(['ok'=>true]);
            }
            $sets=[]; $params=['id'=>$m[1]];
            if (isset($data['role'])) { if(!in_array($data['role'],['renter','host','admin'],true)) throw new InvalidArgumentException('Invalid user role.'); $sets[]='role=:role'; $params['role']=$data['role']; }
            if (array_key_exists('is_active',$data)) { $sets[]='is_active=:active'; $params['active']=(bool)$data['is_active']; }
            $willRemoveAdmin=$target['role']==='admin' && (bool)$target['is_active'] && ((isset($data['role']) && $data['role']!=='admin') || (array_key_exists('is_active',$data) && !(bool)$data['is_active']));
            if($willRemoveAdmin && count($lockAdmins)<=1)throw new DomainException('The last active administrator cannot be demoted or deactivated. Create another administrator first.');
            if (!$sets) throw new InvalidArgumentException('No user fields to update.');
            $pdo->prepare('UPDATE users SET '.implode(',',$sets).',updated_at=NOW() WHERE id=:id')->execute($params);
            $pdo->commit();json_response(['ok'=>true]);
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();throw $e; }
    }

    if ($path === '/admin/listings' && $method === 'GET') {
        require_role($pdo,['admin']);
        expire_holds($pdo);$stmt=$pdo->prepare(listing_base_sql() . ' ORDER BY l.created_at DESC');$stmt->execute();json_response(['items'=>array_map('listing_shape',$stmt->fetchAll())]);
    }
    if ($path === '/admin/reservations' && $method === 'GET') {
        require_role($pdo,['admin']);
        expire_holds($pdo);$stmt=$pdo->prepare("SELECT r.*,l.title AS listing_title,rn.full_name AS renter_name,h.full_name AS host_name,p.status AS payment_status,p.provider FROM reservations r INNER JOIN listings l ON l.id=r.listing_id INNER JOIN users rn ON rn.id=r.renter_id INNER JOIN users h ON h.id=r.host_id LEFT JOIN LATERAL(SELECT * FROM payments px WHERE px.reservation_id=r.id ORDER BY created_at DESC LIMIT 1)p ON TRUE ORDER BY r.created_at DESC LIMIT 300");$stmt->execute();json_response(['items'=>$stmt->fetchAll()]);
    }
    if (preg_match('#^/admin/reservations/([A-Za-z0-9_-]+)$#', $path, $m) && $method === 'PATCH') {
        require_csrf();
        $admin = require_role($pdo, ['admin']);
        $data = request_data();
        $status = (string)($data['status'] ?? '');
        if (!in_array($status, ['Confirmed', 'Reserved', 'On Hold', 'Cancelled'], true)) {
            throw new InvalidArgumentException('Choose one of the four reservation statuses.');
        }
        $pdo->beginTransaction();
        try {
            $reservation = lock_reservation($pdo, $m[1]);
            if (!$reservation) json_response(['error' => 'Reservation not found.'], 404);
            $oldStatus = (string)$reservation['status'];
            if ($oldStatus === $status) {
                $pdo->commit();
                json_response(['ok' => true, 'status' => $status, 'message' => 'Reservation already has that status.']);
            }
            $update = $pdo->prepare("UPDATE reservations SET status=:status, expires_at=CASE WHEN :hold_status='On Hold' THEN NOW()+INTERVAL '24 hours' ELSE NULL END, cancelled_at=CASE WHEN :cancelled_status='Cancelled' THEN NOW() ELSE NULL END, updated_at=NOW() WHERE id=:id");
            set_reservation_audit_context($pdo,$admin['id'],'Administrator status override.');
            $update->execute(['status' => $status, 'hold_status' => $status, 'cancelled_status' => $status, 'id' => $m[1]]);
            if ($status === 'Cancelled') {
                $pdo->prepare("UPDATE payments SET status='Refunded' WHERE reservation_id=:id AND status='Paid'")->execute(['id' => $m[1]]);
                $pdo->prepare("UPDATE receipts SET status='REFUNDED' WHERE reservation_id=:id AND EXISTS (SELECT 1 FROM payments p WHERE p.reservation_id=:payment_reservation AND p.status='Refunded')")->execute(['id' => $m[1], 'payment_reservation' => $m[1]]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode() === '23P01') throw new DomainException('The override would overlap another active reservation. Cancel or adjust the conflicting reservation first.');
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        json_response(['ok' => true, 'reservation' => api_reservation_row($pdo, $m[1])]);
    }
    if ($path === '/admin/payments' && $method === 'GET') {
        require_role($pdo,['admin']);$stmt=$pdo->prepare('SELECT p.*,r.listing_id,l.title AS listing_title,u.full_name AS renter_name FROM payments p INNER JOIN reservations r ON r.id=p.reservation_id INNER JOIN listings l ON l.id=r.listing_id INNER JOIN users u ON u.id=p.payer_id ORDER BY p.created_at DESC LIMIT 300');$stmt->execute();json_response(['items'=>$stmt->fetchAll()]);
    }
    if ($path === '/admin/double-book-test' && $method === 'POST') {
        require_csrf();$user=require_role($pdo,['admin']);$data=request_data();$listingId=(string)($data['listing_id']??'');$start=(string)($data['start_date']??'');$end=(string)($data['end_date']??'');if(!validate_date($start)||!validate_date($end)||$end<=$start)throw new InvalidArgumentException('Choose a valid test date range.');$pdo->beginTransaction();try{$lock=$pdo->prepare('SELECT id,host_id,monthly_rent FROM listings WHERE id=:id FOR UPDATE');$lock->execute(['id'=>$listingId]);$listing=$lock->fetch();if(!$listing)throw new InvalidArgumentException('Choose a valid listing.');if($listing['host_id']===$user['id'])throw new InvalidArgumentException('Choose a listing hosted by another user.');$overlap=$pdo->prepare("SELECT 1 FROM reservations WHERE listing_id=:listing AND status IN ('Confirmed','Reserved','On Hold') AND daterange(start_date,end_date,'[)') && daterange(CAST(:start AS date),CAST(:end AS date),'[)')");$overlap->execute(['listing'=>$listingId,'start'=>$start,'end'=>$end]);if($overlap->fetchColumn())throw new DomainException('Conflict: another active reservation already holds these dates.');$id=new_id($pdo,'reservation');$rent=(float)$listing['monthly_rent'];set_reservation_audit_context($pdo,$user['id'],'Admin concurrent booking test.');$pdo->prepare("INSERT INTO reservations(id,listing_id,renter_id,host_id,start_date,end_date,guests,months,monthly_rent,service_fee,total_amount,status,expires_at) VALUES(:id,:listing,:renter,:host,:start,:end,1,1,:rent,0,:rent,'On Hold',NOW()+INTERVAL '24 hours')")->execute(['id'=>$id,'listing'=>$listingId,'renter'=>$user['id'],'host'=>$listing['host_id'],'start'=>$start,'end'=>$end,'rent'=>$rent]);$pdo->commit();json_response(['ok'=>true,'reservation_id'=>$id,'result'=>'created']);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e instanceof PDOException&&$e->getCode()==='23P01')json_response(['ok'=>false,'result'=>'conflict','error'=>'Exclusion constraint rejected overlapping dates.'],409);if($e instanceof DomainException)json_response(['ok'=>false,'result'=>'conflict','error'=>$e->getMessage()],409);throw $e;}
    }

    json_response(['error'=>'API route not found.','path'=>$path],404);
} catch (InvalidArgumentException $e) {
    json_response(['error'=>$e->getMessage()],422);
} catch (DomainException $e) {
    json_response(['error'=>$e->getMessage()],409);
} catch (Throwable $e) {
    error_log('BOARDz API error [' . get_class($e) . ']: ' . $e->getMessage());
    json_response(['error'=>'The server could not complete this request. Check the deployment logs for the request ID.'],500);
}
