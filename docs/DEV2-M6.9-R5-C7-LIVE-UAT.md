# R5-C7 — isolated live UAT and release decision

Status: RC1 prerelease published and verified; live VPS UAT not run. This replaces the older loopback-only R5 procedure **for the normal-network candidate**. Keep legacy fixture flags disabled.

## 1. Candidate evidence and environment
- Use [m6.9-uat-r5-rc1](https://github.com/vcdog/Xboard-Node/releases/tag/m6.9-uat-r5-rc1). Release 471186577 contains the exact previously accepted ZIPs, SHA256SUMS.txt and historical r5-acceptance.json. The release workflow [47652007004](https://github.com/vcdog/Xboard-Node/actions/runs/47652007004) verified both uploaded archive digests and the node tag. The JSON is prepublication CI evidence, not a claim that live UAT passed. The current lock is dev2/versions.lock.json:r5_consolidation.
- Run the existing read-only `scripts/uat-preflight.py --directory ... --project ... --schema ... --username ...`. Confirm actual test schema, Redis 8.10.3 Unix socket and app image; the historical example is MariaDB 11.4.14 and xboard_test. Do not assume a previous test container is current.
- Back up the exact test DB, app/source/compose files and APP_KEY securely; confirm a restore on isolated storage. Build a fresh patched panel from the pinned upstream, not by applying twice to a previously patched source tree. Review migration status and run only missing XSE migrations on the UAT schema (including 000029 where absent). Keep original production containers and native services untouched.
- After review enable `XSE_NATIVE_PREVIEW`, `XSE_NATIVE_PRODUCT_ADMIN`, `XSE_NATIVE_MACHINE_INTEGRATION`, `XSE_NATIVE_BILLING_PREVIEW`, `XSE_NATIVE_BILLING_ISOLATION`, `XSE_NATIVE_NETWORK`, `XSE_NATIVE_NETWORK_GROUP_AUTH`, `XSE_NATIVE_NETWORK_SUBSCRIPTION` in UAT only, with native_compatible billing. Use an isolated test permission group and synthetic accounts. Keep strict flags and legacy UI replacements off. Enable `XSE_NATIVE_SHADOWTLS_NETWORK` only for the explicit wrapped test; enable `XSE_NATIVE_NETWORK_SURGE` only in the Surge test. Configure the HTTPS origin. Enable watch/device flags according to the tested config. Review config cache and worker restart.
- The updated deploy/xboard-test/compose.snell.yaml pins RC1 and both full component revisions. It preserves the existing base Compose DB, Redis, port and volume settings. Optional UAT ShadowTLS and Surge profiles are explicitly enabled with XSE_UAT_SHADOWTLS=true and XSE_UAT_SURGE=true before rendering/recreating the UAT container. Do not apply the override to production. Create a dedicated test permission group; publication remains an explicit action per node.

## Deployment preparation (operator, UAT only)

Accepted application source: `a178e38aee27ba7d95ee69fb25383dff8aa75222`. The subsequent deployment commit changes no panel application files or Dockerfile. Keep the accepted source identity in the image label. From a checkout of the updated consolidation branch:

~~~bash
PANEL_REV=a178e38aee27ba7d95ee69fb25383dff8aa75222
IMAGE=local/xboard-test-snell-uat:m6.9-uat-r5-rc1
git diff --exit-code "$PANEL_REV" HEAD -- panel deploy/xboard-test/Dockerfile
docker build -f deploy/xboard-test/Dockerfile \
  --build-arg XSE_REVISION="$PANEL_REV" \
  -t "$IMAGE" .
docker image inspect "$IMAGE" --format '{{index .Config.Labels "io.ijeko.xse.revision"}}'
~~~

Use the existing actual UAT base Compose file and project, not the production directory. Before any recreate, run the read-only preflight against the clean pinned baseline with explicit UAT project/schema/account. If the existing container is already a derived image or has custom mounts and the old baseline preflight refuses, stop and review that identity/mount diff; do not weaken the isolation checks. Save original image/compose/env backups and the exact test schema backup. Review migration status and apply only outstanding reviewed migrations, including 000029 where missing. Do not run migrate:rollback or down -v. The checked-in override has no database connection settings and creates no second DB or Redis. Merge with the actual base using docker compose -p xboard_test -f BASE -f /absolute/checkout/deploy/xboard-test/compose.snell.yaml config --quiet; inspect image, project, mount and DB identity without printing secrets. Only then recreate the xboard service with --no-deps after the schema and cache/worker plan is approved.

The candidate installer uses the verified prerelease and original Snell 扩展部署 launcher, not the old R2.5.3 installer. Native-compatible watch is enabled in the configuration, but the actual isolated snell:native-watch worker and authenticated WSS reverse proxy still need operator validation in the real UAT; do not expose the worker's loopback port. No CI result verifies the operator's live reverse proxy.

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
