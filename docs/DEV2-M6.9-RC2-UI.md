# RC2 UI-01..04 candidate

## Machine status and Snell installation update

The RC2 backend overlay now includes 12 files. The earlier UI-only release notes below describe older builds. The overlay installs migration `2026_12_14_000030_add_xse_machine_token.php` as a source file. Applying it to a database is a separate rollout step. No agent upgrade is required.

* Both Snell tables use the scope heartbeat with a 60-second threshold. The native server inventory combines it with the original 300-second Machine status for active hosts. A disabled component cannot make a host online. Each component keeps its own timestamp. Counts describe configured nodes independently of availability.
* Current load and chart follow the online component. When both are online the newer sample wins, with native preferred on ties. A missing reading stays unknown. If Snell inventory cannot be read, native rows remain visible with a warning.
* The admin drawer requests the credential only on demand via `POST /snell/product/machine/credential` with the Machine and Scope IDs. Keep the panel encryption key protected separately from database backups. The encrypted copy allows recovery by an administrator, while authentication continues to use the hash. Neither inventory, status nor history returns the secret. Clipboard contents remain outside the panel's control.
* After migration, authenticated Machine inventory requests populate missing encrypted copies and repair invalid ones. For a never-used scope with no node history and no copy, an explicit confirmation allows replacement of the initial credential. A deployed scope with a lost credential requires the existing maintenance procedure. Revealing a credential never rotates it. A rollback of the migration removes only the encrypted copies, preserving authentication and heartbeat records.

Base extension 79ebc0734cc2d321493775f4748be9cb5460e31a; native Xboard e68fec50ef48d86f7666c5ff5e758f2a6e9fa313; admin ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7. Actual 6.52 MB bundle blob 5330d58c30fd553a57624eef6992bd2bbaa9f828 inspected. Vlt registers node-management children; ect/tct/ict render native sidebar; B3t is the Machine page; A3t is native Machine detail. Native HSL tokens reused.

Generate separate content-addressed entry via exact fingerprint and anchor checks. Native route /server/snell under authenticated server route. Preserve original React assets, manifest, forms, tables, backend APIs, schema, billing and node runtime. Read-only A3t card opens extension with validated Machine ID. Five tabs reuse RC1 forms/lifecycle; monitor uses fresh telemetry, billing reads monthly native aggregates and first 100 pending records, maintenance shows pinned installer and status. User monthly aggregate includes all protocols. Zero pending is not proof of balance. Full evidence drill-down and maintenance mutations remain future gates. UI-06/11 extend the native creation form and reuse the native server list. UI-07/10 reuse the native node form and table shell while routing managed Snell reads/writes through separate bounded product APIs. UI-05 adds an opt-in read-only count to the existing MachineController.fetch response; it does not change the native runtime inventory.

## UAT
Do not deploy before exact-commit CI and UAT approval. Build from existing RC1 image (not upstream), preserve custom protocol/template mounts. From repository root:

    docker build -f deploy/xboard-test/Dockerfile.rc2-ui -t local/xboard-test-snell-uat:m6.9-uat-r5-rc2-ui1 --build-arg XSE_UI_REVISION="$(git rev-parse HEAD)" .

Append compose.rc2-ui.yaml after compose.snell.yaml in existing UAT project. Set XSE_RC2_UI=true only in UAT; defaults false. APP_DEBUG=false and RC1 product/machine gates required. Clear Laravel config/view caches and recreate only UAT panel according to existing procedure. No migration or Node upgrade. Keep RC1 image and DB/Redis volumes/ports/env/candidate revisions.

Rollback: set XSE_RC2_UI=false and recreate UAT panel, or omit the extra override and restore original RC1 image. Clear config/view cache. No migrate:rollback.

## P05.2 — offline candidate build (not live deployment)

The candidate workflow [.github/workflows/rc2-uat-candidate.yml](../.github/workflows/rc2-uat-candidate.yml) checks the two successful runs for the exact source in [rc2-candidate.lock.json](../deploy/xboard-test/rc2-candidate.lock.json), reconstructs RC1 from the pinned application files and resolved upstream image digest, applies the full 13-patch overlay, checks labels and all seven output file hashes, saves and reloads the lock-selected linux/amd64 or linux/arm64 Docker archive, and uploads an architecture-qualified unpublished Actions artifact. ARM64 uses QEMU only for the isolated cross-build; actual runtime acceptance remains a separate native-host gate. No services start, no secrets or UAT host files enter the build, no registry or Release is updated. The artifact contains the image archive, SHA256SUMS.txt, lock, overlay journal, candidate-evidence.json and candidate-specific Compose override (feature gate defaults false).

