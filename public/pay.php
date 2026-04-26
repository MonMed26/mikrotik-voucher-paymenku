<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

use App\Config;
use App\Database;
use App\Helpers;
use App\Paymenku;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Method not allowed';
    exit;
}

if (!Helpers::csrfCheck($_POST['_csrf'] ?? null)) {
    http_response_code(400);
    echo 'CSRF token invalid. Refresh halaman checkout.';
    exit;
}

$packageId = (int) ($_POST['package_id'] ?? 0);
$customerName = trim((string) ($_POST['customer_name'] ?? ''));
$customerEmail = trim((string) ($_POST['customer_email'] ?? ''));
$customerPhone = preg_replace('/[^0-9+]/', '', (string) ($_POST['customer_phone'] ?? ''));
$channelCode = trim((string) ($_POST['channel_code'] ?? ''));

if ($packageId <= 0 || $customerName === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || $customerPhone === '' || $channelCode === '') {
    http_response_code(400);
    echo 'Data tidak lengkap atau tidak valid.';
    exit;
}

$pdo = Database::pdo();
$stmt = $pdo->prepare('SELECT * FROM packages WHERE id = ? AND is_active = 1');
$stmt->execute([$packageId]);
$pkg = $stmt->fetch();
if (!$pkg) {
    http_response_code(404);
    echo 'Paket tidak ditemukan.';
    exit;
}

$referenceId = Helpers::generateReferenceId();
$amount = (int) $pkg['price'];

$pdo->beginTransaction();
try {
    $ins = $pdo->prepare(
        'INSERT INTO transactions
         (reference_id, package_id, customer_name, customer_email, customer_phone, amount, channel_code, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $referenceId,
        $packageId,
        $customerName,
        $customerEmail,
        $customerPhone,
        $amount,
        $channelCode,
        'pending',
    ]);
    $trxId = (int) $pdo->lastInsertId();
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    Helpers::logLine('DB insert trx failed: ' . $e->getMessage());
    http_response_code(500);
    echo 'Gagal membuat transaksi.';
    exit;
}

$returnUrl = Helpers::url('/status.php?ref=' . urlencode($referenceId));

try {
    $api = new Paymenku();
    $resp = $api->createTransaction([
        'reference_id' => $referenceId,
        'amount' => $amount,
        'customer_name' => $customerName,
        'customer_email' => $customerEmail,
        'customer_phone' => $customerPhone,
        'channel_code' => $channelCode,
        'return_url' => $returnUrl,
    ]);
} catch (\Throwable $e) {
    Helpers::logLine('paymenku createTransaction failed: ' . $e->getMessage());
    $upd = $pdo->prepare('UPDATE transactions SET status = ? WHERE id = ?');
    $upd->execute(['failed', $trxId]);
    http_response_code(502);
    echo 'Gagal membuat transaksi di payment gateway: ' . Helpers::e($e->getMessage());
    exit;
}

$data = $resp['data'] ?? [];
$paymenkuTrxId = $data['trx_id'] ?? null;
$payUrl = $data['pay_url'] ?? null;
$finalAmount = isset($data['amount']) ? (int) round((float) $data['amount']) : $amount;

$upd = $pdo->prepare('UPDATE transactions SET paymenku_trx_id = ?, pay_url = ?, amount = ? WHERE id = ?');
$upd->execute([$paymenkuTrxId, $payUrl, $finalAmount, $trxId]);

if (!$payUrl) {
    http_response_code(502);
    echo 'Payment URL tidak diterima dari paymenku.';
    exit;
}

Helpers::redirect($payUrl);
