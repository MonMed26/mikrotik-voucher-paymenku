<?php
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/../lib/routeros_api.class.php';

/**
 * Thin wrapper around BenMenking/routeros-api for hotspot user provisioning.
 */
class Mikrotik
{
    private \RouterosAPI $api;
    private string $host;
    private int $port;
    private string $user;
    private string $pass;
    private bool $ssl;
    private bool $connected = false;

    public function __construct(?array $cfg = null)
    {
        $this->host = $cfg['host'] ?? (string) Config::get('MIKROTIK_HOST', '');
        $this->port = isset($cfg['port']) ? (int) $cfg['port'] : Config::int('MIKROTIK_PORT', 8728);
        $this->user = $cfg['user'] ?? (string) Config::get('MIKROTIK_USER', 'admin');
        $this->pass = $cfg['pass'] ?? (string) Config::get('MIKROTIK_PASS', '');
        $this->ssl  = $cfg['ssl']  ?? Config::bool('MIKROTIK_SSL', false);

        $this->api = new \RouterosAPI();
        $this->api->debug = false;
        $this->api->port = $this->port;
        $this->api->ssl = $this->ssl;
    }

    public function connect(): void
    {
        if ($this->connected) {
            return;
        }
        if ($this->host === '') {
            throw new \RuntimeException('MIKROTIK_HOST is not configured.');
        }
        if (!$this->api->connect($this->host, $this->user, $this->pass)) {
            throw new \RuntimeException('Failed to connect to MikroTik at ' . $this->host . ':' . $this->port);
        }
        $this->connected = true;
    }

    public function disconnect(): void
    {
        if ($this->connected) {
            $this->api->disconnect();
            $this->connected = false;
        }
    }

    /**
     * Add a hotspot user. Only sends name, password, profile, comment —
     * duration / data quota / rate are inherited from the user-profile on the
     * router (per Mona's spec). Comment must follow "vc-<code>" format.
     *
     * @return array{id:string} The MikroTik internal .id of the created user.
     */
    public function addHotspotUser(string $username, string $password, string $profile, string $comment): array
    {
        $this->connect();
        $args = [
            'name' => $username,
            'password' => $password,
            'profile' => $profile,
            'comment' => $comment,
        ];
        $resp = $this->api->comm('/ip/hotspot/user/add', $args);
        if (isset($resp['!trap'])) {
            $msg = $resp['!trap'][0]['message'] ?? 'unknown error';
            throw new \RuntimeException('MikroTik error: ' . $msg);
        }
        $id = '';
        if (isset($resp['ret'])) {
            $id = (string) $resp['ret'];
        } elseif (isset($resp[0]['ret'])) {
            $id = (string) $resp[0]['ret'];
        }
        return ['id' => $id];
    }

    public function removeHotspotUser(string $name): void
    {
        $this->connect();
        $found = $this->api->comm('/ip/hotspot/user/print', ['?name' => $name]);
        if (is_array($found)) {
            foreach ($found as $row) {
                if (isset($row['.id'])) {
                    $this->api->comm('/ip/hotspot/user/remove', ['.id' => $row['.id']]);
                }
            }
        }
    }

    public function ping(): bool
    {
        try {
            $this->connect();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function __destruct()
    {
        try {
            $this->disconnect();
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
