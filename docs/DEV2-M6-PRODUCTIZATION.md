# M6 productization — first increment
M5.3-R frozen by exact SHAs and verified CI. Original branches and core unchanged.
 
## M6.1 / M6.3 / M6.4
Opt-in XSE_NATIVE_PRODUCT_ADMIN=false by default. Admin APIs under the original authenticated /api/v2/{admin-prefix}/snell/product:
- GET index (bounded keyset pagination, no keys or token hashes; last snapshot time is not listener readiness)
- POST create (use original /snell/native/scope/create with kind=node first, keep disabled)
- POST edit (scope_id/node_id/revision plus name, group_ids, rate, version, mode; unused drafts only)
- POST state (scope_id/node_id/revision/action enable|stop|retire).
 
Activation requires native-compatible profile, explicit synthetic allowlist, billing and isolation gates. Never enable ordinary v2_server.show or enabled and never attach ordinary machine_id. Existing preview/strict nodes cannot be adopted. Native groups remain authoritative; no separate user database. Stop blocks new snapshots, retains scope for settlement of already-issued grants. Retirement is a permanent tombstone with endpoint and historical evidence retained, not deletion or guaranteed drain proof. Activated nodes cannot edit rate/version/groups in place in this increment; planned safe config lifecycle later. Stale revision rejected. Generic preview enable route cannot bypass managed lifecycle. 
Migration 000017 adds extension-only managed lifecycle fields; destructive down blocked if records exist.
 
## M6.2 / M6.5
Independent Node candidate b014f41; Linux loopback executable uses durable M5.3-R runner. No public bind or machine supervisor yet. Native admin frontend is a pinned xboard-admin-dist submodule; do not overwrite minified distribution or existing custom templates. Actual native React form, machine mode, safe external listener and production subscriptions remain separate acceptance gates.
 
All code is development preview. CI candidate, no deployment.

## Real product fixture
Initial panel matrix 46839912026 passed all six jobs. Node b014f41 built the new binary, but its new test compilation failed (missing strconv import; run 46839586891); Node 7dc0cf3 fixes it and adds a real pinned-Laravel test. The CI now creates a scoped node via actual admin routes, validates malformed drafts and stale revisions, edits group linkage, enables compatible billing, starts the independent binary, transmits real Snell TCP bytes, stops admission, drains/settles on SIGTERM, retires, and retries an actual captured report. Independent PHP verifies native user and node counters, group linkage, grants and preserved receipt. Both Redis variants run the same test. Pending CI; no frontend, public listener, or live deployment claim.

## M6.5 first increment — native Machine binding
The existing native Machine record is authoritative for host grouping and admission; create a machine using the normal Xboard admin, then create a scope with kind=machine and native_machine_id. Exactly one independent hashed extension token per native Machine; existing ordinary Machine token is not copied or reused. Legacy unbound preview scopes cannot be adopted into product mode. Add up to 16 managed nodes; each draft has an independent lifecycle, PSK and accounting binding. Port collision checks cover sibling listeners even with different DNS names and ordinary native Machine nodes already registered; retired endpoints remain reserved until the Machine supervisor confirms closure. An original Machine disable/delete blocks new snapshots and removes admission inventory, while already-issued settlement and duplicate receipts remain available. Never set v2_server.machine_id for Snell in this increment: the ordinary dispatcher remains untouched. Native Machine UI does not yet list these extension bindings; the product API does. CI exercises actual admin routes, two managed nodes, duplicate-port rejection, separate credentials, lifecycle, and receipt replay after native disable/delete. No public listener, supervisor, ordinary port-change transaction integration or live deployment; runtime OS bind remains the final port collision authority. Candidate until both Redis-mode HTTP jobs pass.

## M6.5 supervisor contract
Machine inventory includes native_machine_id for bound scopes; the executable must match both scope and original Machine identity. Generic preview activation is blocked even for an empty bound scope. The node supervisor candidate 450a3ac implements loopback child discovery, per-node durable state, parallel shutdown and a persistent unclean-exit recovery marker. Real two-node wire tests use a TLS mock; panel CI exercises native Machine HTTP lifecycle separately. Production ingress remains closed.

