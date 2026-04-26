<?php
declare(strict_types=1);

namespace App;

class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function login(string $username, string $password): bool
    {
        self::start();
        $stmt = Database::pdo()->prepare('SELECT id, username, password_hash, name FROM admins WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            return false;
        }
        $_SESSION['admin'] = [
            'id' => (int) $admin['id'],
            'username' => $admin['username'],
            'name' => $admin['name'],
        ];
        return true;
    }

    public static function logout(): void
    {
        self::start();
        unset($_SESSION['admin']);
    }

    public static function user(): ?array
    {
        self::start();
        return $_SESSION['admin'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function require(string $loginUrl): void
    {
        if (!self::check()) {
            Helpers::redirect($loginUrl);
        }
    }
}
