<?php
declare(strict_types=1);

namespace App\SnellExtension;

/**
 * Offline M2.4 fixture only. The caller must already have checked entitlement.
 * The node derivation secret is never included in a client configuration.
 * No public subscription endpoint calls this class yet.
 */
final class NativePSKPreview
{
    private const DOMAIN = 'xboard-snell/psk/v1:';

    public static function psk(int $nodeId, int $userId, string $uuid, string $derivationKey): string
    {
        if ($nodeId <= 0 || $userId <= 0
            || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuid)
            || !preg_match('/^[0-9a-f]{64}$/D', $derivationKey)) {
            throw new \InvalidArgumentException('Invalid Snell PSK derivation parameters');
        }
        return hash_hmac('sha256', self::DOMAIN . $nodeId . ':' . $userId . ':' . $uuid, hex2bin($derivationKey));
    }

    private static function validate(string $name, string $host, int $port, int $version, string $mode): void
    {
        if ($name === '' || trim($name) !== $name || preg_match('//u', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f,=]/u', $name)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D', $host)
            || $port < 1 || $port > 65535 || !in_array($version, [5, 6], true)
            || ($version === 5 && $mode !== '')
            || ($version === 6 && !in_array($mode, ['default', 'unshaped'], true))) {
            throw new \InvalidArgumentException('Invalid Snell PSK preview parameters');
        }
    }

    /** Format fixture only; no assertion of real Surge compatibility. */
    public static function surge(
        int $nodeId, int $userId, string $uuid, string $derivationKey,
        string $name, string $host, int $port, int $version, string $mode = ''
    ): string {
        if ($version === 6 && $mode === '') {
            $mode = 'default';
        }
        self::validate($name, $host, $port, $version, $mode);
        $psk = self::psk($nodeId, $userId, $uuid, $derivationKey);
        $line = "$name = snell, $host, $port, psk=$psk, version=$version, reuse=false";
        return $version === 6 ? $line . ', mode=' . $mode : $line;
    }

    /** Tested TCP-only fixture for Mihomo v1.19.34; not a public API. */
    public static function mihomo(
        int $nodeId, int $userId, string $uuid, string $derivationKey,
        string $name, string $host, int $port, int $version, string $mode = ''
    ): array {
        if ($version === 6 && $mode === '') {
            $mode = 'default';
        }
        self::validate($name, $host, $port, $version, $mode);
        $proxy = [
            'name' => $name,
            'type' => 'snell',
            'server' => $host,
            'port' => $port,
            'version' => $version,
            'psk' => self::psk($nodeId, $userId, $uuid, $derivationKey),
            'udp' => false,
            'reuse' => false,
        ];
        if ($version === 6) {
            $proxy['mode'] = $mode;
        }
        return $proxy;
    }

    public static function mihomoV5(
        int $nodeId, int $userId, string $uuid, string $derivationKey,
        string $name, string $host, int $port
    ): array {
        return self::mihomo($nodeId, $userId, $uuid, $derivationKey, $name, $host, $port, 5);
    }
}
