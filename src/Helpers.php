<?php
declare(strict_types=1);

namespace App;

class Helpers
{
    public static function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }

    public static function url(string $path = ''): string
    {
        $base = rtrim((string) Config::get('APP_URL', ''), '/');
        $path = '/' . ltrim($path, '/');
        return $base . $path;
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfCheck(?string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        return !empty($_SESSION['_csrf']) && is_string($token) && hash_equals($_SESSION['_csrf'], $token);
    }

    public static function generateReferenceId(): string
    {
        return 'INV-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * Generate a random voucher code using a charset preset.
     * Excludes confusing characters (0/O/o, 1/I/l) for clarity.
     */
    public static function generateVoucherCode(int $length = 8, string $charset = 'alnum_lower'): string
    {
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        switch ($charset) {
            case 'lower':       $chars = $lower; break;
            case 'upper':       $chars = $upper; break;
            case 'mixed':       $chars = $lower . $upper; break;
            case 'alnum_upper': $chars = $upper . $digits; break;
            case 'alnum_mixed': $chars = $lower . $upper . $digits; break;
            case 'numeric':     $chars = $digits; break;
            case 'alnum_lower':
            default:            $chars = $lower . $digits; break;
        }
        $out = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }

    public static function jsonResponse($data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }

    public static function flash(string $key, ?string $value = null)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if ($value === null) {
            $v = $_SESSION['_flash'][$key] ?? null;
            unset($_SESSION['_flash'][$key]);
            return $v;
        }
        $_SESSION['_flash'][$key] = $value;
    }

    public static function logLine(string $msg): void
    {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/app.log', '[' . date('c') . "] {$msg}\n", FILE_APPEND);
    }
}
