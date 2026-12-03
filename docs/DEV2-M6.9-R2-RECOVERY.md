# M6.9-R2 Recovery — R2.1 durable pending receipt replay

**Stage:** R2.1 implementation candidate  
**Branch:** `feature/snell-m69-r2-recovery`  
**Node candidate:** `c2797bc48a05297062676979321e51ad0ecda0a1`  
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

R2.1 is not complete until the Node CI and the real Laravel/MariaDB recovery test pass on the exact pinned candidate. No production tag, public listener or production rollout is authorized.
