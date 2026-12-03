# M6.9-R2.5.1 — cross-scope quota recovery evidence

**Status:** CI accepted — 2026-12-03  
**Branch:** `feature/snell-m69-r2-recovery`  
**Source commit:** `cd386b8b3ca3fcf4938ffac08118b1d2d6115f6c`  
**Production readiness:** false

## Scope

R2.5.1 extends the admin-only quota recovery inspection. It adds no admission, restart, release, handoff or reset action.

- Verify scoped reservation identity against its immutable native grant and verify pending reset participants against the user generation.
- Reject missing, inconsistent, negative or overflowing persisted balances.
- With an explicit user filter, inspect native spent/quota and aggregate open weighted reservations across **all scopes and generations**, including conflicts. The aggregate is independent of the page cursor.
- Bound the per-user scan to 10,000 open reservations. An over-budget scan fails closed; no partial aggregate is presented as available quota.
- Report an arithmetic unallocated bound only as evidence. It is never authorization to allocate, release, or resume a Machine.
- Missing users and overcommitted users return no unallocated bound. The inspection is read-only.

## CI acceptance evidence

All three workflows completed successfully against the exact source commit `cd386b8b3ca3fcf4938ffac08118b1d2d6115f6c`.

| Gate | Run | Result |
|---|---:|---|
| Validate and build | [47057145696](https://github.com/vcdog/xboard-snell-extension/actions/runs/47057145696) | Success |
| Panel control plane and database matrix | [47057145620](https://github.com/vcdog/xboard-snell-extension/actions/runs/47057145620) | Success |
| Real Laravel HTTP UAT | [47057145589](https://github.com/vcdog/xboard-snell-extension/actions/runs/47057145589) | Success |

The panel matrix includes MariaDB 10.7.3, MySQL 8.0, MySQL 5.7.44 and Redis 8.10.3 Unix Socket. The Laravel HTTP job completed the real routes, two-scope reset barrier, two-node Snell quota data plane, VLESS/Snell shared quota and native lifecycle acceptance, as well as the independent Snell executable/product entry checks.

**R2.5.1 is accepted and evidence-locked.**

## Safety boundary

This acceptance does not authorize production use, release of uncertain reservations, automatic crash-loss estimation, or automatic recovery of a dirty node. R2.5.2 onward, native ARM64 host verification and isolated live-host UAT remain open. No production Tag or rollout is authorized.
