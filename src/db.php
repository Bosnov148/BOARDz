<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('DB_HOST') ?: '';
    $port = getenv('DB_PORT') ?: '5432';
    $name = getenv('DB_NAME') ?: 'postgres';
    $user = getenv('DB_USER') ?: '';
    $password = getenv('DB_PASSWORD') ?: '';

    if ($host === '' || $user === '' || $password === '') {
        throw new RuntimeException('Database environment variables are incomplete.');
    }
    if (!extension_loaded('pdo_pgsql')) {
        throw new RuntimeException('The PHP pdo_pgsql extension is missing from this runtime.');
    }

    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=require;connect_timeout=5', $host, $port, $name);
    try {
        $connection = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $connection->exec("SET TIME ZONE 'Asia/Manila'");
        return $connection;
    } catch (PDOException $e) {
        // PDO's exception message is useful for host/network diagnosis; credentials are never logged.
        error_log('BOARDz database connection failed: ' . $e->getMessage());
        throw new RuntimeException('Database connection failed. Check the Supabase session-pooler settings and PHP extensions.');
    }
}
