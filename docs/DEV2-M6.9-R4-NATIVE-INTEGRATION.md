# M6.9-R4 native server integration — first backend slice

Status: development candidate; NOT a production release and NOT a UI acceptance.

## Locked inputs

- R2 baseline: `659e55dc4591bb8544af836116b2f9db38dc1ee1` (40 commits ahead of R1, zero behind).
- R1 accepted: `603e99f1022773eb02635b30b70dc547ad5b2d87`.
- Native panel: cedar2025/Xboard `e68fec50ef48d86f7666c5ff5e758f2a6e9fa313`.
- Native React distribution submodule: cedar2025/xboard-admin-dist `ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7`; pinned tree contains built resources, not the corresponding React source.
- Existing independent node installer remains pinned to `m6.9-uat-r2.5.3`. No node binary, billing, reset or quota algorithm changes.

## R4.0–R4.4 contract

One native Machine per host. Existing bound scopes keep their admission setting. A Machine without a scope is off by default. Optional `snell_enabled` on native `POST /server/machine/save` performs native save and capability change in one DB transaction. Without the field the old response contract is unchanged. With the field, `data.snell` contains the scope state and a one-time token only for first enrollment; edit returns structured data rather than data:true.

Admin-only routes under the existing native admin prefix:

- GET `/snell/product/machine/status?machine_id=ID`: native heartbeat, independent Snell heartbeat, configured capability, admission availability, scope ID, pinned installer URL and associated active/draft Snell nodes. No credentials.
- POST `/snell/product/machine/capability`: machine_id, snell_enabled. Repeat enable is idempotent and does not rotate tokens.
- POST `/snell/product/machine/bootstrap-token`: machine_id; one-time rotation only if the scope has never heartbeated and has no node history. No view-token endpoint: existing credentials are hashed. Used scope rotation must wait for a verified drain-aware protocol.

Feature gate: `XSE_NATIVE_MACHINE_INTEGRATION=true` in isolated UAT, in addition to the existing native product gates. Default false. Migration 000020 must be applied before enabling the feature. Runtime admission respects the persisted flag even when the admin feature gate is off. Scope authentication stays valid for already-issued settlement receipts after admission is disabled. Re-enable intentionally restores previously activated eligible nodes. The native Machine's own is_active still gates admission. Existing Machine deletion retains scope/evidence.

## UI boundary / remaining work

The pinned panel references a compiled admin distribution, not a source checkout. Do not delete the old functional launcher before a tested native React replacement is available. Do not patch minified bundles or attach more DOM text-selector hooks to claim native integration. Obtain the matching admin source/build pipeline, then implement create/edit switch, integrated detail, independent bootstrap token and installer UI, combined node table, and remove old launcher in the same tested cutover. Native list counts and native dispatcher bindings intentionally remain unchanged here; combined display is a frontend integration task. Snell node protocol form remains a subsequent R4.5+ task.

The existing JS installer builder already restricts UAT install commands to https://cloud-test.ijeko.com. A native frontend must use that pinned contract, not construct a command using a production app_url. Never persist the returned token in browser storage or logs; clear it from the UI on close. Used-token reset, host resource merging, production deployment and native browser UAT remain unaccepted.

## Regression

Branch-specific CI includes synthetic patch apply/restore and the pinned Laravel MariaDB 10.7.3 + Redis Unix socket product HTTP fixture: default-off, atomic rollback, native edit, existing scope reuse, no secret in status, admin authorization, admission disable, receipt replay, native-token independence, safe bootstrap rotation and old-scope-token rejection. CI success and separate real UAT must be verified before promotion.

See [R4.0-R CI baseline](DEV2-M6.9-R4.0-R-BASELINE.md) and [source-owned Machine workspace preview](DEV2-M6.9-R4-MACHINE-UI-PREVIEW.md). This is an opt-in route adapter, not the original React source; the fallback launcher remains available outside the preview route.
