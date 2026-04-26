<?php
declare(strict_types=1);

namespace App;

class Voucher
{
    /** Comment prefix REQUIRED by Mona's spec — must always start with "vc-". */
    public const COMMENT_PREFIX = 'vc-';

    /**
     * Create voucher row + push to MikroTik for a paid transaction. Idempotent.
     *
     * @return array{username:string,password:string,profile:string,comment:string,pushed:bool,error:?string}
     */
    public static function provisionForTransaction(int $transactionId): array
    {
        $pdo = Database::pdo();
        $trx = $pdo->prepare(
            'SELECT t.*, p.mikrotik_profile FROM transactions t
             JOIN packages p ON p.id = t.package_id WHERE t.id = ? LIMIT 1'
        );
        $trx->execute([$transactionId]);
        $row = $trx->fetch();
        if (!$row) {
            throw new \RuntimeException("Transaction #{$transactionId} not found.");
        }
        if ($row['status'] !== 'paid') {
            throw new \RuntimeException("Transaction #{$transactionId} not paid yet.");
        }

        // Idempotency: check existing voucher.
        $existing = $pdo->prepare('SELECT * FROM vouchers WHERE transaction_id = ? LIMIT 1');
        $existing->execute([$transactionId]);
        $voucher = $existing->fetch();

        if (!$voucher) {
            [$username, $password] = self::generateCredentials();
            $comment = self::COMMENT_PREFIX . $username;

            $ins = $pdo->prepare(
                'INSERT INTO vouchers (transaction_id, username, password, profile, comment, pushed_to_mikrotik)
                 VALUES (?, ?, ?, ?, ?, 0)'
            );
            $ins->execute([
                $transactionId,
                $username,
                $password,
                $row['mikrotik_profile'],
                $comment,
            ]);
            $voucherId = (int) $pdo->lastInsertId();
            $voucher = [
                'id' => $voucherId,
                'username' => $username,
                'password' => $password,
                'profile' => $row['mikrotik_profile'],
                'comment' => $comment,
                'pushed_to_mikrotik' => 0,
            ];
        }

        $pushed = (bool) $voucher['pushed_to_mikrotik'];
        $error = null;
        if (!$pushed) {
            $error = self::pushToMikrotik(
                (int) $voucher['id'],
                (string) $voucher['username'],
                (string) $voucher['password'],
                (string) $voucher['profile'],
                (string) $voucher['comment']
            );
            $pushed = ($error === null);
        }

        return [
            'username' => $voucher['username'],
            'password' => $voucher['password'],
            'profile' => $voucher['profile'],
            'comment' => $voucher['comment'],
            'pushed' => $pushed,
            'error' => $error,
        ];
    }

    /**
     * Generate username/password according to current settings.
     * Retries on collision with existing voucher username.
     *
     * @return array{0:string,1:string}
     */
    public static function generateCredentials(): array
    {
        $pdo = Database::pdo();
        $charset = Settings::voucherCharset();
        $length = Settings::voucherLength();
        $mode = Settings::voucherMode();

        $check = $pdo->prepare('SELECT id FROM vouchers WHERE username = ? LIMIT 1');
        for ($i = 0; $i < 10; $i++) {
            $username = Helpers::generateVoucherCode($length, $charset);
            $check->execute([$username]);
            if ($check->fetch() === false) {
                $password = $mode === 'separate'
                    ? Helpers::generateVoucherCode($length, $charset)
                    : $username;
                return [$username, $password];
            }
        }
        // Fallback: append numeric suffix if collisions persist.
        $username = Helpers::generateVoucherCode($length, $charset) . dechex(random_int(0, 0xFFFF));
        $password = $mode === 'separate'
            ? Helpers::generateVoucherCode($length, $charset)
            : $username;
        return [$username, $password];
    }

    /**
     * Push a voucher row to MikroTik. Updates the row.
     * Returns null on success, error string on failure.
     */
    public static function pushToMikrotik(int $voucherId, string $username, string $password, string $profile, string $comment): ?string
    {
        $pdo = Database::pdo();
        try {
            $mt = new Mikrotik();
            $r = $mt->addHotspotUser($username, $password, $profile, $comment);
            $upd = $pdo->prepare('UPDATE vouchers SET pushed_to_mikrotik = 1, mikrotik_id = ?, push_error = NULL WHERE id = ?');
            $upd->execute([$r['id'] ?: null, $voucherId]);
            return null;
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $upd = $pdo->prepare('UPDATE vouchers SET pushed_to_mikrotik = 0, push_error = ? WHERE id = ?');
            $upd->execute([$msg, $voucherId]);
            Helpers::logLine('MikroTik push failed for voucher #' . $voucherId . ': ' . $msg);
            return $msg;
        }
    }
}
