# M6.9-R2.5.2 — crash-safe quota instance handoff

**Status:** Node CI accepted; real Laravel HTTP UAT pending  
**Branch:** `feature/snell-m69-r2-recovery`  
**Node candidate:** `68d51fb638d0a1520400a9cbfefaf61a234aabfd`  
**Panel candidate:** `cd386b8b3ca3fcf4938ffac08118b1d2d6115f6c`  
**Node CI:** [47060692832](https://github.com/vcdog/Xboard-Node/actions/runs/47060692832) — Success  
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

## Tests

- Unit test simulates panel commit followed by three lost HTTP ACKs, closes the process, reopens the same checkpoint, and verifies byte-identical handoff replay with the same owner and raw-used baseline.
- Dirty restart after a persisted accepted ACK is rejected while retaining the handoff evidence.
- Real Laravel/MariaDB HTTP test now injects response loss **after** the actual Laravel transaction commits, verifies three duplicate-safe retries, then starts another Node process and confirms the exact persisted handoff is accepted. This integration test is added to the HTTP workflow and is pending its run against the newly pinned Node commit.

## Acceptance boundary

Node CI is green. Do not mark R2.5.2 fully accepted until the extension's real Laravel/MariaDB/Redis HTTP workflow and the panel database matrix pass with the pinned Node candidate. No production Tag, Release or rollout is authorized.