## M6.3 additive native admin shell integration
The pinned upstream admin submodule ef5f43d contains compiled assets only (no verified React source). Do not reverse-engineer or overwrite the minified bundle. A feature-gated dialog is mounted next to the original React root in admin.blade.php, using the existing native admin and audit middleware, bounded product resource catalogs and lifecycle APIs. No separate user store/login service or credential persistence. The operator explicitly supplies an existing native admin bearer (kept in window memory; cleared on close); one-time scope token is displayed only on creation, with explicit copy/clear. Uses native group selection, existing Machine selection, scope creation, draft edit and enable/stop/retire. UI does not claim listener readiness. This is additive shell integration, not a native React route or automatic reuse of its private auth store; full React integration requires licensed compatible source. Unit contract, anchor rollback and real HTTP API tests added; browser interaction acceptance still required.

## M6.7 restricted private ingress and native subscription preview
Explicit flags XSE_NATIVE_PRODUCT_INGRESS and XSE_NATIVE_PRODUCT_SUBSCRIPTION default false. Only a new managed single-node draft with an exact RFC1918 IPv4 endpoint can request ingress; no DNS/wildcard/public address. Node 46150cf implements an exact private source and single disposable local TCP echo destination, not general Internet forwarding. The snapshot must request the exact approved local address. Applied readiness is tied to the offered nonce and the actual admitted user grant subset, expires after 25 seconds, and clears on empty report/stop/retire. Admin publish is an additional opt-in and requires fresh readiness. Existing native subscription is unchanged unless snell=1&snell_preview=1&flag=surge or meta is explicitly requested by an eligible synthetic user; current grant, native group, user quota/expiry/ban and scope are checked. Managed output contains only independent PSK, no derivation key, no UDP/reuse, and Cache-Control no-store. Feature-gated UI includes private ingress draft and test publication controls. Native Laravel HTTP tests exercise subscription formats and state transitions using a synthetic readiness report; separate Node wire tests exercise actual private bind and restricted routes. Neither is a cross-host public reachability or real Surge device claim. Do not enable on live production.

## M6.6-R CLI native statistics
The scope-authenticated `/server/snell/native/billing/summary` route returns up to 16 explicitly bound managed Snell node monthly aggregates from the existing native statistics table, with the panel timezone and exact period bounds. It neither creates grants nor modifies receipts, and cannot query other scopes or individual users. Stopped/retired nodes retain statistics while their scope remains valid. The local CLI checkpoint and pending bytes are distinct from panel statistics; neither is a complete lifetime reconciliation. The real Laravel Machine test checks native totals, invalid selectors, unrelated credentials and retained totals after duplicate receipt replay.

## M6.6-R compiled CLI acceptance gate
Node revision 1907822007da6a65b8df771ff0a99894a9287bd3 adds the compiled Go CLI, private config/binding, local state and panel statistics diagnostics, service controls, paired local upgrade/rollback and dual-architecture packaging. The actual Laravel product workflow now builds both binaries and exercises the CLI against real admission and accounting; previous panel runtime candidate remains distinct from this workflow-only pin. Version lock keeps compiled CLI evidence separate from the legacy shell bundle. All new candidate status fields remain pending until exact CI/artifact evidence is observed.

## M6.6-R final acceptance work
The corrected Laravel month validation at c103e1d passed the fixed-revision panel build, database matrix and both real Laravel Redis HTTP jobs (46850208575, 46850208617, 46850208480). Node 1907822 passed 46849756875. Both real ZIPs (15588293777 amd64 and 15589335328 arm64) were independently downloaded and passed the actual release gate's SHA256, file list, per-file checksums and ELF checks; wrong architecture and a legacy Shell ZIP were rejected. This evidence is retained in cli_previous_verified, not authorization for the new candidate.
Node 20b346a30ffaaa0640cc1acead6d796904a96264 adds exact pinned Shell candidate migration, strict read-only compatible-state preflight, private legacy binary/unit backup, guarded new unit/helper and disposable real systemd migration tests for both modes with an active native sentinel. The actual Laravel workflow is re-pinned to this revision. Final candidate remains closed until new migration/Node CI, panel fixed-revision CI and exact archive verification pass. Native ARM64 host and live deployment remain M6.9 UAT work.

## M6.9-R1 Machine capacity and API budget
The panel's shared `NativeProductMachine::MAX_NODES` is 16 and is now used by both managed node creation and inventory validation. An inventory that exceeds this bound fails closed rather than silently truncating. At the enforced Node Machine profile (15-second snapshot/inventory refresh, 5-second accounting cadence), the per-source settle endpoint is raised from 120 to 480/min to support up to 16 children (nominal maximum 192/min plus headroom). Other control endpoints remain at 120/min. A reverse proxy or API gateway must not impose a lower effective limit. Real 16-child Laravel supervisor acceptance is added to the Node HTTP job; no production setting is enabled.

