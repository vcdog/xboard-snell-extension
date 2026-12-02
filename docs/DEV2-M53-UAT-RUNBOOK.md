# M5.3 UAT deployment and rollback preparation

Status: **preparation only**. No production readiness, live deployment or released installer. A real UAT change window requires separate approval. Never run the official node installer for the independent Snell edition.

## 1. Read-only preflight

Verified target: Xboard e68fec50ef48d86f7666c5ff5e758f2a6e9fa313, MariaDB 10.7.3-MariaDB-1:10.7.3+maria~focal, Redis 8.10.3 via /data/redis.sock, port 0. Record actual image digest, Compose identity, isolated schema/account and volume. The production project remains untouched. A shared physical database server is unsuitable for destructive load and power-cut testing.

Example with placeholders: python3 scripts/uat-preflight.py --directory /path/to/panel_test --project panel_test --schema panel_test --username panel_test

The script rejects unexpected versions, root/global grants, roles, unexpected source mounts and volume names. It does not print database credentials or change services. Volume naming is not proof of exclusive access: inspect other consumers and resource limits separately.

## 2. Backup and change preparation

- Stop or isolate only UAT test traffic. Record existing service and port mappings.
- Back up the UAT database including native triggers, routines and events with a reviewed account. Verify restoration into a disposable separate schema, never production.
- Back up Redis with an approved consistency procedure; preserve original image digest, configuration, compose files, template and plugin hashes in access-controlled storage.
- Preserve all existing receipts, reconciliation decisions, barriers, reservations and local accounting state; pending work must not be deleted or silently waived.
- Build a separate immutable extension image from the pinned upstream source. Use panel/apply.py on a clean checkout, review its manifest and PHP lint, and verify the image in CI. Do not modify the running original container. Custom template bind mounts require manual merge review.

## 3. Migration and staged acceptance

Before any migration, recheck selected schema and account, review migration status and preview. Keep all new features disabled during migrations and baseline regression. Migration 000009 creates fence tables only; triggers require a separate DBA-reviewed install. Do not give the app SUPER or change global binlog settings on the shared SQL server. Verify trigger definitions and effective privileges.

Use synthetic allowlisted users, independent scope tokens, test nodes, state directories and ports. Keep XSE_NATIVE_RESET_BARRIER and XSE_NATIVE_QUOTA_RESERVATION false until the respective real runtime acceptance passes. The quota HTTP contract is now an explicit isolated preview gate, not approved for live UAT. It must remain disabled outside verified disposable CI. Record exact panel/node/core commits and CI evidence. Do not treat synthetic reports as two actual runtime nodes.

## 4. Rollback

1. Stop new extension admissions and the UAT Snell runtime only. Drain and retain pending reports and exact receipt identities.
2. Inspect open reset barriers, unresolved reconciliation, reservations and local proofs. No expiry-based release or forced ACK for offline participants. Do not disable gates to bypass pending accounting.
3. After settlement or a reviewed evidence-preserving recovery procedure, revert UAT to the recorded original image digest and configuration. Preserve extension tables and local accounting files. Do not run destructive migration down as ordinary rollback.
4. Trigger removal/schema rollback is a separate DBA-reviewed operation after proving no unsettled dependencies. An image rollback alone must not remove protection for pending work.
5. Verify original login, subscription, native nodes, database and Redis. Full schema restoration requires recovery-point review and must not overwrite newer valid billing evidence.

## 5. Outstanding release gates

Verified in isolated CI: actual two-Go-node weighted quota and reset barrier; clean restart with one-time owner handoff; real ENOSPC on bounded tmpfs. Still required: dirty crash recovery policy and proof; native protocol coexistence; scoped WebSocket scale and ingress acceptance; distributed device/IP admission; persistent-media power-cut test; production-scale throughput; runtime/installer and actual UAT deployment/rollback rehearsal. No live UAT or production readiness.

## 6. Additional M5.3 recovery and notification gates

Migrations 000013 (immutable owner handoff history) and 000014 (recovery-owner lookup index) must be included in migration review. Preserve the complete private node accounting directory and its ownership; never copy a clean state into a second active directory or restore a stale state as an ordinary rollback. A clean restart consumes its marker before requesting one-time SQL ownership transfer. Dirty state, failed handoff or unknown reports must remain blocked pending reviewed recovery.

Administrator recovery inspection: GET /api/v2/{admin-prefix}/snell/native/quota/recovery with scope_id, node_id and instance_id, optional user_id, after and limit. Outstanding bytes represent reservation capacity, not measured lost usage. Do not infer that the old process is dead from timestamps or release funds automatically.

XSE_NATIVE_WATCH defaults false. The optional separate `snell:native-watch --port=8077` worker listens only on loopback; any future UAT TLS ingress must route exactly `/api/v2/server/snell/native/watch`, preserve upgrade and Authorization headers, use the same verified HTTPS origin as control, and avoid recording bearer credentials. Do not publish the worker port directly or replace the ordinary Xboard ws-server. The node uses an explicitly enabled WatchPreview client. Hints are not grants; HTTPS snapshots and lease expiry remain authoritative. The current worker uses a one-second bounded SQL fingerprint scan, not a replayable event stream; benchmark database cost and reconnect/failure behavior before enabling in live UAT.


## 7. Native-compatible M5.3-R preflight

The architecture revision uses XSE_BILLING_MODE=native_compatible as its default profile, with all preview enable switches off. Keep strict fence, reset barrier, reservation and strict quota-user switches off for compatible UAT. Do not change an already-active strict installation into compatible mode in place. Review unresolved evidence before any offline profile transition. Retain historical evidence root tables; compatible execution no longer requires strict target/handoff runtime tables.

Review extension-only migrations 000015 and 000016 before any approved deployment. They retain original report identity and applied/reviewed effects; never use destructive down migration as ordinary rollback. Do not enable XSE_NATIVE_TIME_RATE or XSE_NATIVE_TRAFFIC_FILTERS before verifying original rate policy, plugin purity, reviewed revision and delayed-report behavior. Report-time rates follow native semantics. Never use reviewed historical adjustment as a debit against the current quota.

Both Redis TCP 6.2.17 and Unix socket 8.10.3 have passed isolated native event, mixed VLESS/Snell wire, and original order lifecycle acceptance. XSE_NATIVE_WATCH_EVENTS is opt-in and uses native node:push only for scoped refresh hints; retain periodic fallback. Confirm actual UAT Redis prefix, TLS ingress, worker restart, queue scheduling and original native node behavior. No actual UAT deployment, physical power-loss test or rollback rehearsal has occurred. See DEV2-M53-NATIVE-COMPAT.md for exact CI evidence and limitations.
