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

Actual two-Go-node reset; unproven crash recovery; integrated byte gate with durable allowance recovery; native protocol coexistence; scoped realtime revocation; distributed device/IP admission; persistent-media power-cut test; runtime/installer and actual UAT deployment/rollback rehearsal. All remain blockers for production.
