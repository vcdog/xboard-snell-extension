<?php
declare(strict_types=1);

require __DIR__ . '/../files/app/SnellExtension/NativePSKPreview.php';
use App\SnellExtension\NativePSKPreview;

function check(bool $ok, string $label): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL $label\n");
        exit(1);
    }
    echo "PASS $label\n";
}

$uuid = '123e4567-e89b-42d3-a456-426614174000';
$other = '123e4567-e89b-42d3-a456-426614174001';
$secret = str_repeat('ab', 32);
$psk = NativePSKPreview::psk(60, 1, $uuid, $secret);
check($psk === '4d62b2cb2729a9854ff0bb95345fe04b799be004b6624ecbf22a1c20808e0010', 'Go/PHP PSK contract');
check(NativePSKPreview::psk(60, 2, $uuid, $secret) !== $psk, 'user ID scope');
check(NativePSKPreview::psk(61, 1, $uuid, $secret) !== $psk, 'node scope');
check(NativePSKPreview::psk(60, 1, $other, $secret) !== $psk, 'UUID rotation');
check(NativePSKPreview::psk(60, 1, $uuid, str_repeat('cd', 32)) !== $psk, 'node secret rotation');
$a = NativePSKPreview::surge(60, 1, $uuid, $secret, 'Snell-UAT', 'node.example.com', 42302, 6);
$b = NativePSKPreview::surge(60, 2, $other, $secret, 'Snell-UAT', 'node.example.com', 42302, 6);
check($a !== $b && str_contains($a, "psk=$psk") && str_contains($a, ', version=6, reuse=false, mode=default'), 'same endpoint distinct PSKs');
check(!str_contains($a, $uuid) && !str_contains($a, $secret) && !str_contains($a, 'userkey'), 'no secret or UUID in client fixture');
$v5 = NativePSKPreview::surge(60, 1, $uuid, $secret, 'Snell-UAT', 'node.example.com', 42301, 5);
check(!str_contains($v5, 'mode=') && str_contains($v5, 'version=5'), 'v5 mode omitted');
check(str_contains(NativePSKPreview::surge(60, 1, $uuid, $secret, 'Snell-UAT', 'node.example.com', 42302, 6, 'unshaped'), 'mode=unshaped'), 'v6 unshaped fixture');
$m = NativePSKPreview::mihomoV5(60, 1, $uuid, $secret, 'Snell-UAT', 'node.example.com', 42301);
check($m['psk'] === $psk && $m['udp'] === false && !isset($m['userkey']), 'Mihomo v5 TCP fixture');
check(!isset($m['mode']), 'Mihomo v5 mode omitted');
$v6d = NativePSKPreview::mihomo(60, 1, $uuid, $secret, 'Snell-UAT', 'node.example.com', 42302, 6);
$v6u = NativePSKPreview::mihomo(60, 2, $other, $secret, 'Snell-UAT', 'node.example.com', 42302, 6, 'unshaped');
check($v6d['version'] === 6 && $v6d['mode'] === 'default' && $v6u['mode'] === 'unshaped', 'Mihomo v6 modes');
check($v6d['psk'] !== $v6u['psk'] && $v6d['port'] === $v6u['port'], 'Mihomo v6 distinct PSKs');
check($v6d['udp'] === false && $v6d['reuse'] === false && !isset($v6d['userkey']), 'Mihomo v6 preview gates');
check(!str_contains(json_encode($v6d, JSON_THROW_ON_ERROR), $secret), 'Mihomo derivation secret excluded');
foreach ([
    fn() => NativePSKPreview::mihomo(60, 1, $uuid, $secret, 'test', 'node.example.com', 42302, 6, 'unsafe-raw'),
    fn() => NativePSKPreview::mihomo(60, 1, $uuid, $secret, 'test', 'node.example.com', 42301, 5, 'unshaped'),
    fn() => NativePSKPreview::psk(0, 1, $uuid, $secret),
    fn() => NativePSKPreview::psk(60, 0, $uuid, $secret),
    fn() => NativePSKPreview::psk(60, 1, 'invalid', $secret),
    fn() => NativePSKPreview::psk(60, 1, $uuid, 'short'),
    fn() => NativePSKPreview::surge(60, 1, $uuid, $secret, 'test', 'node.example.com', 42302, 6, 'unsafe-raw'),
    fn() => NativePSKPreview::surge(60, 1, $uuid, $secret, 'test', 'node.example.com', 42301, 5, 'default'),
    fn() => NativePSKPreview::surge(60, 1, $uuid, $secret, "test\nx", 'node.example.com', 42302, 6),
    fn() => NativePSKPreview::surge(60, 1, $uuid, $secret, 'test', 'bad,host', 42302, 6),
    fn() => NativePSKPreview::surge(60, 1, $uuid, $secret, 'test', 'node.example.com', 0, 6),
] as $i => $invalid) {
    try {
        $invalid();
        check(false, "reject invalid $i");
    } catch (InvalidArgumentException $e) {
        check(true, "reject invalid $i");
    }
}
