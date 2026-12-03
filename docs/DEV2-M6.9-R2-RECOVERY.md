# M6.9-R2 Recovery — R2.1 durable pending receipt replay

**Stage:** R2.2 CI-accepted isolated UAT candidate  
**Branch:** `feature/snell-m69-r2-recovery`  
**Node candidate:** `a888be493ee0962346c4e8d4d8331c441752d8c9`  
**Base:** R1 CI-accepted candidate; R1 remains unchanged  
**Production readiness:** false

## 1. Scope

R2.1 adds a controlled recovery-only operation for already persisted, fsynced pending settlement reports after an unclean Machine Supervisor exit.

It does not attempt to recover traffic bytes that were never captured into `traffic-state.json`. That crash window is the separate R2.2 work item.

## 2. Operator entry point

Run as root on the isolated UAT host:

```bash
xbctl-snell recovery status
systemctl stop xboard-node-snell.service
xbctl-snell recovery replay
xbctl-snell recovery status
```

The replay command is accepted only when:

- The installed service is Machine mode.
- systemd reports the service stopped/failed with no MainPID.
- The durable Machine recovery marker is present and valid.
- The Machine lock is available.
- Every discovered child state directory is private and valid.
- Each child `machine-child.json` matches the parent Machine's scope, panel URL, token path, CA path, refresh and sample profile.
- Each child accounting writer can be exclusively opened.

The hidden `xboard-node-snell machine-recover-drain` subcommand is service-account-only. The public CLI invokes it through `runuser`; it is not an alternative service start command.

## 3. Replay semantics

For each validated child ledger, R2.1:

1. Opens the existing `traffic-state.json` and pending outbox without calling `Begin`.
2. Sends the exact existing pending report, including its original Report ID, rows and grant bindings.
3. Verifies the returned Receipt using the existing node ID, Report ID, digest, status and charged contract.
4. Removes a pending report only after that exact Receipt is verified and the state file is durably updated.
5. Re-reads the checkpoint and requires zero remaining pending reports for that child.

If the panel committed a report but the response was lost, replay receives the panel's duplicate receipt. The panel must not debit the same Report ID twice.

If a node replay fails, its original pending report and checkpoint remain intact. Earlier nodes may already have drained; rerunning the command is safe because those receipts are immutable and idempotent.

## 4. Deliberate safety boundary

R2.1 never:

- Starts a Snell listener or re-admits a child.
- Calls `AccountingReporter.Begin` or resets a generation baseline.
- Creates a replacement Report ID.
- Deletes a pending report without a matching verified Receipt.
- Changes quota owner or invents a quota handoff.
- Clears `.machine-recovery-required`.
- Treats uncheckpointed bytes as zero or as recovered.

After a successful replay, the Machine recovery marker remains and the Machine service remains blocked. `recovery check` is expected to continue reporting that recovery is required. Do not manually delete the marker or start the service; R2.2–R2.5 must establish the remaining traffic and panel reconciliation evidence first.

## 5. R2.1 automated tests

- Local TLS lost-ACK test: the panel commits a receipt but returns HTTP 503; recovery replays the same Report ID, receives a duplicate receipt, preserves the original checkpoint totals, and leaves the Machine marker in place.
- Marker/lock test: replay refuses without an unclean marker and refuses when another recovery process owns the Machine lock.
- Binding test: replay refuses a child config whose scope differs from the parent Machine.
- Real Laravel/MariaDB test: `TestM6RealLaravelMachineRecoveryReplay` simulates a lost HTTP response after the actual Laravel transaction commits, then verifies the duplicate response and native monthly totals.

## 6. R2 remaining batches

| Batch | Work |
|---|---|
| R2.2 | Persisted evidence for the uncheckpointed sampling/crash window; do not infer zero |
| R2.3 | Multi-child recovery barrier, partial failures and restart ordering |
| R2.4 | Reconcile per-node checkpoints, pending receipts and native monthly counters |
| R2.5 | Quota reservation/instance handoff and reset/drain recovery invariants |
| R2.6 | Fault injection: SIGKILL, host reboot, network loss, MariaDB/Redis outage, disk-full and retry |

