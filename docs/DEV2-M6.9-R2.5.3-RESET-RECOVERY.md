# M6.9-R2.5.3 — durable reset-drain proof recovery

**Status:** Node CI and real Laravel HTTP CI accepted — 2026-12-03  
**Branch:** `feature/snell-m69-r2-recovery`  
**Node test candidate:** `1ea1b17aee4995c0eba902c263e31b2a8df129f0`  
**Node CI:** [47072683070](https://github.com/vcdog/Xboard-Node/actions/runs/47072683070) — Success
**Panel build / matrix / real Laravel HTTP:** [47073383981](https://github.com/vcdog/xboard-snell-extension/actions/runs/47073383981) / [47073383819](https://github.com/vcdog/xboard-snell-extension/actions/runs/47073383819) / [47073383888](https://github.com/vcdog/xboard-snell-extension/actions/runs/47073383888) — all Success  
**Panel runtime baseline:** `cd386b8b3ca3fcf4938ffac08118b1d2d6115f6c`  
**Production readiness:** false

## Problem and scope

A reset participant may have completed its local drain and fsynced the final proof, but its process can stop before the panel ACK succeeds. The proof must survive a clean process stop and restart. The restarted process must finish its quota-owner handoff, keep the old grant blocked, and use the durable proof to acknowledge the same pending reset. It must not recreate an old counter slot or admit the old grant while the barrier remains pending.

## Implementation and acceptance

The runtime already persists `Blocked` and `DrainProofs` in the accounting checkpoint. R2.5.3 adds a real two-node Laravel regression to exercise the process boundary:

1. Start two real Snell nodes against the real Laravel quota/reset APIs.
2. Initiate a native user reset and withhold the second node's drain ACK before panel commit.
3. Stop the second node cleanly after the ACK attempt. Verify the checkpoint has `quota_clean=true` and contains the same user in both `blocked_grants` and `drain_proofs`.
4. Restart the second node using the same accounting directory.
5. Complete the new quota-instance handoff. Verify the old grant is still absent from the runtime snapshot and the durable proof completes the pending ACK.
6. Complete the reset only after both participants are acknowledged; verify the new generation is admitted on both nodes and the unaffected user remains online.

This test does not claim recovery of uncheckpointed bytes after an unclean shutdown. Dirty-restart uncertainty remains fail-closed and is covered by the R2.6 fault matrix.

## Remaining acceptance

- Node native regression and the one-command installer systemd test: passed.
- Panel build, MariaDB 10.7.3 / MySQL 5.7.44 / MySQL 8.0 matrix and real Laravel HTTP execution with this Node pin: passed.
- The real two-node Laravel test passed the clean-stop / restart path: the second participant retained its durable blocked-grant reset proof, completed the pending ACK after restart, and the reset admitted the new quota generation only after both participants acknowledged.
- No production tag, release, public listener or production rollout is authorized.
