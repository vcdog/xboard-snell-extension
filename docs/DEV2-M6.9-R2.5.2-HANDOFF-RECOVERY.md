# M6.9-R2.5.2 — crash-safe quota instance handoff

**Status:** CI accepted — 2026-12-03  
**Branch:** `feature/snell-m69-r2-recovery`  
**Node candidate:** `68d51fb638d0a1520400a9cbfefaf61a234aabfd`  
**Panel candidate:** `cd386b8b3ca3fcf4938ffac08118b1d2d6115f6c`  
**Evidence lock commit:** `742dee78ec9cee95d8ee8d7604fbefdb67059ec2`  
**Production readiness:** false

## Problem closed

A clean checkpoint could previously be consumed into a new in-memory owner before the panel handoff ACK was known. If Laravel committed the handoff but the HTTP response was lost, a subsequent process did not have the old/new owner pair and exact proofs needed to safely replay the idempotent operation.

## Implementation

- Persist a versioned handoff intent in the same fsynced accounting checkpoint as the new owner ID.
- Freeze the exact sorted grant/user/raw-used proof set and a SHA-256 digest before the first HTTP request.
- Enforce the panel's 2,000-proof request limit before marking a shutdown checkpoint clean.
- On restart with an unacknowledged intent, preserve the exact target owner and replay the same proof set; do not generate another owner.
- After a successful panel response, persist `accepted=true` before enabling quota admission.
- If the accepted ACK is durable but the process later exits without a clean final checkpoint, refuse Begin with `ErrQuotaRecoveryRequired`. Do not rotate the owner or infer that the uncertain traffic window was empty.
- While handoff is pending, block capture, grant admission, isolation mutation and reset-drain proof/ACK operations.

## CI acceptance evidence

All gates completed successfully against the extension evidence-lock commit `742dee78ec9cee95d8ee8d7604fbefdb67059ec2`, with the HTTP workflow explicitly pinned to Node candidate `68d51fb638d0a1520400a9cbfefaf61a234aabfd`.

| Gate | Run | Result |
|---|---:|---|
| Node control contract + native regression | [47060692832](https://github.com/vcdog/Xboard-Node/actions/runs/47060692832) | Success |
| Validate and build | [47061329202](https://github.com/vcdog/xboard-snell-extension/actions/runs/47061329202) | Success |
| Panel control plane and SQL matrix | [47061329204](https://github.com/vcdog/xboard-snell-extension/actions/runs/47061329204) | Success |
| Real Laravel HTTP UAT | [47061329397](https://github.com/vcdog/xboard-snell-extension/actions/runs/47061329397) | Success |

The SQL matrix passed MariaDB 10.7.3, MySQL 5.7.44, MySQL 8.0 and Redis 8.10.3 Unix Socket.

The real Laravel HTTP UAT passed the two-node Snell TCP/UDP quota data plane. Its reverse proxy allowed the actual Laravel handoff transaction to commit, then deliberately returned HTTP 503 for the first three successful responses. The Node process exited with its unacknowledged intent persisted. A new process replayed the same owner and proof set; Laravel returned the idempotent duplicate ACK and Node persisted `accepted=true`. The downstream quota verification also passed.

**R2.5.2 is CI-accepted and evidence-locked.**

## Safety boundary

No production Tag, Release or rollout is authorized. R2.5.3–R2.5.6, native ARM64 host verification and isolated live-host UAT remain open.
