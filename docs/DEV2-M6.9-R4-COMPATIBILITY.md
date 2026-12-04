# R4.0-R: version adapters and upgrade gate

Status: development candidate. This commit is not a production image or an acceptance of a second upstream version.

## Structure

- `panel/adapters/xboard/versions.json`: explicit full-commit allowlist, upstream image hint, admin gitlink, original Git blob fingerprints, patch file list, acceptance status.
- `panel/adapters/xboard/e68fec50ef48d86f7666c5ff5e758f2a6e9fa313/`: existing native patch anchors split into server/admin, route, billing, event and subscription modules. PHP core, settlement logic and node binaries remain unchanged.
- `panel/compatibility.py`: read-only selection, raw-byte verification of patched files, critical API/ORM/dependency files and native migrations, plus the complete pinned admin distribution.
- `panel/apply.py`: shared apply/restore/lint engine with optional JSON report.

Only the pinned current upstream is registered. Git checkout HEAD must match the selected commit; local modification of any fingerprinted file is rejected even if the old text anchor remains. No generic adapter or automatic patching of unknown versions. A non-git source requires explicit full commit, opt-in and backend and complete frontend fingerprints. A backend-only Git checkout can be tested without the distribution; that report explicitly says not_materialized. Image builds require actual frontend bytes and reject unregistered files.

## Read-only preflight

```sh
python3 panel/apply.py /path/to/clean-xboard \
  --backup /tmp/xse-backup-unused \
  --upstream-commit e68fec50ef48d86f7666c5ff5e758f2a6e9fa313 \
  --require-admin-assets --check --report /tmp/xse-compatibility.json
```

The report is source compatibility only: never proof of CI, UAT, runtime database state, frontend source-level integration or production readiness. A mismatched file, unexpected version or absent required asset blocks install/build. Do not use non-git mode to override an unknown checkout.

## Derived UAT image

```sh
docker build -f deploy/xboard-test/Dockerfile \
  --build-arg XBOARD_BASE=ghcr.io/cedar2025/xboard:e68fec5 \
  --build-arg XBOARD_UPSTREAM_COMMIT=e68fec50ef48d86f7666c5ff5e758f2a6e9fa313 \
  --build-arg XSE_REVISION="$(git rev-parse HEAD)" \
  -t local/xboard-test-snell-uat:r4-compat .
```

The candidate embeds source compatibility and patch manifests. The base tag is an input hint, not a supply-chain digest lock; production release must additionally pin an independently verified OCI digest and candidate image digest. Never use official latest or auto-update the running extension container. This build does not migrate databases.

## Rollback and upgrade boundaries

Before any candidate UAT deployment: verify separate schema and Redis isolation; capture consistent database backup, config/key material and pending-node settlement state; record both image digests and node API version; run migration status and verify counters/receipts before and after. Do not overwrite the existing service/container during build. Preserve the old extension image rather than switching to plain upstream.

Migration 000020 is additive and existing bound scopes stay enabled by default. SQL matrix tests exercise the actual migration against populated evidence and prevent destructive down when a disabled Machine scope exists. A source restore is not a database rollback. In particular, older R2 code does not interpret machine_admission_enabled. **Do not roll back to R2 when any bound Machine has admission disabled**, even if the new column remains in place. Inspect read-only:

```sql
SELECT COUNT(*) AS disabled_machine_scopes
FROM xse_native_scopes
WHERE native_machine_id IS NOT NULL AND machine_admission_enabled = 0;
```

A zero count is necessary, not sufficient: reconcile pending traffic, check schema compatibility and perform rollback rehearsal. Do not re-enable scopes merely to make rollback possible; use a compatible R4 recovery build, or quiesce and reconcile before a verified recovery plan. Do not downgrade historical migrations or restore a stale database over new traffic.

## Unresolved frontend / future releases

The registered upstream submodule is compiled React assets. A source-level build or stable extension API remains unconfirmed. No new DOM hooks/minified patches are introduced; the existing launcher remains as a temporary compatibility path. A new upstream version requires a new explicit adapter, verified image and assets, real migration/API/SQL/HTTP tests, browser UAT and approval. Core still directly calls native Laravel models/services in several places; this refactor separates patch mechanics, not every business dependency.

## Upstream discovery

`scripts/xboard-upstream-watch.py` resolves the latest non-prerelease release (if present) and default branch HEAD separately to full commits, compares them with the explicit registry, and emits a read-only JSON report. An unregistered revision is unverified, not automatically incompatible or supported. Discovery never authorizes a release, rebuild, migration or deployment. `.github/workflows/upstream-watch.yml` runs on relevant R4 pushes; scheduled and manual workflows require the file on the repository default branch. Until merged, do not claim recurring monitoring is active.

The discovered community admin projects are not established as the matching original frontend: Shannon-x/XBoard-admin and imrelax/Xboard-admin use Vue rewrites; VoidInTheShell/xboard-admin is paired with its own backend fork; 1712872354/xboard-admin-rebuilt describes itself as a reconstruction of published artifacts. These are investigation leads, not a basis for replacing the native frontend without provenance, licensing, feature/API parity and browser regression review.