The hosted build uses a reconstructed RC1, not the operator's existing local RC1. The actual UAT image ID/labels, app files, architecture, DB schema/account, Redis, native subscriptions and bind-mounted custom templates must still be checked on the real host. Do not replace or shadow existing custom mounts. If the host architecture differs from the lock or the actual RC1 identity differs from the reconstructed RC1, stop and build the same locked overlay offline on the verified actual base; do not relabel a mismatched base. Keep the current RC1 image intact.

After a successful workflow, obtain the artifact from its exact Actions run and unpack it in a separate UAT staging directory. Verify `sha256sum -c SHA256SUMS.txt`, check candidate-evidence.json against the lock and source CI, then load the archive named for the locked platform (the current ARM64 lock emits `xboard-test-rc2-linux-arm64.tar.gz`) only after actual host preflight and operator approval. Loading the image does not start it. Compare loaded image ID/labels with evidence. For later P05.3, use the actual UAT base Compose plus existing compose.snell.yaml then compose.rc2-candidate.yaml; verify the merged project and mount identity before recreating only the UAT panel. No migration, Node upgrade, DB/Redis replacement, production change or public release. Retain original RC1 and prior Compose for rollback. Actual UAT and production readiness remain false.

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


## P05.3.1 — RC2 actual-host read-only preflight

