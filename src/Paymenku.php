<?php
declare(strict_types=1);

namespace App;

/**
 * Minimal client for paymenku.com REST API v1.
 *
 * Endpoints used:
 *   GET  /payment-channels
 *   POST /transaction/create
 *   GET  /check-status/{order_id}
 */
class Paymenku
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct(?string $apiKey = null, ?string $baseUrl = null)
    {
        $this->apiKey = $apiKey ?? (string) Config::get('PAYMENKU_API_KEY', '');
        $this->baseUrl = rtrim($baseUrl ?? (string) Config::get('PAYMENKU_BASE_URL', 'https://paymenku.com/api/v1'), '/');
    }

    /**
     * @return array{va?:array, ewallet?:array, qris?:array, retail?:array}
     */
    public function getPaymentChannels(): array
    {
        $res = $this->request('GET', '/payment-channels');
        return $res['data'] ?? [];
    }

    public function createTransaction(array $payload): array
    {
        $required = ['reference_id', 'amount', 'customer_name', 'customer_email', 'customer_phone', 'channel_code'];
        foreach ($required as $k) {
            if (!isset($payload[$k]) || $payload[$k] === '') {
                throw new \InvalidArgumentException("Missing required field: {$k}");
            }
        }
        return $this->request('POST', '/transaction/create', $payload);
    }

    public function checkStatus(string $orderId): array
    {
        $orderId = rawurlencode($orderId);
        return $this->request('GET', "/check-status/{$orderId}");
    }

    /**
     * Verify webhook HMAC SHA256 signature using callback secret.
     * Returns null when no secret is configured (cannot verify).
     */
    public function verifyCallbackSignature(string $rawBody, ?string $signatureHeader): ?bool
    {
        $secret = (string) Config::get('PAYMENKU_CALLBACK_SECRET', '');
        if ($secret === '' || $signatureHeader === null || $signatureHeader === '') {
            return null;
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, strtolower(trim($signatureHeader)));
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        if ($this->apiKey === '') {
            throw new \RuntimeException('PAYMENKU_API_KEY is not configured.');
        }

        $ch = curl_init();
        $url = $this->baseUrl . $path;
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new \RuntimeException("Paymenku request failed: {$err}");
        }

        $decoded = json_decode((string) $resp, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException("Paymenku invalid JSON (HTTP {$httpCode}): " . substr((string) $resp, 0, 200));
        }
        if ($httpCode >= 400 || (isset($decoded['status']) && $decoded['status'] !== 'success')) {
            $msg = $decoded['message'] ?? json_encode($decoded);
            throw new \RuntimeException("Paymenku API error (HTTP {$httpCode}): {$msg}");
        }
        return $decoded;
    }
}
