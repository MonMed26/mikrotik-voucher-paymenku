<?php
declare(strict_types=1);

namespace App;

class Settings
{
    public const VOUCHER_CHARSETS = [
        'lower'        => 'Huruf Kecil (a-z)',
        'upper'        => 'Huruf Besar (A-Z)',
        'mixed'        => 'Huruf Kecil + Besar',
        'alnum_lower'  => 'Huruf Kecil + Angka',
        'alnum_upper'  => 'Huruf Besar + Angka',
        'alnum_mixed'  => 'Huruf Campur + Angka',
        'numeric'      => 'Angka Saja (0-9)',
    ];

    public const VOUCHER_MODES = [
        'same'     => 'Username = Password',
        'separate' => 'Username & Password berbeda',
    ];

    private static array $cache = [];
    private static bool $loaded = false;

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        $rows = Database::pdo()->query('SELECT k, v FROM settings')->fetchAll();
        foreach ($rows as $r) {
            self::$cache[(string) $r['k']] = (string) $r['v'];
        }
        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        self::load();
        return self::$cache[$key] ?? $default;
    }

    public static function set(string $key, string $value): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)'
        );
        $stmt->execute([$key, $value]);
        self::$cache[$key] = $value;
        self::$loaded = true;
    }

    public static function voucherCharset(): string
    {
        $c = (string) self::get('voucher_charset', 'alnum_lower');
        return isset(self::VOUCHER_CHARSETS[$c]) ? $c : 'alnum_lower';
    }

    public static function voucherMode(): string
    {
        $m = (string) self::get('voucher_mode', 'same');
        return isset(self::VOUCHER_MODES[$m]) ? $m : 'same';
    }

    public static function voucherLength(): int
    {
        $l = (int) self::get('voucher_length', '8');
        if ($l < 4) {
            $l = 4;
        }
        if ($l > 32) {
            $l = 32;
        }
        return $l;
    }
}
