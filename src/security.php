<?php
declare(strict_types=1);

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function request_data(): array
{
    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');
        $parsed = json_decode($raw ?: '{}', true);
        return is_array($parsed) ? $parsed : [];
    }
    return $_POST;
}

function require_csrf(): void
{
    $expected = $_SESSION['csrf'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (request_data()['csrf'] ?? '');
    if (!is_string($expected) || $expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        json_response(['error' => 'Your security token expired. Refresh the page and try again.'], 419);
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}

function current_user(PDO $pdo): ?array
{
    $id = $_SESSION['user']['id'] ?? null;
    if (!is_string($id) || $id === '') return null;
    $stmt = $pdo->prepare('SELECT id, full_name, email, phone, role, verification_status FROM users WHERE id = :id AND is_active = TRUE');
    $stmt->execute(['id' => $id]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user']);
        return null;
    }
    $_SESSION['user'] = $user;
    return $user;
}

function require_user(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user) json_response(['error' => 'Please log in to continue.'], 401);
    return $user;
}

function require_role(PDO $pdo, array $roles): array
{
    $user = require_user($pdo);
    if (!in_array($user['role'], $roles, true)) json_response(['error' => 'You do not have permission to perform this action.'], 403);
    return $user;
}

function require_verified(PDO $pdo, array $roles = ['renter', 'host', 'admin']): array
{
    $user = require_role($pdo, $roles);
    if ($user['verification_status'] !== 'Verified' && $user['role'] !== 'admin') {
        json_response(['error' => 'Verify your ID before using this feature.', 'code' => 'ID_VERIFICATION_REQUIRED'], 403);
    }
    return $user;
}

function require_owner_or_admin(array $user, string $ownerId): void
{
    if ($user['role'] !== 'admin' && $user['id'] !== $ownerId) {
        json_response(['error' => 'You can only access your own records.'], 403);
    }
}

/** Lock in the same order as booking creation: listing first, reservation second. */
function lock_reservation(PDO $pdo, string $reservationId): ?array
{
    $lookup = $pdo->prepare('SELECT listing_id FROM reservations WHERE id = :id');
    $lookup->execute(['id' => $reservationId]);
    $listingId = $lookup->fetchColumn();
    if ($listingId === false) return null;

    $listingLock = $pdo->prepare('SELECT id FROM listings WHERE id = :listing FOR UPDATE');
    $listingLock->execute(['listing' => $listingId]);
    if ($listingLock->fetchColumn() === false) return null;

    $reservationLock = $pdo->prepare('SELECT * FROM reservations WHERE id = :id FOR UPDATE');
    $reservationLock->execute(['id' => $reservationId]);
    $reservation = $reservationLock->fetch();
    return $reservation ?: null;
}

function new_id(PDO $pdo, string $kind): string
{
    $prefixes = [
        'user' => 'USR', 'listing' => 'LST', 'reservation' => 'RSV', 'payment' => 'PAY',
        'receipt' => 'RCP', 'review' => 'REV', 'message' => 'MSG', 'verification' => 'IDV',
        'service_request' => 'SRQ', 'status_log' => 'RSL',
    ];
    if (!isset($prefixes[$kind])) throw new InvalidArgumentException('Unknown ID type.');
    $prefix = $prefixes[$kind];
    $key = $prefix . (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Ymd');
    $stmt = $pdo->prepare(
        'INSERT INTO sequences (sequence_key, last_value) VALUES (:key, 1)
         ON CONFLICT (sequence_key) DO UPDATE SET last_value = sequences.last_value + 1
         RETURNING last_value'
    );
    $stmt->execute(['key' => $key]);
    return $key . str_pad((string)$stmt->fetchColumn(), 3, '0', STR_PAD_LEFT);
}

function text_length(string $value): int
{
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $count = preg_match_all('/./us', $value);
    return $count === false ? strlen($value) : $count;
}

function validate_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $date;
}

function validate_phone(string $phone): bool { return (bool)preg_match('/^09\d{9}$/', $phone); }
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function log_reservation_status(PDO $pdo, string $reservationId, ?string $old, string $new, ?string $userId, string $reason): void
{
    $stmt = $pdo->prepare('INSERT INTO reservation_status_log (id, reservation_id, old_status, new_status, changed_by, reason) VALUES (:id, :reservation, :old, :new, :by, :reason)');
    $stmt->execute([
        'id' => new_id($pdo, 'status_log'),
        'reservation' => $reservationId,
        'old' => $old,
        'new' => $new,
        'by' => $userId,
        'reason' => $reason,
    ]);
}