Use the exact [candidate artifact](https://github.com/vcdog/xboard-snell-extension/actions/runs/48269936967/artifacts/16267491900), not the earlier 6b1edc9 artifact. Download it on an authorized machine and transfer to a private UAT staging directory. Before extraction verify the ZIP SHA256 against the GitHub artifact metadata:

    printf '%s  %s\n' ea4fcf7667b5ef4e5d1ec26cf3ab72a7edac86e33e75c0186ddf403d070fdbe7 rc2-xboard-test-offline-candidate.zip | sha256sum -c -
    mkdir -m 700 rc2-502466e
    unzip -q rc2-xboard-test-offline-candidate.zip -d rc2-502466e

From the repository checkout containing this tool and the accepted lock (not the earlier application-source checkout), run with the actual test-only container/project/schema/account and existing UAT directory, for example:

    python3 scripts/uat-rc2-preflight.py \
      --artifact-dir /path/to/rc2-502466e \
      --build-revision 2b1e03424b97df7731b1d42f257ff164bdeb0435 --run-id 48269936967 \
      --directory /acdata/dba_tools/Xboard/Xboard_test \
      --project xboard_test --schema xboard_test --username xboard_test \
      --container xboard_test-xboard-1

This reads the candidate files, Docker container/image metadata, RC1 before fingerprints, isolated MariaDB grants/config, and Redis INFO only. It does not load the image, modify containers, apply migrations or write DB records. Output excludes env values and DB credentials. All existing mount destinations must be manually reviewed and preserved; an outside-directory bind or managed-path overlap refuses. If actual RC1 image ID differs from the reconstructed image, stop and use the documented actual-base locked-overlay build path after verification; never bypass by changing evidence. Even a PASS requires separate merged Compose comparison, backup, rollback preparation and operator approval before load/recreate. Do not send raw env, compose config, docker inspect or credentials in support output. Keep production untouched.

## P05.3.2 — ARM64 Xboard-test deployment evidence

The ARM64 lock/tooling commit `59fcb29a0dce710a9a2ecf8107fcf7b02ac8e7bb` passed Validate #48309772982, native UI #48309772963 and offline candidate #48309773196. Artifact 16285744114 is architecture-qualified; its ZIP digest is `sha256:e406995e01cd13233205f89f5e99c1f6fc4702c7ad66630f4750825117201ce2`. The downloaded ZIP, the five-file internal checksum manifest, provenance, source `502466e` and `linux/arm64` lock all verified.

The actual UAT RC1 image ID differed from the reconstructed runner RC1, while its labels, architecture, environment gates, all journal-before fingerprints, MariaDB/Redis isolation and mounts passed. The preflight therefore refused direct deployment as designed. A native ARM64 overlay was built from the exact `502466e` archive on the verified actual RC1; its recipe and all seven output fingerprints matched the artifact journal. Only `xboard_test-xboard-1` was recreated with the candidate override after base/snells/subscription-compat Compose review. No migration, Node upgrade or DB/Redis replacement occurred; original RC1, volumes and read-only compatibility mounts remain available for rollback.

Read-only browser acceptance confirmed one sidebar entry after route management, no legacy launcher, two Snell-enabled Machines and six nodes with the P04.7 publication switches, protocol badges, resource status and native action dropdown. No console error was observed. Real write-path acceptance remains unexecuted, so the lock intentionally remains `live_uat_verified=false` and `production_ready=false`. The existing host mapping of 18076 to a loopback-only Workerman WebSocket is a separate deployment-hygiene review item and is not an HTTP health endpoint.

## P05.3.3 — P04.7.8 native column alignment test deployment

On 2026-12-10 the approved UI source `708f2460b7ff9671e26e426c57402ef40864a600` passed [Validate #48442026751](https://github.com/vcdog/xboard-snell-extension/actions/runs/48442026751) and [native UI #48442026801](https://github.com/vcdog/xboard-snell-extension/actions/runs/48442026801). Lock commit `283ad2114652b3af64a5914788e96c6febe2c6ef` passed Validate #48442467522, native UI #48442467670 and [ARM64 candidate #48442467487](https://github.com/vcdog/xboard-snell-extension/actions/runs/48442467487). Artifact 16351323709 has ZIP digest `e682af451502cd9e83b56c9c9603cc0f8eb005dd5a05b0ffb18bcdbf0f8fa827`; its complete ZIP, archive and metadata were verified on the operator host. Only metadata with pinned SHA256 and the exact source archive were transferred for the native actual-base rebuild; the runner image archive was not loaded on the UAT host.

The current RC2 image/journal, retained real RC1 `b72d96aab457119a7aab25f5ab5036b14ff25d2217c3c4eafb695dee3f9e67e9`, all existing mounts, isolated DB account/schema and Redis were checked before rebuilding. Source archive/tree checks precede the build, which uses a verified local tag for that RC1 ID and `--network=none`; a bare `sha256:<image-id>` is not a valid BuildKit `FROM` reference. The host image `df4b47c32d76a405db4d3b2e399ad5ff8756b33d4af334197938c487dc0ae6a7` matches the runner recipe, all thirteen patches and all seven output hashes. Only the `xboard` service in project `xboard_test` was recreated with `--no-deps --no-build`.

The pinned upstream entrypoint automatically calls `xboard:update`, whose command invokes migrations and plugin/theme updates. A test-only, read-only startup guard therefore checks entrypoint SHA256 `d2c1bf447563f185bd8c673f21c3e497a5f7b5793e0d529eb7c25f845db23635` and removes only that inspected auto-update block, retaining the rest of initialization and the original supervisor command. It also clears config/view caches. Guard SHA256 is `dafcb98a0b0ac74740eb08f4e6c618e9a8fab28e8849f8ac587863a220c99d94`. The new guard mount is the only addition to the original nine mounts; the existing environment, ports and bind-mounted compatibility file hashes are unchanged. The original `.env` is unchanged.

Private material lives under `/acdata/dba_tools/Xboard/Xboard_test/.xse-uat-staging/arm64-283ad21/`: `backup/` contains the verified gzip test-schema dump, Compose/env copies and private inspect/config snapshots; `host-image-evidence.json`, `deploy-plan.json`, `deployment-executed.json` and `health-evidence.json` record the rollout. No secret or database dump is committed. Health checks confirmed HTTP 200, public admin bundle `index-xse-rc2-a41a9657094a3819.js`, all seven live file hashes, Redis PONG, unchanged migration ledger, preserved original mounts and zero startup fatal errors. Production, Node/Core and the DB/Redis deployment were not changed. Authenticated visual acceptance and real node write-path UAT were not executed; both readiness flags remain false.

Rollback materials retain both previous RC2 `77fa351...` and RC1 images. The staged `rollout.py rollback` first rechecks original input/old-image fingerprints, then restores the previous RC2 candidate with the startup guard retained, avoiding automatic migrations during recovery. Before using it, inspect the saved plan and inputs; afterward independently confirm image `77fa351...`, HTTP 200 with the old `165436c8...` bundle, original ports/mounts, Redis, migration ledger and logs. No live rollback rehearsal was performed. Do not run migrations, `down -v`, or production Compose commands.


## P04.8 — Native node action completion (2026-12-10)

The primary menu now follows native order: 编辑 / 复制 / 重置流量 / separator / 删除. Details and enable/stop follow as additional controls. Read-only/historical nodes keep disabled entries with reasons; inventory errors disable mutations. The native node dialog handles all managed edits. Unused drafts can change endpoint with revision, endpoint fingerprint and port reservation checks. Used endpoint, Machine, protocol, group and code are immutable; rate/time/limit changes use the existing scope-wide maintenance drain, real Node ACK, audit and finish/cancel flow. Metadata uses its dedicated endpoint; partial success forces a refresh.

Ordinary STLS copy runs in one transaction, retains only public configuration and generates independent inner/outer credentials. New drafts start at revision 1 and transport generation 1; a transport conflict rolls back the entire copy. STLS draft relocation remains explicitly rejected.

`/usage/reset` with `kind=traffic` starts a new admission-cap/statistics period over monotonic settled counters. The existing reset audit row is referenced by an internal whitelisted protocol setting. No schema migration is required. Old requests without `kind` remain display-only and cannot reopen a capped node. Corrupt/missing or regressed baselines stop admission. Delayed reports enter the period in which settlement occurs; user billing, cumulative counters and receipt replay are preserved.

`/state` with `action=delete` atomically stops admission, clears publication and records the existing retirement tombstone. Default lists hide deleted records; selecting 已删除 reveals history. No Server, grant, receipt, user ledger or endpoint reservation is removed, so existing late reports remain settleable. Ports stay reserved under the existing retirement policy.

Packaging adds a separate nine-file, fingerprinted backend delta with its own journal, rollback and source revision, then applies the existing 13 UI patches/seven-file UI journal. Candidate construction reconstructs RC1 from the pinned old panel source, and separately verifies both output sets. Exact-source Validate, native UI and backend Laravel HTTP CI must pass before the ARM64 candidate is accepted. Production, Node/Core versions, DB schema and deployment gates remain unchanged. CI/deployment evidence will be recorded after validation; this section does not claim UAT acceptance.

本地验证：39 项前端测试、19 项 patch registry、9 项 UI transaction、9 项 backend overlay、6 项候选预检、Go test/vet 及实际固定 bundle 的 Chromium 完整流程通过（含四项操作、历史筛选、深色/移动端和 RC1 fallback）。PHP CLI 本机不可用，PHP lint、真实 Laravel/MariaDB/Redis 和源安装检查等待 exact-source CI。


## P05.4 — P04.8 native node actions ARM64 test deployment

2026-12-10：应用源码 `41fcf63ebfff1ea11ca73506d9c08f11733cba79` 已通过同一提交的 [Validate #48481984190](https://github.com/vcdog/xboard-snell-extension/actions/runs/48481984190)、[native UI #48481984183](https://github.com/vcdog/xboard-snell-extension/actions/runs/48481984183)、[backend Laravel HTTP #48481984359](https://github.com/vcdog/xboard-snell-extension/actions/runs/48481984359)。候选锁提交 `3b9caedf42c0eb07435c09f808a9e6f00614ef52` 的三项 CI 也通过，[ARM64 offline candidate #48482266361](https://github.com/vcdog/xboard-snell-extension/actions/runs/48482266361) 构建、导出、重新加载及输出校验 success。

- 候选：`local/xboard-test-snell-uat:m6.9-uat-r5-rc2-actions1-41fcf63`。Artifact `16371530934`，完整 ZIP SHA256 `cef60378c6046f7c67b247ea54a5060ea6489399af55b56ed158089943f98676` 已在本地核验，包含完整镜像归档摘要与 ARM64 元数据。
- 主机沿用实际保留的 RC1 `b72d96aa...` 原生构建；UI recipe `7f3272af438b1236452589351f0e5b222ebcc98d110a6796d268d09342fa24c5`、backend recipe `c46cb24d0d0000704d40dce0e4c70cc66956ccee6ad10545d7aadb29fbcd80d0` 和全部 16 个输出 SHA 与 CI 产物一致，新类 autoload 检查通过。主机没有加载 runner 的镜像归档。
- 实际运行 image ID：`sha256:40cffb3bfa37642d0912c6b2a19332026e516b9100b7553736a0d4afbe9f2360`。公网和主机内部 HTTP 均 200，新 bundle 为 `index-xse-rc2-9737997aa6ee5a31.js`。Redis PONG，迁移账本不变，启动 fatal/SQLSTATE 日志 0。
- 仅重建 `xboard_test` 的 `xboard` 服务。原 9 个挂载、端口、env 与订阅兼容文件摘要保持；启动保护继续只读挂载并归档到新 staging，跳过 entrypoint 自动 `xboard:update`，不运行迁移。Node/Core、DB/Redis 部署和生产环境保持原样。
- 测试 DB、env、Compose 私有备份及所有阶段记录保留在 `/acdata/dba_tools/Xboard/Xboard_test/.xse-uat-staging/arm64-actions-3b9caed/`。`preflight`、`backup`、`build`、`deploy`、`health` 均 exit 0；原 RC2 `df4b47c3...` 及 RC1 镜像保留。SSH 中断后的构建和部署通过服务器后台任务完成，阶段记录确认后才续跑。

已完成自动化浏览器模拟 API 回归、真实 Laravel/MariaDB/Redis CI 和部署健康检查；未对真实节点执行编辑、复制、重置或删除写操作 UAT。`live_uat_verified=false`、`production_ready=false` 保持。

测试服务回滚到上一批 UI 版本（不恢复数据库、不运行迁移）：

```sh
cd /acdata/dba_tools/Xboard/Xboard_test
XSE_RC2_UI=true docker compose -p xboard_test \
  -f compose.yaml -f compose.snell.yaml -f compose.subscription-compat.yaml \
  -f .xse-uat-staging/arm64-283ad21/artifact/compose.rc2-candidate.yaml \
  -f .xse-uat-staging/arm64-283ad21/compose.ui-only-startup.yaml \
  up -d --no-deps --no-build xboard
```
