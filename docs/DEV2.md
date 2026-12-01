# Xboard Snell Extension v1.0.0-dev.2 — M1

Status: development preview, NOT deployable as a production Snell integration.
The default branch and v1.0.0-dev.1 independent-instance compatibility backend remain unchanged.

## Architecture

One logical Xboard node = one fixed listening port. Existing plan/group/user relations remain the authority. The future native backend must receive the same filtered users and limits as other Xboard-Node protocols, count authenticated payloads by Xboard user ID, and report traffic through the existing panel API. No per-user public port pool for this native backend.

M1 implements the matching Go/PHP key contract and standalone Mihomo v6 fixture. The reconstructed cedar-based M2 foundation adds strict managed authorization validation and atomic user snapshots, but is not connected to wire authentication. It does not connect the preview builder to any actual listener, admin endpoint, Machine binding, billing, or public subscription. The Go builder is loopback-only. No claims of Surge support or runtime capacity.

## Version boundaries

See `dev2/versions.lock.json` for exact base and preview commits. The sing-box fork now starts from cedar2025/sing-box's exact testing commit 2e665cb7e295, matching the existing Xboard-Node dependency. The old official-fork preview was deleted and superseded by the new managed authorization foundation. The committed module graph remains unchanged; the newer sing-snell dependency is tested in a disposable compatibility probe. Runtime protocol registration, API migration and cedar behavior regression remain open. Use exact commit references, not latest or a rolling branch. Do not change the production image or service.

## P0 gates

- [x] Isolate development branches and preserve dev.1.
- [x] Add opt-in strict managed-user configuration guard; no shared-PSK fallback on an empty snapshot.
- [x] Implement matching per-node key derivation and config/client fixture tests.
- [ ] Run CI and inspect results.
- [ ] Review shared-PSK + UserKey confidentiality, impersonation/replay and standard independent-PSK authentication. The shared PSK is known to clients; never assume this alone proves user isolation.
- [ ] Reconcile cedar fork APIs and dependency versions. Retain original protocol behavior.
- [x] Implement and test an isolated immutable authorization snapshot store, including deny-all replacement.
- [ ] Integrate race-free authorization updates into actual wire authentication. sing-snell's current UpdateUsers rejects empty lists and replaces its map without synchronization; stable identities and revocation of existing TCP/UDP/reused sessions are required.
- [ ] Fail closed for missing or unknown auth identity before routing. Preserve authenticated counters across updates and prevent duplicate billing.
- [ ] Verify speed and alive-IP device gates, including cross-node, NAT, TCP/UDP and Shadow-TLS source attribution. IP counts are not exact physical device counts.
- [ ] Verify Surge and Mihomo with real clients; standard per-user PSK compatibility is a separate research gate, no custom crypto implementation yet.
- [ ] Integrate panel API / native admin / templates, then run full lifecycle and 500/1000/2000-user connection/handshake load tests.
- [ ] Verify isolated Systemd and Docker upgrades/rollback and sign/checksum immutable release artifacts.

## Local fixture checks

```sh
php panel/tests/native_preview_test.php
# In the Xboard-Node feature branch:
go test -race ./internal/snell
# In the sing-box feature branch:
go test -race ./protocol/snell
bash scripts/snell-dev2-dependency-probe.sh
```

The user UUID is secret input to HMAC; output is node-scoped hex. No raw UUID in the generated client fixture. Real credentials must not enter logs, CI, or sample files. Core logs and existing trackers need audit before runtime integration. Only synthetic data in tests.

No production deployment or automatic release from these branches. A future upstream merge must be verified with regression tests, a pinned compatibility matrix and UAT before publishing any custom image.
