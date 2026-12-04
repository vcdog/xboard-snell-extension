# R5 restricted UAT acceptance

Status: procedure only; no live UAT has been verified. CI uses a disposable MariaDB 10.7.3 and Redis 8.10.3 Unix socket; it does not access customer data. Real UAT may use the independently upgraded MariaDB 11.4 instance. Verify actual versions and schema before any change.

## Entry gates
- Exact panel, node and core commit SHAs; all applicable CI jobs pass on that exact combination. Verify artifact digest against Actions metadata via trusted download; verify SHA256SUMS.txt and ELF machine type. AMD64 is executed by CI; ARM64 is cross-built and must still be run on real ARM64.
- Fresh dedicated test Machine and synthetic user(s), no production scope or existing native user; use test-only credentials. Existing R4 candidate and native Xboard-node service unchanged.
- Export a restorable UAT database backup and panel application/config/volume backup with access controls. Confirm host/container network and DB name are UAT only (never production schema). Run panel/apply.py in check mode against pinned upstream, review manifest; do not downgrade code after transport or publication decisions.
- ShadowTLS is deliberately loopback-only with a local TLS fixture and local TCP echo fixture. Do not expose the listener or arbitrary egress to the public Internet. Do not enable real-user publication. Default all new flags false. Enable only on isolated UAT clone, with reviewed synthetic user IDs intersecting XSE_NATIVE_BILLING_USERS.
- Use a certificate trusted by the test client for the local TLS fixture. No disable-certificate-verification setting. Never place scope tokens, UUIDs, PSKs or subscription URLs in tickets/log output; redact subscription path/query at reverse proxy and disable credential-bearing response logging.

## Read-only preflight (operator on actual UAT host)
Inspect containers and their images without printing environment secrets:
```sh
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Ports}}'
docker exec xboard_test-xboard-1 php -v
docker exec xboard_test-xboard-1 redis-cli -s /data/redis.sock INFO server | grep '^redis_version:'
docker exec xboard_test-xboard-1 supervisorctl -c /etc/supervisor/conf.d/supervisord.conf status
docker exec xboard_test-xboard-1 sh -lc 'grep -E "^(DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE)=" /www/.env'
```
The container name/path are historical UAT examples, not proven current. Confirm DB_DATABASE is xboard_test (or a separately approved disposable UAT schema) and DB_HOST is the intended test instance before migrations. Query SELECT VERSION(), DATABASE() with the existing approved DB client and inspect migration status; do not print passwords, tokens or APP_KEY. Compare native service status/port set before/after. Never run CI fixture seeding scripts against a live schema.

## Acceptance matrix
| ID | Operation | Evidence required |
|---|---|---|
| U01 | Fresh install / upgrade | Artifact checksums, version, native and Snell systemd units remain separate, clean config/state ownership, safe recovery |
| U02 | Machine create + Snell scope | Separate credentials, no native service interruption, ordinary user cannot administer |
| U03 | Mixed plain/wrapped children | Distinct listener ports, actual loopback payload, correct independent user identity |
| U04 | Credential & protocol denial | Wrong outer/inner credential and raw access denied, stale generation and old clients denied |
| U05 | Monitoring | Actual outer active/pending/success/failure/cancel/reject, generation match, no false zeros |
| U06 | Purchase | Synthetic native order; entitlement admitted only after completion; shared allowance |
| U07 | Renewal / plan change | Native period/group semantics, no old grant misuse or extra charge |
| U08 | UUID rotation / ban / expiry | Old inner PSK revoked; no new profile for excluded user |
| U09 | Traffic reset / exhaustion | Original native semantics, no double debit, no strict/compatible crossover |
| U10 | Subscription | Explicit loopback meta opt-in, exact applied user grant, no derivation/scope secret, no-store, unpublish and stale readiness deny |
| U11 | Switch / rotate outer password | Full Machine drain, settlement audit, old config fenced, history unchanged; native unaffected |
| U12 | Stop / restart / recovery | Durable receipt replay, no duplicate debit, readiness expires, new process counters reset |
| U13 | Retirement | Old endpoint remains fenced, historical accounting and publication record retained |
| U14 | ARM64 actual runtime | Independent install/service and local payload test on ARM64 hardware |
| U15 | Surge actual client | Format inspection does not equal runtime support; keep disabled pending real verification |

Capture exact package SHA, test account IDs, redacted timestamps, native order status, grant/receipt reconciliation and before/after counters for each case. Use actual native purchase/renewal APIs through test UI or authorized operator; do not directly edit order status or fake drain ACK. For incident rollback first close publication, disable Snell admission and drain ledger; preserve state, audit and backups; no automatic downgrade to R4.

## Exit
Every required item must have observed evidence. If unavailable, mark BLOCKED or NOT RUN. No live production deployment, public endpoint, general-user release, or real UAT claim from CI alone.