## M6.9-R1: real 16-node Machine supervisor acceptance
The Node candidate 0c4916301432ce34a3a368034a74e367fbf09ef6 enforces a Machine runtime profile of 15-second inventory/snapshot refresh and 5-second accounting sampling, with 250 ms child-start staggering. This bounds the nominal 16-node settlement rate at 192/minute. The Panel shared Machine node ceiling is 16; the settlement route is raised to 480/minute while snapshot/inventory remain at 120/minute. The real Laravel HTTP job now builds the executable and runs TestM6RealLaravelMachineSupervisor16Nodes: create a real native Machine and managed Machine scope, create/activate 16 distinct Snell nodes, reject the 17th, start 16 child processes, execute 8 rounds of real Snell wire payload, wait for each per-node receipt, verify native monthly counters, stop/re-add one child, disable/re-enable the native Machine, verify all listeners are revoked/restored, and gracefully stop with each accounting ledger retained. It also fails on any HTTP 429. This remains a CI fixture; production readiness is false.

The fixed-revision M6.9-R1 Laravel workflow is pinned to Node 7fe6c31a0ad785f5691f5b21a4734c1f8601be18. It now runs the 16-child actual process supervisor test in addition to the existing single-node product lifecycle test. No R1 acceptance field is set to true until the fixed Node and Panel workflows complete and the real HTTP job logs prove all 16 independent settlement and Machine lifecycle assertions.

R1 HTTP test selector correction: the actual Machine process test is named TestM6RealLaravelMachineSupervisor16Nodes. The fixed script selector is `^TestM6RealLaravel(ManagedNode|MachineSupervisor16Nodes)$`; previous run 46894246100 exercised only the single-node test and is not evidence for 16-child acceptance. The Panel workflow is re-pinned to Node 1465e5ce0e70c7d24a8fb5b5179493ba8dc367dc so the next real Laravel run executes both tests.

R1 fixture correction: the native Machine create/disable/re-enable endpoints are administrator routes under /api/v2/xse-ci-admin, not the scope-authenticated control route. The real Machine test now uses the admin prefix for those lifecycle operations and retains the separate Machine scope token for inventory/snapshot/settlement. Candidate Node a9210061fa6b14b0ada40a3f112ce2ebd487e826 is pinned for the next two-Redis Laravel run; previous run 46895107339 failed at the initial Machine create route and is not acceptance evidence.

The Machine test now waits for successful HTTP 200 settlement acknowledgements for each node and each traffic round before reading monthly native totals. This prevents request-arrival from being mistaken for a completed receipt. Panel workflow is pinned to Node 67a1e101951511674d72adb98684cf97365267bf.

M6.9-R1 Machine capacity is a live-slot ceiling, not a lifetime node-creation ceiling. Creation counts only non-retired managed bindings. A retired node remains a durable billing/history tombstone but releases its Machine slot; the native Machine HTTP fixture retires two nodes and successfully provisions a replacement while preserving the retired node's receipt/statistics.

M6.9-R1 also fixes Machine slot lifecycle: the 16-slot cap counts non-retired bindings, so retirement releases a slot while preserving the tombstone, grants and historical statistics. The native Machine HTTP fixture now retires two bindings, creates a replacement in the released capacity, and verifies old node statistics remain available after Machine deletion.

The child-snapshot capture test now validates the scope ID through a value initialized before the concurrent response observer; this fixes a Go compile-time closure reference error. Node pin: ea3bf9f49f0bd3eb7bc8e5aadca93da43120531b. The previous 4cdaa CI run is rejected as compile-failed and is not acceptance evidence.

## M6.9 test matrix decision (2026-12-03)
All subsequent M6.9 CI and UAT runs use one supported target: MariaDB 10.7.3 plus the Redis 8.10.3 embedded in the pinned Xboard image, Unix socket only (TCP port disabled). Redis 6.2.17 is removed from the active M6.9 HTTP workflow and is not a required or optional acceptance target. Historical earlier Redis 6.2.17 results remain historical evidence only; they do not drive current release acceptance.

