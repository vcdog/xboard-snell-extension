# M6.9-R1 Machine Supervisor — CI acceptance closeout

**Status:** CI acceptance complete; isolated live UAT remains open; production readiness is false.  
**Closeout date:** 2026-12-03.

## 1. Exact source pins

| Component | Exact revision |
|---|---|
| Upstream Xboard | `e68fec50ef48d86f7666c5ff5e758f2a6e9fa313` |
| Panel runtime candidate | `0355d67433a5a4e5dce81532932a7858f16dc160` |
| Panel validation revision | `1f0c70d6b161b75e1946b3aa2b50635c9539a2d3` |
| Node candidate | `5d836f65ce7beb685c240ab4207382798a8fb5c1` |
| sing-box core | `7c011db9784758099c8ad24f2d728a2b11fc7088` |

The panel runtime revision contains the Machine live-slot lifecycle and scope/operation rate limiter. The later panel validation revision includes the final fixture and test corrections.

## 2. Fixed Machine profile

| Parameter | Enforced value |
|---|---:|
| Maximum non-retired managed child nodes | 16 |
| Inventory refresh | 15 seconds |
| Snapshot refresh | 15 seconds |
| Per-node traffic sample / settlement cadence | 5 seconds |
| Child process start stagger | 250 ms |
| Native settle API limit | 480 requests/minute per authenticated scope |

Native API rate limits are Redis-backed and keyed by `scope_id + operation`, not shared source IP. Current limits are:

| Operation | Limit |
|---|---:|
| Inventory | 120/min |
| Billing summary | 120/min |
| Snapshot | 240/min |
| Ingress readiness | 240/min |
| Devices | 120/min |
| Report | 240/min |
| Settle | 480/min |
| Settlement reconciliation | 120/min |
| Quota handoff | 240/min |
| Drain targets | 240/min |
| Drain ACK | 480/min |

At full utilization, 16 children sampling every 5 seconds produce a nominal 192 settlement reports/minute. The 480/min settle limit gives 2.5× headroom. Reverse proxy, WAF and upstream gateways must not impose a lower effective limit.

## 3. CI runs and evidence

| Gate | Run | Result |
|---|---|---|
| Node control-plane / native regression | [46987674353](https://github.com/vcdog/Xboard-Node/actions/runs/46987674353) | Success |
| Extension unit tests, static checks and Linux builds | [46994860394](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860394) | Success |
| Panel contract, pinned Xboard/Redis and SQL billing matrix | [46994860488](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860488) | Success |
| Real Laravel HTTP UAT | [46994860378](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860378) | Success |

The real Laravel job is [143871389243](https://github.com/vcdog/xboard-snell-extension/actions/runs/46994860378/job/143871389243). It uses MariaDB 10.7.3 and the Redis 8.10.3 embedded in the pinned Xboard image over Unix socket only. Redis 6.2.17 is excluded from the active M6.9 test matrix.

### Real 16-child Machine Supervisor result

The raw job log explicitly records:

```text
PASS real Laravel Machine scope, 16 child processes, 17th-node refusal,
128 settlement requests, per-node successful settlement acknowledgements,
independent monthly counters, node remove/re-add, Machine disable/re-enable
and graceful state-preserving shutdown

--- PASS: TestM6RealLaravelMachineSupervisor16Nodes (95.83s)
```

Verified assertions:

- 16 independent child processes and 16 real Snell V6 listeners.
- The 17th managed node is rejected.
- 128 successful settlement acknowledgements across 8 rounds (16 × 8).
- Each node's native monthly counters match the fixture traffic: 32 upload and 32 download.
- The test fails if any observed native API response is HTTP 429; none occurred.
- One child can be stopped and re-admitted without disrupting siblings.
- Disabling the native Machine revokes all child listeners; re-enabling restores the eligible set.
- Graceful SIGTERM shutdown removes the unclean recovery marker and preserves each node's traffic state.

The same HTTP run passed the single-node managed product lifecycle test. Its PHP/Python product fixture also verified that retired nodes release Machine capacity while retaining receipt replay and historical monthly statistics.

The rate-limit regression exhausted a disposable Machine's inventory bucket at 120/min, received HTTP 429 on request 121, then successfully used its independent snapshot bucket. A second Machine scope remained unaffected.

**Load interpretation:** 192 reports/minute is the nominal workload derived from 16 nodes × one settlement per 5-second sample. The executed fixture directly proves 128 successful reports over eight rounds and zero 429; it does not claim an independently measured 60-second throughput of exactly 192.

## 4. R1 exit decision

**M6.9-R1 is closed as a CI-accepted isolated UAT candidate.** There are no remaining R1 CI blockers. The source pins and exact run/job IDs are recorded in `dev2/versions.lock.json`.

This does not authorize production deployment, a production tag, public ingress or public subscription.

## 5. Remaining live UAT gates

Run these only on a new isolated UAT environment with synthetic users, a new native Machine, a new Snell Machine scope, distinct ports and disposable credentials:

- Verify actual systemd install, start, restart, stop, upgrade and rollback on an isolated Linux amd64 host.
- Verify reverse-proxy/WAF limits meet or exceed the native scope limits above; observe 429/5xx, settlement latency and counters for at least 30 minutes.
- Repeat Machine disable/re-enable, child remove/re-add, restart recovery and per-node ledger comparison on the real host.
- Verify firewall/security-group rules and ensure no unintended public listener or general-purpose forwarding.
- Verify real Surge/Mihomo client traffic and accounting.
- Verify backup, recovery and rollback without deleting pending reports or recovery markers.
- Run the compiled ARM64 candidate on a native ARM64 host; cross-build/ELF checks are not native runtime acceptance.

Do not use production Machine IDs, tokens, Redis, databases, ports or paying users. Do not create a formal release/tag or enable automatic updates until the live UAT gates and the subsequent R2–R6 acceptance are reviewed.
