<?php
declare(strict_types=1);

require __DIR__ . '/../files/app/SnellExtension/NativePreview.php';

use App\SnellExtension\NativePreview;

function check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL $label\n");
        exit(1);
    }
    echo "PASS $label\n";
}

$uuid = '123e4567-e89b-42d3-a456-426614174000';
$expected = '6c1e53af0c5406f7ebfd0b9a65b2b439d8a9f11bb764a838a47189e4a8d17b12';
$key = NativePreview::userKey(60, $uuid);
check($key === $expected, 'Go/PHP credential contract');
check(NativePreview::userKey(61, $uuid) !== $key, 'node-scoped key');
check(NativePreview::userKey(60, '123e4567-e89b-42d3-a456-426614174001') !== $key, 'UUID rotation');
$psk = str_repeat('a', 64);
$a = NativePreview::mihomo(60, $uuid, 'Snell-UAT', 'node.example.com', 42302, $psk);
$b = NativePreview::mihomo(60, '123e4567-e89b-42d3-a456-426614174001', 'Snell-UAT', 'node.example.com', 42302, $psk);
check($a['port'] === $b['port'] && $a['userkey'] !== $b['userkey'] && $a['psk'] === $b['psk'], 'one port, distinct UserKeys');
check(!str_contains(json_encode($a, JSON_THROW_ON_ERROR), $uuid), 'no raw UUID in client fixture');
foreach ([
    fn() => NativePreview::userKey(0, $uuid),
    fn() => NativePreview::userKey(60, 'invalid'),
    fn() => NativePreview::userKey(60, strtoupper($uuid)),
    fn() => NativePreview::mihomo(60, $uuid, 'test', 'node.example.com', 42302, $psk, 'unsafe-raw'),
    fn() => NativePreview::mihomo(60, $uuid, 'test', 'node.example.com', 0, $psk),
    fn() => NativePreview::mihomo(60, $uuid, 'test', 'node.example.com', 42302, $key),
] as $i => $invalid) {
    try {
        $invalid();
        check(false, "reject invalid fixture $i");
    } catch (InvalidArgumentException $e) {
        check(true, "reject invalid fixture $i");
    }
}