R1 diagnostic rerun: Node a7559740615c84363dee0bef6f4fa4a3030c678a adds bounded, redacted child stderr and per-node runtime/checkpoint evidence to the real Machine test. The fixed Laravel HTTP workflow (MariaDB 10.7.3 + Redis 8.10.3 Unix socket only) is pinned to this exact Node commit. Previous failure is not accepted as R1 evidence; rerun must prove all 16 listeners and receipts.

R1 compile fix: Node acf68c1220d23790e58bbb28aed0dbc5374f0f27 corrects the malformed Go string escape in the bounded child diagnostic. The HTTP workflow is pinned to this exact commit and remains MariaDB 10.7.3 + Redis 8.10.3 Unix socket only.

Redis policy: all remaining M6.9 Redis-backed CI/UAT is pinned exclusively to Xboard embedded Redis 8.10.3 over Unix socket, paired with MariaDB 10.7.3 in real Laravel HTTP UAT. No active workflow should provision Redis 6.2.17. Historical logs are not acceptance evidence.

R1 follow-up: Node 5d836f65ce7beb685c240ab4207382798a8fb5c1 replaces the concurrently-written bytes.Buffer in the real Machine integration test with a mutex-protected writer, eliminating the Go race detector finding. It also records bounded 429 response headers/body (without credentials) so the inventory throttle can be diagnosed from the next real MariaDB 10.7.3 + Redis 8.10.3 HTTP run. At that point R1 remained open pending the final single-target rerun; the final CI evidence and closeout are recorded below.

## M6.9 native API rate limiting
Scope-authenticated native API routes no longer use shared IP-keyed `throttle:120,1` middleware. After bearer authentication and scope lookup, Redis-backed limits use `scope_id + operation`: inventory 120/min, billing summary 120/min, snapshot 240/min, ingress-ready 240/min, devices 120/min, report 240/min, settle 480/min, settlement reconciliation 120/min, quota handoff 240/min, drain targets 240/min and drain ACK 480/min. This prevents one Machine behind a NAT, or high-volume snapshot/settlement calls, consuming another operation's inventory allowance. Invalid credentials do not consume authenticated scope buckets. HTTP 429 retains Retry-After. M6.9 uses only MariaDB 10.7.3 + Redis 8.10.3 Unix Socket.

Rate-limit regression test: a second disposable Machine exhausts its own inventory bucket at 120 requests/minute, receives 429 with Retry-After on request 121, can still obtain a snapshot from its independent snapshot bucket, and does not consume the first Machine scope's inventory allowance. The test uses the real Laravel route and Redis 8.10.3 Unix socket.

### M6.9 R1 product fixture assertion correction
The Machine E2E deletes the native Machine after retiring its Snell nodes. A subsequent snapshot for an already-retired binding is intentionally HTTP 404 because the binding is no longer enabled; it is not HTTP 409. The test now asserts 404, preserving the non-disclosing admission behavior. The separate `verify-product` PHP fixture now prints only non-secret lifecycle evidence (binding count, revision, activation/retirement timestamps, enabled and billing flags) when its strict expected revision-5 invariant fails, so any remaining discrepancy can be diagnosed without weakening the invariant. This was the pre-closeout state; the final single-target run and its exact evidence are recorded in the closeout section below.

The `verify-product` fixture now selects the uniquely named single-node test binding and counts only product-managed nodes in that binding's scope. The real Laravel job intentionally runs the single-node and 16-node Machine Go tests against the same MariaDB database; a global `product_managed` count of exactly one was therefore invalid (the Machine test adds 16 more). The scope-local count remains exactly one and all revision, activation, retirement, enabled and billing assertions remain strict.


## M6.9-R1 final CI closeout — 2026-12-03

**Decision: R1 CI acceptance is complete.** This is not live-host or production acceptance; `production_ready` remains false.

### Exact source pins

- Panel runtime candidate: `0355d67433a5a4e5dce81532932a7858f16dc160` (Machine slot lifecycle and scope/operation Redis rate limiting).
- Panel validation revision: `1f0c70d6b161b75e1946b3aa2b50635c9539a2d3`.
- Node candidate: `0f1499f41dad8f34538fba850f24bf38d5078bbb`.
- sing-box core: `7c011db9784758099c8ad24f2d728a2b11fc7088`.
- Upstream Xboard: `e68fec50ef48d86f7666c5ff5e758f2a6e9fa313`.

### Exact CI evidence