## 7. R2.1 CI acceptance evidence — 2026-12-03

| Gate | Run | Result |
|---|---|---|
| Node control-plane and native regression | [47015975050](https://github.com/vcdog/Xboard-Node/actions/runs/47015975050) | Success |
| Extension unit tests and Linux builds | [47016026098](https://github.com/vcdog/xboard-snell-extension/actions/runs/47016026098) | Success |
| Panel contract, pinned Xboard/Redis and SQL billing matrix | [47016026057](https://github.com/vcdog/xboard-snell-extension/actions/runs/47016026057) | Success |
| Real Laravel/MariaDB/Redis HTTP UAT | [47016026060](https://github.com/vcdog/xboard-snell-extension/actions/runs/47016026060) | Success |

The real Laravel job is [143945614621](https://github.com/vcdog/xboard-snell-extension/actions/runs/47016026060/job/143945614621). Its raw log records:

```text
--- PASS: TestM6RealLaravelMachineSupervisor16Nodes (96.92s)
PASS real Laravel lost-ACK replay keeps immutable report identity,
one native debit and the Machine recovery marker
--- PASS: TestM6RealLaravelMachineRecoveryReplay (0.53s)
```

The test committed the first receipt in real Laravel, deliberately replaced its HTTP 200 response with 503, then replayed the same immutable Report ID. Laravel returned the duplicate receipt. Native monthly totals were exactly 7 upload / 13 download, pending reports reached zero, and the Machine recovery marker remained. The Node native-regression run also passed all three local recovery tests: durable replay, marker/lock enforcement and mismatched child binding rejection.

**R2.1 is CI-accepted.** R2.2–R2.6 and isolated live-host UAT remain open. No production tag, public listener, public subscription or production rollout is authorized.


## 8. R2.2 durable capture watermark

Each sample now persists a watermark even when there is no traffic delta:

- Linux kernel boot ID.
- `CLOCK_BOOTTIME` nanoseconds, comparable across process death only within the same boot.
- Wall-clock timestamp for operator display.
- Generation-local capture sequence.
- Wall-clock regression flag.

Same-boot recovery reports elapsed time since the last durable checkpoint. This is a conservative upper bound that includes service-down time, not an estimate of bytes. If the host rebooted, the boot ID differs and the previous-boot crash window is reported as unknown. Legacy checkpoints without a watermark are reported as unknown rather than silently treated as zero.

The existing Machine recovery marker still blocks automatic restart. R2.2 only adds evidence; it does not synthesize a traffic debit or clear the marker. It also refuses to start a reporter from a legacy checkpoint without a watermark or from a checkpoint belonging to a previous kernel boot. Preservation-only legacy binary migration may copy such a checkpoint without modifying it, but the new CLI continues to block recovery check/start/enable until the uncheckpointed window has been reviewed; pending reports, active writers and invalid state still block migration itself.


## 9. R2.2 CI acceptance evidence — 2026-12-03

| Gate | Run | Result |
|---|---|---|
| Node control-contract + native regression | [47028532871](https://github.com/vcdog/Xboard-Node/actions/runs/47028532871) | Success |
| Extension build | [47028590858](https://github.com/vcdog/xboard-snell-extension/actions/runs/47028590858) | Success |
| Panel contract, Redis socket and SQL matrix | [47028590761](https://github.com/vcdog/xboard-snell-extension/actions/runs/47028590761) | Success |
| Real Laravel/MariaDB/Redis HTTP UAT | [47028590763](https://github.com/vcdog/xboard-snell-extension/actions/runs/47028590763) | Success |

The Node regression log confirms the new watermark tests passed:

- `TestM69CaptureWatermarkAdvancesOnZeroDeltaSamples`
- `TestM69CaptureWatermarkDetectsWallClockRegression`
- `TestM69BeginRefusesLegacyAndPreviousBootCheckpoints`
- `TestUnknownWatermarkAllowsPreservationMigrationButBlocksRuntime`

The real Laravel job [143987571547](https://github.com/vcdog/xboard-snell-extension/actions/runs/47028590763/job/143987571547) confirms:

```text
--- PASS: TestM6RealLaravelMachineSupervisor16Nodes (96.90s)
PASS real Laravel lost-ACK replay keeps immutable report identity,
one native debit and the Machine recovery marker
--- PASS: TestM6RealLaravelMachineRecoveryReplay (0.53s)
```

Legacy migration now has a deliberately split contract: it may preserve and move an old checkpoint without changing its bytes while leaving the service stopped; the new runtime's recovery check/start/enable remain blocked until the unbounded window is reviewed. Pending reports, active writers, invalid state and recovery markers still block migration itself.

**R2.2 is CI-accepted.** R2.3 begins with an all-child preflight barrier. R2.4–R2.6, ARM64 host verification and isolated live UAT remain open. No production tag or rollout is authorized.


## 10. R2.3 multi-child recovery preflight barrier

R2.3 changes recovery from per-child validate-and-drain to a two-phase barrier:

1. Validate every child config and immutable parent binding before any network request.
2. Acquire every child `.accounting.lock` and validate every checkpoint.
3. Only after all children pass preflight, replay pending reports while all locks remain held.
4. Keep the Machine marker and service stopped after both full and partial replay.

The recovery scan is bounded to 256 historical child ledgers to prevent unbounded file-descriptor use. If the panel becomes unavailable after earlier children have drained, the later child retains its original pending Report ID. A retry drains only unresolved reports; it cannot debit an earlier child twice.

R2.3 automated tests cover later-child mismatch with zero network calls, lock ownership across all children during replay, and partial replay followed by idempotent retry. **R2.3 is CI-accepted** on 2026-12-03.


## 11. R2.3 CI acceptance evidence — 2026-12-03

| Gate | Run | Result |
|---|---|---|
| Node control-contract + native regression | [47030507522](https://github.com/vcdog/Xboard-Node/actions/runs/47030507522) | Success |
| Extension build | [47030557292](https://github.com/vcdog/xboard-snell-extension/actions/runs/47030557292) | Success |
| Panel contract, Redis socket and SQL matrix | [47030557282](https://github.com/vcdog/xboard-snell-extension/actions/runs/47030557282) | Success |
| Real Laravel/MariaDB/Redis HTTP UAT | [47030557230](https://github.com/vcdog/xboard-snell-extension/actions/runs/47030557230) | Success |

The Node native-regression log confirms:

- `TestMachineRecoveryPreflightsEveryChildBeforeAnyNetworkReplay`
- `TestMachineRecoveryHoldsAllChildLocksDuringReplay`
- `TestMachineRecoveryPartialReplayCanRetryWithoutDuplicateDebit`

The real Laravel job [143994072153](https://github.com/vcdog/xboard-snell-extension/actions/runs/47030557230/job/143994072153) confirms:

```text
--- PASS: TestM6RealLaravelMachineSupervisor16Nodes (96.08s)
PASS real Laravel lost-ACK replay keeps immutable report identity,
one native debit and the Machine recovery marker
--- PASS: TestM6RealLaravelMachineRecoveryReplay (0.39s)
```

R2.3 is CI-accepted. R2.4–R2.6, ARM64 and isolated live-host UAT remain open. No production tag or rollout is authorized.

## 12. R2.4 native billing reconciliation (CI accepted)

`POST /api/v2/server/snell/native/billing/reconcile` accepts up to 16 scoped managed nodes, an optional native calendar month and up to 128 pending report identities. It uses a separate 30/minute scope rate limit, the existing scope transaction, and no billing writes. Audit compares post-filter unweighted receipt bytes plus approved historical/adjusted bytes with native daily node statistics. Waivers and observational reports do not debit. Mixed isolated receipts count only charged rows; verified archives retain original identity. Raw pending identity is looked up independently of month. Invalid evidence, unavailable archive, or scan budget exhaustion is incomplete, never a certified zero. Counts and amounts in incomplete responses describe only verified evidence. The scan budget is shared per request (10,000 evidence records/32 MiB); narrow the node selection if necessary. Local generation counters are not lifetime monthly totals. Balanced is arithmetic agreement of available validated evidence, not proof of no uncheckpointed usage or permission to clear the Machine marker. No user quota reconciliation or automatic repair; R2.5 remains separate.

Node candidate: `1b0a85aa453187eda32394b83dbb9a4068bd4c22`. Panel SQL matrix and real Laravel tests have passed on the exact source revisions recorded below.

Additional R2.4 regression coverage: a resolved isolated receipt must retain the complete disposition index, including zero-byte waivers; mixed receipts count only committed healthy rows; historical decisions count in the reviewed accounting month. Real Laravel lost-ACK acceptance checks the audit before replay (pending checkpoint unchanged) and after replay (one committed receipt and unchanged totals).

## 13. R2.4 CI acceptance evidence — 2026-12-03

Exact tested sources:

- Node: `1b0a85aa453187eda32394b83dbb9a4068bd4c22`
- Panel: `628a5a528f031264c14696f07b2f1b7c6b62cdfe`
- Core: `7c011db9784758099c8ad24f2d728a2b11fc7088`
- Xboard upstream: `e68fec50ef48d86f7666c5ff5e758f2a6e9fa313`

| Gate | Run | Result |
|---|---|---|
| Node control-contract + native regression | [47054605277](https://github.com/vcdog/Xboard-Node/actions/runs/47054605277) | Success |
| Extension build | [47054787426](https://github.com/vcdog/xboard-snell-extension/actions/runs/47054787426) | Success |
| Panel contract, Redis socket and SQL matrix | [47054787381](https://github.com/vcdog/xboard-snell-extension/actions/runs/47054787381) | Success |
| Real Laravel/MariaDB/Redis HTTP UAT | [47054787451](https://github.com/vcdog/xboard-snell-extension/actions/runs/47054787451) | Success |

The SQL matrix (MariaDB 10.7.3, MySQL 5.7.44 and MySQL 8.0) passed all 14 new R2.4 assertions per engine. Coverage includes transformed and reviewed traffic, pending identity, mismatch, corrupt/missing archive, partial isolation, archived mixed receipts, fixed historical review, waiver and missing waiver evidence. Node control-contract rejects inconsistent scope, month, period, delta and pending response. The real Laravel job [144075336903](https://github.com/vcdog/xboard-snell-extension/actions/runs/47054787451/job/144075336903) logged:

```text
--- PASS: TestM6RealLaravelManagedNode (1.14s)
--- PASS: TestM6RealLaravelMachineSupervisor16Nodes (95.68s)
PASS R2.4 real Laravel lost ACK audit is read-only and remains balanced after replay
--- PASS: TestM6RealLaravelMachineRecoveryReplay (0.44s)
PASS R2.4 real scoped audit matches native counters and lost ACK receipt
PASS R2.4 real missing receipt is incomplete
PASS R2.4 real receipt identity conflict
PASS R2.4 real audit never changes native counters
```

R2.4.1–R2.4.5 are CI-accepted on these exact source pins. This is a bounded audit, not a crash-loss estimator, repair action or quota reconciliation. The scan budget (10,000 evidence records/32 MiB per request) can produce an incomplete result on large ledgers. Pagination and volume/performance acceptance are required before production. R2.5, R2.6, native ARM64 host verification and isolated live UAT remain open. Production readiness remains false. This evidence-only commit does not modify runtime source and does not authorize a production tag or rollout.
