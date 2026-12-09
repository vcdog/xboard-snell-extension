# RC2 UI-01..04 candidate

Base extension 79ebc0734cc2d321493775f4748be9cb5460e31a; native Xboard e68fec50ef48d86f7666c5ff5e758f2a6e9fa313; admin ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7. Actual 6.52 MB bundle blob 5330d58c30fd553a57624eef6992bd2bbaa9f828 inspected. Vlt registers node-management children; ect/tct/ict render native sidebar; B3t is the Machine page; A3t is native Machine detail. Native HSL tokens reused.

Generate separate content-addressed entry via exact fingerprint and anchor checks. Native route /server/snell under authenticated server route. Preserve original React assets, manifest, forms, tables, backend APIs, schema, billing and node runtime. Read-only A3t card opens extension with validated Machine ID. Five tabs reuse RC1 forms/lifecycle; monitor uses fresh telemetry, billing reads monthly native aggregates and first 100 pending records, maintenance shows pinned installer and status. User monthly aggregate includes all protocols. Zero pending is not proof of balance. Full evidence drill-down and maintenance mutations remain future gates. UI-06/11 extend the native creation form and reuse the native server list. UI-07/10 reuse the native node form and table shell while routing managed Snell reads/writes through separate bounded product APIs. UI-05 adds an opt-in read-only count to the existing MachineController.fetch response; it does not change the native runtime inventory.

## UAT
Do not deploy before exact-commit CI and UAT approval. Build from existing RC1 image (not upstream), preserve custom protocol/template mounts. From repository root:

    docker build -f deploy/xboard-test/Dockerfile.rc2-ui -t local/xboard-test-snell-uat:m6.9-uat-r5-rc2-ui1 --build-arg XSE_UI_REVISION="$(git rev-parse HEAD)" .

Append compose.rc2-ui.yaml after compose.snell.yaml in existing UAT project. Set XSE_RC2_UI=true only in UAT; defaults false. APP_DEBUG=false and RC1 product/machine gates required. Clear Laravel config/view caches and recreate only UAT panel according to existing procedure. No migration or Node upgrade. Keep RC1 image and DB/Redis volumes/ports/env/candidate revisions.

Rollback: set XSE_RC2_UI=false and recreate UAT panel, or omit the extra override and restore original RC1 image. Clear config/view cache. No migrate:rollback.

## P03 offline build-tree verification and recovery

Use the same revision of the repository on an isolated, non-serving RC1 build tree only (Linux/Docker). These commands do not start, stop, or update running services.

    python3 ui/patches/registry.py --check /path/to/rc1 --patch 009
    python3 ui/rc2/build.py /path/to/rc1 --check
    python3 ui/rc2/build.py /path/to/rc1 --apply
    python3 ui/rc2/build.py /path/to/rc1 --status
    python3 ui/rc2/build.py /path/to/rc1 --rollback

The first command validates anchors and declared fragments with the dependency closure, not a standalone browser bundle. The full runnable profile needs all thirteen active patches (001–013). Explicit --patch selections are allowed only if their dependency closure covers the whole wired profile. No arbitrary subset or hot update.

The build command uses a workspace lock and a private .xse-rc2-ui journal with patch plan, recipe and output SHA256, original admin/config and UI-05 MachineController backups and file metadata. Files are replaced atomically one at a time; this is not a cross-file atomic live deployment. Failed writes trigger restoration; if interrupted or restoration fails, keep the journal and inspect --status before --rollback. Drifted files or corrupt backups refuse recovery rather than overwrite external edits. A successful rollback restores original bytes/mode/ownership and removes managed generated files; empty directories may remain. A repeated apply is refused until rollback. A missing journal means unmanaged, not confirmed RC1: use the original RC1 image for older overlays. Do not copy backups to public paths or delete the journal to bypass checks. Runtime UAT rollback remains the image/feature-switch procedure above.

## UI-05 count acceptance

The RC2-gated native `server/machine/fetch` response keeps `servers_count`. Count configured inventory, including draft and disabled nodes. Ordinary/legacy direct nodes use `v2_server.machine_id`. Managed Snell nodes use the non-retired Machine scope binding; a stale or duplicate direct binding cannot add a second count. A retired managed node is excluded, even if a stale direct binding exists. Standalone nodes are excluded unless they have a valid direct association under the ordinary/legacy rule. No migration or writes, and no change to `server/machine/nodes` or node dispatch. Disabling any RC2 gate restores native counting. CI checks the locked controller, the SQL with SQLite-backed PHP shims, and the native React rendering with mocked APIs; real Laravel/MySQL/MariaDB and UAT validation remain separate acceptance gates. Verify the actual MachineController input fingerprint before building; if it differs, stop rather than bypass the lock.

