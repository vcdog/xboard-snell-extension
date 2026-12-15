#!/usr/bin/env python3
"""RC2 staging probe for Snell 4/5, plain and HTTP obfs.

For each row, assign a dedicated loopback SOCKS5 port on the test client to
exactly one disposable policy (no DIRECT fallback). Run once per policy:
  python3 tests/protocol_r5/snell_v45_probe.py v4-plain \
    --socks-port 10801 --fixture-url http://10.77.0.8:8080/snell.bin \
    --fixture-sha256 <expected-sha256-from-fixture-host>

Rows: v4-plain, v4-http-obfs, v5-plain, v5-http-obfs.
Place the fixed fixture on an isolated private IPv4 network, reachable from
the test nodes. Use a disposable PSK; never put it in this command or report.
Keep protocol version, kernel SHA, listening endpoint and negotiated
transport as separate node-side receipts for each row. For HTTP obfs, also
require a known mismatch to fail (plain client vs obfs-required listener).
A matching payload alone does NOT attest node version, obfs, or routing.
Until all receipts are verified, keep managed V4 and HTTP obfs unpublished.
"""

import argparse
import hashlib
import ipaddress
import json
import re
import subprocess
import tempfile
from pathlib import Path
from urllib.parse import urlsplit

CASES = {
    "v4-plain": (4, "plain"),
    "v4-http-obfs": (4, "http-obfs"),
    "v5-plain": (5, "plain"),
    "v5-http-obfs": (5, "http-obfs"),
}
RANGES = tuple(ipaddress.ip_network(s) for s in
               ("10.0.0.0/8", "172.16.0.0/12", "192.168.0.0/16"))
LIMIT = 8 * 1024 * 1024


def fixture_url(value):
    try:
        parts = urlsplit(value)
        ip = ipaddress.IPv4Address(parts.hostname or "")
        port = parts.port
    except ValueError:
        raise argparse.ArgumentTypeError("expected a private IPv4 fixture URL") from None
    if (parts.scheme != "http" or parts.username is not None
            or parts.query or parts.fragment or not parts.path.startswith("/")
            or port is None or not 1024 <= port <= 65535
            or not any(ip in net for net in RANGES)):
        raise argparse.ArgumentTypeError("use an isolated RFC1918 HTTP fixture with an explicit port")
    return value


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("case", choices=CASES)
    parser.add_argument("--socks-port", type=int, required=True)
    parser.add_argument("--fixture-url", type=fixture_url, required=True)
    parser.add_argument("--fixture-sha256", required=True)
    a = parser.parse_args()
    if not 1024 <= a.socks_port <= 65535:
        parser.error("SOCKS port must be in 1024..65535")
    if not re.fullmatch(r"[a-fA-F0-9]{64}", a.fixture_sha256):
        parser.error("fixture-sha256 must be 64 hex characters")

    version, transport = CASES[a.case]
    report = {"case": a.case, "expected_version": version,
              "expected_transport": transport, "node_route_verified": False}
    try:
        with tempfile.TemporaryDirectory(prefix="xse-snell-probe-") as tmp:
            output = Path(tmp) / "fixture"
            # -q ignores .curlrc. --noproxy "" overrides NO_PROXY.
            r = subprocess.run([
                "curl", "-q", "--silent", "--show-error", "--fail",
                "--socks5-hostname", f"127.0.0.1:{a.socks_port}",
                "--noproxy", "", "--proto", "=http", "--connect-timeout", "5",
                "--max-time", "15", "--max-filesize", str(LIMIT),
                "--output", str(output), "--write-out", "%{http_code}",
                "--", a.fixture_url,
            ], capture_output=True, text=True, timeout=20, check=False)
            if r.returncode or r.stdout != "200" or not output.is_file():
                report.update(result="probe_failed", curl_exit=r.returncode)
            elif not 0 < output.stat().st_size <= LIMIT:
                report.update(result="fixture_size_invalid")
            else:
                digest = hashlib.sha256(output.read_bytes()).hexdigest()
                report.update(result=("payload_verified" if digest == a.fixture_sha256.lower()
                                      else "digest_mismatch"),
                              payload_sha256=digest)
    except (OSError, subprocess.TimeoutExpired):
        report.update(result="probe_unavailable")
    print(json.dumps(report, sort_keys=True))
    return 0 if report["result"] == "payload_verified" else 1


if __name__ == "__main__":
    raise SystemExit(main())
