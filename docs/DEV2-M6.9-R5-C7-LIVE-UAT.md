# R5-C7 — isolated live UAT and release decision

Status: not run against the operator's actual environment. This replaces the older loopback-only R5 procedure **for the normal-network candidate**. Keep legacy fixture flags disabled.

## 1. Candidate evidence and environment
- Download the final successful same-SHA `Snell R5 exact candidate acceptance` artifact. Read `r5-acceptance.json`; verify the panel/node/core/upstream pins, both archive SHA256 values and CI status. The gate produces release-shaped ZIPs without publishing a GitHub Release.
- Run the existing read-only `scripts/uat-preflight.py --directory ... --project ... --schema ... --username ...`. Confirm actual test schema, Redis 8.10.3 Unix socket and app image; the historical example is MariaDB 11.4.14 and xboard_test. Do not assume a previous test container is current.
- Back up the exact test DB, app/source/compose files and APP_KEY securely; confirm a restore on isolated storage. Build a fresh patched panel from the pinned upstream, not by applying twice to a previously patched source tree. Review migration status and run only missing XSE migrations on the UAT schema (including 000029 where absent). Keep original production containers and native services untouched.
- After review enable `XSE_NATIVE_PREVIEW`, `XSE_NATIVE_PRODUCT_ADMIN`, `XSE_NATIVE_MACHINE_INTEGRATION`, `XSE_NATIVE_BILLING_PREVIEW`, `XSE_NATIVE_BILLING_ISOLATION`, `XSE_NATIVE_NETWORK`, `XSE_NATIVE_NETWORK_GROUP_AUTH`, `XSE_NATIVE_NETWORK_SUBSCRIPTION` in UAT only, with native_compatible billing. Use an isolated test permission group and synthetic accounts. Keep strict flags and legacy UI replacements off. Enable `XSE_NATIVE_SHADOWTLS_NETWORK` only for the explicit wrapped test; enable `XSE_NATIVE_NETWORK_SURGE` only in the Surge test. Configure the HTTPS origin. Enable watch/device flags according to the tested config. Review config cache and worker restart.
- Candidate tag, node and core environment values must refer to an actual verified **prerelease** with both assets. Until that release exists, install verified ZIPs manually in the isolated host using the included installer and exact checksums; no fake tag and no legacy installer for a network candidate.

## 2. Actual host acceptance
Select a clean disposable AMD64 Linux systemd VPS, and a separate ARM64 host. Confirm node ingress firewall and host egress restrictions (including private, link-local and cloud metadata addresses), HTTPS control-plane certificate validation and TLS backend ownership. Use the same native XBoard Machine identity where testing coexistence, and distinct Snell Scope credential, service, config and state. Do not modify native xboard-node files. The normal-network Shadow-TLS backend is an operator-owned TLS service on localhost, with a certificate for its configured SNI; never expose that backend port unintentionally or disable certificate checks.

Use the existing Snell 扩展部署 entry to create a scope, and one-command installation after the approved prerelease exists. For a manually verified archive, follow the bundled install/CLI documentation; do not use the CI-only local-bundle environment overrides on a live machine. Keep secrets out of logs, screenshots and issue reports. Verify `xbctl-snell status`, `list`, `health`, systemd status, independent paths, native node health, matching scope and component versions, and actual listener address.

## 3. Evidence to record
| Case | Evidence |
|---|---|
| U01 | Before/after native service and listener inventory; exact candidate checksums; clean independent AMD64 install |
| U02 | Native Machine with plain and wrapped Snell children, actual remote authenticated client transfer; incorrect outer/inner PSK denied; no unintended host-local access |
| U03 | Ordinary native subscription URL, group inclusion/exclusion, per-user PSK, unsupported client exclusion, publication requires fresh readiness |
| U04 | Native purchase, renewal, plan change, UUID change, ban/expiry, exhausted allowance; no hidden second ledger |
| U05 | Measured native and Snell traffic, multiplier and native device limits, exact daily/monthly counters, receipt replay and reset behavior |
| U06 | Actual disconnect/reconnect, lost ACK, graceful drain, durable replay, maintenance transport change requires republication |
| U07 | Real ARM64 VPS installation, listener and authenticated transfer; hosted ARM64 CI does not substitute |
| U08 | Real Mihomo and Surge client versions and external transfers, including sustained and concurrent sessions; V4 server interoperability not claimed |
| U09 | Unpublish, retire via authenticated drain/audit, stop/disable and state-preserving uninstall; read-only exit and source preflight |
| U10 | Review actual production sizing, firewall, credential hygiene, operator recovery, independent backups and release decision |

Record timestamps, exact commit/asset IDs, redacted client versions and test results, operator and test scope IDs, evidence paths and outstanding issues. Each item must be observed PASS, FAIL or NOT RUN; no substitute for actual remote evidence. Keep production off until every required gate passes. No automatic migration to a future native Snell implementation without its real authentication, subscription and accounting contract.