## UI-06 and UI-11 acceptance

The native add form (n3t) defaults to ordinary Machine creation; it does not send snell_enabled unless explicitly selected. The Snell-only list fixes the option on. Existing servers are enabled via the R4 capability endpoint and their SID is unchanged. The native Machine must be active. Native and Snell installation commands remain distinct; the approved installer, pinned revisions and origin checks are reused. One-time Snell credentials are shown in memory, after the native token dialog if present, and cleared on close or tab visibility loss. Save the credential before leaving the page. Disable Snell admission only after confirmation; it may stop Snell node service, but does not delete the Machine, ordinary nodes or settlement records. The native React list is reused; its dedicated view filters by snell_enabled and projects catalog Snell counts, independent heartbeat and fresh load. Missing or inconsistent catalog fails visibly; no native-load fallback. Native details use native data and the existing Snell detail card. Old server UI DOM is hidden for legacy controller compatibility. No database migration or new backend routes. Browser CI uses synthetic mutations only; UAT acceptance still required.

## UI-07 and UI-10 acceptance

The native v5t dialog keeps ordinary protocols on the original qL path. Only explicit Snell selection loads managed Machine scopes and uses product create/edit/metadata/transport endpoints; V4 and cross-protocol conversion are rejected. The dedicated node view reuses X5t/Q5t/HGt/Z5t layout but reads only bounded `/snell/product/index` pages under a separate query key. A failed Snell read is visible and never falls back to `/server/manage/getNodes`. Machine, group, state and search filters are local to the Snell view. Publication is read-only, absent runtime users display `—`, and traffic uses decimal strings/BigInt for cumulative, display-baseline and lifetime-cap values. Native selection, batch actions, sorting and B5t mutations are not mounted for Snell; 007 replaces the read-only action placeholder. Historical standalone rows remain visible without fabricated Machine ownership. Old node UI DOM is hidden and inert for controller compatibility. No backend route, schema, billing or runtime change is introduced by 005/006. Exact-commit CI and real UAT remain required.

## UI-08 managed Snell node actions acceptance

007 replaces only the Snell row-action placeholder; ordinary native Z5t/B5t/qL behavior remains unchanged. Details are read-only and show node/scope/revision, Machine or historical-independent ownership, V5/V6 plus mode, lifecycle state, publication intent, runtime and cumulative/current/limit traffic without secrets. A managed Machine draft opens the existing 005 form and uses the exact `/snell/product/edit` bridge; enabled/stopped nodes expose only name/tag metadata editing. Retired and `native_machine_id=null` rows remain read-only.

Copy opens a separate dialog and reloads the bounded Machine/Scope directory, accepting only an active native Machine with enabled Snell admission. It sends source identity, target scope, name/host/port and `relocate_draft=false`; credentials, traffic, and publication state are never copied and the result must be a new draft with validated source identity. `/state` permits enable only from draft/stopped, stop only from enabled, and retire only from draft/stopped after an explicit confirmation; retire does not chain a stop, hard-delete, publish, or remove billing/audit evidence. `/usage/reset` is display-only, requires exact identity plus `expected_sequence`, and must return `display_only=true` with sequence+1; wording states native cumulative/billing data is not cleared. The dedicated bridge allowlist is `/copy`, `/state`, `/metadata`, and `/usage/reset`; native `/server/manage` writes are forbidden. Local contract, registry/transaction, locked-build syntax, and real Chromium checks must pass before exact-commit CI and UAT.

## UI-09 entry and page consistency acceptance

The active RC2 route exposes one sidebar entry named `Snell 扩展` directly after route management. The legacy `Snell 扩展部署` launcher is removed from the RC2 view; retained server/node controller DOM is hidden and inert and cannot become a second operator entry. The server and node tabs mount the native React variants, and no planned-007 placeholder remains once 007 is a required build dependency. A Machine-detail jump to `tab=nodes&machine=<SID>` states that the node list is filtered to that SID while the server tab still represents all Snell-enabled Machines. The legacy launcher remains only in the feature-disabled RC1 rollback path.
