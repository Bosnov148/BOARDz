<?php
declare(strict_types=1);

final class BoardzSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private PDO $pdo) {}
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        $stmt = $this->pdo->prepare('SELECT encode(data, \'base64\') FROM php_sessions WHERE id = :id AND expires_at > NOW()');
        $stmt->execute(['id' => $id]);
        $value = $stmt->fetchColumn();
        if ($value === false) return '';
        $decoded = base64_decode((string)$value, true);
        return $decoded === false ? '' : $decoded;
    }

    public function write(string $id, string $data): bool
    {
        $userId = $_SESSION['user']['id'] ?? null;
        $ttl = max(300, (int)ini_get('session.gc_maxlifetime'));
        $stmt = $this->pdo->prepare(
            "INSERT INTO php_sessions (id, data, user_id, expires_at, updated_at)
             VALUES (:id, decode(:data, 'base64'), :user_id, NOW() + (:ttl * INTERVAL '1 second'), NOW())
             ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, user_id = EXCLUDED.user_id,
               expires_at = EXCLUDED.expires_at, updated_at = NOW()"
        );
        return $stmt->execute([
            'id' => $id,
            'data' => base64_encode($data),
            'user_id' => $userId,
            'ttl' => $ttl,
        ]);
    }


    public function validateId(string $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM php_sessions WHERE id = :id AND expires_at > NOW()');
        $stmt->execute(['id' => $id]);
        return (bool)$stmt->fetchColumn();
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $ttl = max(300, (int)ini_get('session.gc_maxlifetime'));
        $stmt = $this->pdo->prepare("UPDATE php_sessions SET expires_at = NOW() + (:ttl * INTERVAL '1 second'), updated_at = NOW() WHERE id = :id");
        $stmt->execute(['ttl' => $ttl, 'id' => $id]);
        return $stmt->rowCount() > 0 || $this->write($id, $data);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE expires_at < NOW() OR updated_at < NOW() - (:ttl * INTERVAL \'1 second\')');
        $stmt->execute(['ttl' => max(300, $max_lifetime)]);
        return $stmt->rowCount();
    }
}

function start_boardz_session(PDO $pdo): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_probability', '0'); // cleanup is handled by the protected Cron endpoint
    session_name('BOARDZSESSID');
    session_set_save_handler(new BoardzSessionHandler($pdo), true);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