| Gate | Run | Result |
|---|---|---|
| Node control-plane / native regression | [46987674353](https://github.com/vcdog/Xboard-Node/actions/runs/46987674353) | Success |
| Extension unit, static checks and Linux builds | [46994860394](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860394) | Success |
| Panel contract, pinned Xboard/Redis and SQL billing matrix | [46994860488](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860488) | Success |
| Real Laravel HTTP UAT | [46994860378](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860378) | Success |

The Laravel HTTP job is [143871389243](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860378/job/143871389243). It ran against MariaDB 10.7.3 and the pinned Xboard image's Redis 8.10.3 over Unix socket only. Redis 6.2.17 is no longer an M6.9 acceptance target.

### Verified Machine evidence

The raw job log explicitly records:

- `TestM6RealLaravelManagedNode` — PASS.
- `TestM6RealLaravelMachineSupervisor16Nodes` — PASS in 95.83 seconds.
- 16 real child processes started; the 17th managed node was rejected.
- 128 successful settlement acknowledgements across 8 rounds (16 nodes × 8 rounds).
- Independent per-node monthly counters verified (32 upload and 32 download per node for the fixture traffic).
- No HTTP 429 on any observed native API route.
- One child stopped and re-admitted without disturbing sibling nodes.
- Native Machine disable revoked all child listeners; re-enable restored the eligible set.
- Graceful SIGTERM shutdown removed the unclean recovery marker and retained each node's traffic state.

The same HTTP run also passed the real product fixture for retired-slot replacement, retained receipt replay and historical monthly statistics. The rate-limit regression separately exhausted one Machine's inventory bucket at 120/min, received HTTP 429 on request 121, and proved that the snapshot bucket and another Machine scope remained isolated.

### Final enforced limits

- Machine capacity: 16 non-retired managed child nodes.
- Inventory refresh: 15 seconds.
- Traffic sampling / settlement cadence: 5 seconds.
- Child start stagger: 250 ms.
- Scope + operation Redis limits: inventory 120/min, billing summary 120/min, snapshot 240/min, ingress-ready 240/min, devices 120/min, report 240/min, settle 480/min, settlement reconciliation 120/min, quota handoff 240/min, drain targets 240/min, drain ACK 480/min.
- Nominal full-Machine settlement workload: 16 × (60 / 5) = 192 reports/minute. The CI fixture directly acknowledged 128 reports over eight rounds and verified zero 429; 192/min is the nominal cadence-derived workload, not a separately measured 60-second throughput figure. The configured settle limit of 480/min provides 2.5× nominal headroom.

### R1 exit decision

There are no remaining R1 CI blockers. R1 is closed as a **CI-accepted isolated UAT candidate**. Do not create a production tag, publish public ingress, enable production subscriptions or deploy to paying users from this evidence alone.

Remaining work is outside the R1 CI gate: native ARM64 host execution, isolated live-host/systemd UAT, external reverse-proxy/WAF and firewall verification, real client acceptance, rollback rehearsal, and M6.9-R2 through R6.


## M6.9-R2.1 — durable Machine receipt replay

R2 is developed on the separate `feature/snell-m69-r2-recovery` branch. It does not modify the R1 acceptance commit or R1 version pins. R2.1 is now CI-accepted on the exact source pins and run IDs recorded in `dev2/versions.lock.json`.

R2.1 adds `xbctl-snell recovery replay` for unclean Machine shutdowns. The command runs only after systemd is stopped/failed and the Machine recovery marker is verified. It serializes with `.machine.lock`, validates every child config against the parent Machine, and replays only already-fsynced pending reports through the existing immutable Report ID and Receipt contract. It never calls `Begin`, creates a replacement report, starts listeners, clears the Machine marker or claims to recover bytes that were not checkpointed.

The hidden Node command `machine-recover-drain` is restricted to the dedicated service account. A failed replay leaves the original pending report and checkpoint intact. A successful replay clears only verified pending reports; the Machine remains blocked pending R2.2–R2.6 reconciliation. Node CI, Panel build, the Panel database matrix and the real Laravel lost-ACK replay all passed on 2026-12-03.

See [DEV2-M6.9-R2-RECOVERY.md](DEV2-M6.9-R2-RECOVERY.md) for the operator runbook and R2 acceptance boundaries. Exact R2 source pins and CI evidence are tracked separately under `m6.m69.r2` in `dev2/versions.lock.json`.


## M6.9-R2.2 — durable accounting capture watermark

R2.2 now persists a durable capture watermark in every `traffic-state.json` checkpoint, including samples with zero traffic. The watermark contains the Linux kernel boot ID, `CLOCK_BOOTTIME` nanoseconds, a wall-clock display timestamp, a generation-local sequence and a wall-clock regression flag.

When recovering on the same kernel boot, the CLI can measure elapsed time since the last durable capture using the monotonic boot clock. This is a conservative upper bound on the uncheckpointed traffic window because it includes time after the service stopped; it is not a byte estimate. After a host reboot, the boot ID changes and the previous-boot window is explicitly reported as unknown. No code infers zero bytes or fabricates usage.

The Machine recovery marker remains in force. R2.2 does not clear it, automatically restart listeners or settle estimated bytes. R2.2 is CI-accepted on the exact pinned candidate. Node CI 47028532871, Panel build 47028590858, Panel control/SQL matrix 47028590761 and real Laravel HTTP UAT 47028590763 all passed. The real Laravel recovery test replayed the exact immutable Report ID as a duplicate, retained one native debit and kept the Machine recovery marker.


## M6.9-R2.3 — multi-child recovery preflight barrier

R2.3 adds a two-phase Machine recovery barrier. Phase one validates every child config against the parent Machine and acquires every child accounting writer lock before any network request. It also validates every child checkpoint. The historical child-ledger count is bounded at 256 so recovery cannot exhaust file descriptors.

Phase two replays each child's existing pending reports while all child locks remain held. A network failure may leave a partial replay, but no listener starts and the Machine marker remains. Earlier verified receipts stay cleared; unresolved reports keep their original immutable IDs and are safe to retry.

New tests cover: a later child with a mismatched scope causes zero network requests; all child locks remain held while an earlier child is replayed; and a lost ACK on a later child can be retried without double debit. R2.3 CI acceptance is pending.


## M6.9-R2.3 — multi-child recovery barrier (CI accepted)

R2.3 is CI-accepted on the exact Node and Panel pins in `dev2/versions.lock.json`. Node CI 47030507522, Panel build 47030557292, Panel control/SQL matrix 47030557282 and real Laravel HTTP UAT 47030557230 all passed.

The new tests prove that a later invalid child causes zero network requests, all child accounting locks remain held during replay, and partial replay after a committed-but-lost ACK can be retried without duplicate debit. The real Laravel Machine lost-ACK test also passed with the two-phase recovery barrier. R2.4 now focuses on reconciling durable local checkpoints, pending reports, accepted receipt aggregates and native monthly server counters.


## M6.9-R2.4 — native billing reconciliation (CI accepted)

The read-only audit endpoint and CLI are CI-accepted on Node `1b0a85aa453187eda32394b83dbb9a4068bd4c22` and Panel `628a5a528f031264c14696f07b2f1b7c6b62cdfe`. All four source-pinned workflows passed, including the 14-case SQL audit suite on each of MariaDB 10.7.3, MySQL 5.7.44 and MySQL 8.0, and real Laravel lost-ACK reconciliation before/after replay. See [R2 recovery evidence](DEV2-M6.9-R2-RECOVERY.md#13-r24-ci-acceptance-evidence--2026-12-03). R2.5 and R2.6 remain open; the bounded audit requires large-volume validation before production. No auto-repair, recovery-marker clearing, production tag or rollout.

### Retired Machine listener reuse

Only machine-run advertises `listener_probe=1` on authenticated inventory. The panel returns at most 64 retired listener challenges. After reconciling the admitted children the supervisor checks IPv4 and IPv6 TCP listeners and UDP bindings, then checks again before its next inventory request. A live, desired or quarantined child, unreadable socket table or occupied port prevents acknowledgement. Older nodes and the inspection CLI leave reservations intact.

The panel verifies the Machine, scope generation, retirement, revision, endpoint and short-lived challenge while holding the scope lock. It releases only unpublished, disabled retired bindings. The unique endpoint_hash becomes a 64-character released: marker derived from the original endpoint and immutable retirement identity. The original host, port, counters, billing grants, receipts and settlement identities remain available. A replacement receives a separate node ID and ordinary endpoint hash. A stale stop acknowledgement cannot release its port.

After upgrading the panel first and then the Snell supervisor, already retired ports are examined automatically. Allow two successful inventory polls. Check for live listeners, quarantine or missing access to Linux socket tables if a port remains reserved. Do not remove historical bindings. A rollback to a panel without this feature restores conservative reservation checks, so check for reused ports before rolling back.
