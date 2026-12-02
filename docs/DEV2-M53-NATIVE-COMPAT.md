# M5.3-R: native-compatible architecture
Development only. Preserve the prior M5.3 branches as verified strict preview baselines.

## Five layers
1. Xboard native business: users, plans, groups, orders, subscriptions and administration.
2. Snell panel adapter: protocol registration, scoped identity, PSK, native entitlement, device and notification adapter.
3. Billing: default native-compatible profile shares native tables and notification set with durable receipt settlement; optional strict profile retains reservation, fence, drain and owner handoff.
4. Independent Snell Edition: reuse native lifecycle, tracker and limits; own installation, state, credentials and release.
5. Snell protocol core: independent PSK, TCP/UDP, authorization and transport lifecycle. No ordinary protocol changes.

## R1/R9
XSE_BILLING_MODE=native_compatible is the default profile, NOT an enable switch. All preview gates remain off. Strict regression uses XSE_BILLING_MODE=strict. Compatible billing cannot allocate, consume or ACK strict reservations; strict flags are rejected. Existing evidence is mandatory, not disposable. No online profile conversion. Previously fenced nodes/users or reserved users need reviewed cold migration. Exact receipt retries remain idempotent. Existing migrations retained; no table or trigger removal. Strict profile still permits historical staged non-quota test fixtures, not a public strict product contract.

## Work order
R1/R9 mode and ledger boundaries; R2 native rate/hook/stat semantics; R3 real mixed protocol test; R4 quota events; R5/R6 scoped device adapter and real user ID mapping; R7 purchase/renew/change/reset/ban; R8 crash/reconciliation; R10 configuration/migration profiles; R11 regression. M6 product runtime/subscriptions, M7 real clients and performance/security, M8 installer/release, M9 live UAT/rollback.
All-protocol hard quota and universal atomic IP admission are deferred enhancements. Fixed-rate only at R1. Time-based rates, traffic hooks, device synchronization, mixed protocol live tests and production rollout not complete.

R3 first acceptance: actual original VLESS HTTP report endpoint dispatches original Xboard jobs (sync queue in disposable fixture); Snell scoped HTTP settlement debits the same user. Verify native daily stats, raw per-node totals, idempotent receipt, native pending quota set and both authorization views on exhaustion. This is HTTP/job integration, not yet actual VLESS data-plane client and runtime. CI pending.

R5 panel adapter: scoped POST /api/v2/server/snell/native/devices reuses the original DeviceStateService. Grant/period validation, current entitlement, canonical IPs, bounded request and response, explicit per-user cleanup. No second online-account store. Old grants may clear only their own node fields; expired state uses native TTL. Redis and SQL updates are observational, not a distributed transaction; retry by reporting current state. Native node sees updated device count using its original alivelist endpoint. Native device policy remains eventually consistent; no hard device reservation claim. Node runner adapter pending at this commit.

R2 first increment: compatible fixed rate now checks the original Server::getCurrentRate() source and retains existing exact integer hundredths/carry settlement. Active upstream traffic transformation filters (both names) or time-based rates are rejected instead of silently ignored. Plugin-aware idempotent transformation and time-rate attribution remain explicit release blockers. Ordinary native jobs remain untouched. R1 strict regression and compatible SQL matrix verified in 46830769865/46830769739. R3 native VLESS HTTP report + Snell settlement verified both Redis modes 46830954438. R5 actual DeviceStateService HTTP reuse and native alivelist verified both modes 46831205584; no new device database or Redis key namespace. Node device worker candidate de313db.

R3/R6 actual runtime candidate: pin Node b309540 and use two real loopback listeners, ordinary VLESS and Snell, one native user quota 100 at 2x. VLESS tracker emits raw 17+17, Snell raw 8+8; original native report exhausts shared quota and revokes the Snell ACL. Native IP state deduplicates 127.0.0.1/2; third distinct IP denied by Snell; shutdown cleanup preserves only the VLESS IP. Actual native service scheduler is not run, the fixture calls its original report and user endpoints using measured tracker data. Both Redis modes run the test; pending CI. Node scoped device contract + projection regression passed 46831414462.

Native VLESS blocks private destinations by default. The mixed wire fixture uses an explicit CI-only rule for its exact loopback echo address and ephemeral port, pinned at Node 6046665. Production routing is unchanged. R2 four-engine and Redis control matrix passed 46831708855. Actual mixed-wire acceptance remains pending.
