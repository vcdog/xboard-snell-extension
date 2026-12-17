"""Prepare copies of the optional Xboard_test compact-name adapters. No live writes."""
from pathlib import Path
import hashlib
import sys

SURGE = 'ef1705fccbec066e962f0d22a053c47ccb07f36b24ebedc7959d0839e6e50767'
META = '2c76e13f502e3f8fea4cb0569919b878332c22ed356df23c97eb496fc469a723'


def transform(source, expected, anchor, replacement):
    raw = source.read_bytes()
    if hashlib.sha256(raw).hexdigest() != expected or raw.count(anchor.encode()) != 1:
        raise ValueError(f'Unexpected compact-name adapter: {source.name}')
    return raw.replace(anchor.encode(), replacement.encode(), 1)


def prepare(source, output):
    # Compose mounts these custom adapters over the standard panel adapters.
    # Keep their native normalizers and deduplication, including group references.
    surge = transform(source / 'Surge.php', SURGE,
        '''            if (
                ($surgeDisplayBaseCount[$displayName] ?? 0) > 1
            ) {''',
        r'''            $snellName = is_array($item) && !empty($item['protocol_settings']['subscription_labels'])
                ? \App\SnellExtension\NativeSubscriptionLabels::name($item, $displayName) : null;
            if ($snellName !== null) {
                $displayName = $snellName;
            } elseif (($surgeDisplayBaseCount[$displayName] ?? 0) > 1) {''')
    meta = transform(source / 'ClashMeta.php', META,
        '            $stem = $normalizedBase . self::protocolMarker($server);',
        r'''            $snellName = is_array($server) && !empty($server['protocol_settings']['subscription_labels'])
                ? \App\SnellExtension\NativeSubscriptionLabels::name($server, $normalizedBase) : null;
            $stem = $snellName ?? ($normalizedBase . self::protocolMarker($server));''')
    output.mkdir(mode=0o700)
    (output / 'Surge.php').write_bytes(surge)
    (output / 'ClashMeta.php').write_bytes(meta)


if __name__ == '__main__':
    if len(sys.argv) != 3:
        raise SystemExit('usage: subscription-labels-compat.py SOURCE_DIR NEW_OUTPUT_DIR')
    prepare(Path(sys.argv[1]), Path(sys.argv[2]))
