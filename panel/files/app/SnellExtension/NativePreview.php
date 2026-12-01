<?php
declare(strict_types=1);

namespace App\SnellExtension;

/**
 * Native UserKey preview contract; deliberately not connected to the public
 * subscription or existing dev.1 endpoints. The caller must already have
 * validated user authorization and obtained a per-node server PSK.
 */
final class NativePreview
{
    private const DOMAIN = 'xboard-snell/userkey/v1:';

    public static function userKey(int $nodeId, string $uuid): string
    {
        if ($nodeId <= 0 || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuid)) {
            throw new \InvalidArgumentException('Invalid Snell node or user identity');
        }
        return hash_hmac('sha256', self::DOMAIN . $nodeId, $uuid);
    }

    /**
     * A standalone Mihomo v6 client fixture for isolated compatibility tests.
     * Never pass the actual user's UUID or server credentials to logs.
     * The returned array intentionally excludes UUID, user ID and other users.
     */
    public static function mihomo(
        int $nodeId,
        string $uuid,
        string $name,
        string $host,
        int $port,
        string $serverPsk,
        string $mode = 'default'
    ): array {
        if ($name === '' || preg_match('/[\x00-\x1f\x7f]/u', $name)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D', $host)
            || $port < 1 || $port > 65535
            || !preg_match('/^[A-Za-z0-9]{32,64}$/D', $serverPsk)
            || !in_array($mode, ['default', 'unshaped'], true)) {
            throw new \InvalidArgumentException('Invalid Snell preview parameters');
        }
        $userKey = self::userKey($nodeId, $uuid);
        if (hash_equals($serverPsk, $userKey)) {
            throw new \InvalidArgumentException('User key conflicts with server PSK');
        }
        return [
            'name' => $name,
            'type' => 'snell',
            'server' => $host,
            'port' => $port,
            'version' => 6,
            'psk' => $serverPsk,
            'userkey' => $userKey,
            'mode' => $mode,
            'udp' => true,
            'reuse' => true,
        ];
    }
}
