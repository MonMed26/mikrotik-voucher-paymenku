<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Helpers;
use App\Paymenku;
use App\Voucher;

// Webhook endpoint for paymenku.com payment.status_updated events.
header('Content-Type: application/json');

$rawBody = file_get_contents('php://input') ?: '';
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'invalid json']);
    exit;
}

$referenceId = $payload['reference_id'] ?? null;
$paymenkuTrxId = $payload['trx_id'] ?? null;

// Optional HMAC verification.
$signatureHeader = $_SERVER['HTTP_X_CALLBACK_SIGNATURE']
    ?? $_SERVER['HTTP_X_SIGNATURE']
    ?? $_SERVER['HTTP_SIGNATURE']
    ?? null;
$api = new Paymenku();
$signatureValid = $api->verifyCallbackSignature($rawBody, $signatureHeader);

$pdo = Database::pdo();
$logStmt = $pdo->prepare(
    'INSERT INTO webhook_logs (reference_id, paymenku_trx_id, payload, signature, signature_valid, status_verified, http_response_code)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$logArgs = [
    $referenceId,
    $paymenkuTrxId,
    $rawBody,
    $signatureHeader,
    $signatureValid === null ? null : ($signatureValid ? 1 : 0),
    null,
    null,
];

if ($signatureValid === false) {
    $logArgs[6] = 401;
    $logStmt->execute($logArgs);
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'invalid signature']);
    exit;
}

if (!$referenceId) {
    $logArgs[6] = 400;
    $logStmt->execute($logArgs);
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'missing reference_id']);
    exit;
}

// Mandatory: re-verify status by querying paymenku check-status.
$verifiedStatus = null;
$paidAt = null;
$verifiedAmount = null;
try {
    $resp = $api->checkStatus($referenceId);
    $verifiedStatus = $resp['data']['status'] ?? null;
    $paidAt = $resp['data']['paid_at'] ?? null;
    $verifiedAmount = isset($resp['data']['amount']) ? (int) round((float) $resp['data']['amount']) : null;
    $logArgs[5] = $verifiedStatus;
} catch (\Throwable $e) {
    Helpers::logLine('webhook re-verify failed: ' . $e->getMessage());
    $logArgs[5] = 'verify_error';
}

// Lookup transaction.
$tStmt = $pdo->prepare('SELECT * FROM transactions WHERE reference_id = ? LIMIT 1');
$tStmt->execute([$referenceId]);
$trx = $tStmt->fetch();
if (!$trx) {
    $logArgs[6] = 404;
    $logStmt->execute($logArgs);
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'transaction not found']);
    exit;
}

if ($verifiedStatus && in_array($verifiedStatus, ['pending', 'paid', 'expired', 'failed', 'refunded'], true)) {
    $upd = $pdo->prepare('UPDATE transactions SET status = ?, paid_at = ?, raw_callback = ?, paymenku_trx_id = COALESCE(?, paymenku_trx_id), amount = COALESCE(?, amount) WHERE id = ?');
    $upd->execute([
        $verifiedStatus,
        $paidAt,
        $rawBody,
        $paymenkuTrxId,
        $verifiedAmount,
        $trx['id'],
    ]);
    $trx['status'] = $verifiedStatus;
}

if ($trx['status'] === 'paid') {
    try {
        Voucher::provisionForTransaction((int) $trx['id']);
    } catch (\Throwable $e) {
        Helpers::logLine('Voucher provision (webhook) failed: ' . $e->getMessage());
    }
}

$logArgs[6] = 200;
$logStmt->execute($logArgs);
echo json_encode(['status' => 'ok']);
