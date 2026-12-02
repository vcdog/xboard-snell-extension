# M6.9-R1 Machine Supervisor UAT

## Fixed profile

- Maximum managed child nodes: 16 (Panel and Node share the same ceiling).
- Machine refresh/inventory/snapshot: 15 seconds.
- Per-node traffic checkpoint/settlement cadence: 5 seconds.
- Child start staggering: 250 ms.
- Panel settle route: 360 requests/minute per source; inventory and snapshot remain 120/minute.
- Expected nominal ceiling at full utilization: 64 snapshots/minute and 192 settle reports/minute, before retries. Reverse proxy, WAF and upstream gateways must allow at least the same budget.

Do not lower the refresh or sample values in Machine mode. Node configuration loader rejects a nonconforming Machine profile.

## CI acceptance

The fixed Node HTTP test creates a native Machine, binds a Machine scope, creates and activates 16 independent managed Snell nodes, and verifies that a 17th node is rejected. It launches the actual compiled executable in machine-run mode against the pinned Laravel/MariaDB fixture. Each child serves a real Snell V6 listener and independent billing ledger. Eight rounds of traffic exercise a sustained settlement rate above the former 120/min threshold. The test verifies per-node native monthly statistics, absence of 429s, node stop/re-admit, native Machine disable/re-enable, complete listener revocation, graceful process shutdown and retained state.

## Isolated live UAT checklist

- Use a new native Machine and new Snell Machine scope; never reuse production node IDs or credentials.
- Confirm exactly 16 or fewer enabled product-managed nodes and unique listener ports.
- Confirm Machine config is 15/5000 and systemd service runs under the dedicated account.
- Confirm the actual reverse-proxy/WAF rate limit is not lower than Panel limits.
- Observe inventory, snapshot, settlement latency and 429/5xx over at least 30 minutes.
- Stop one child and confirm only its listener stops; re-enable and confirm its own accounting state resumes.
- Disable the native Machine and confirm every child listener is revoked; re-enable and confirm only eligible nodes return.
- Restart the supervisor cleanly; compare each node's pending receipts and native monthly totals.
- Retain logs, per-node counters and panel statistics; do not clear recovery markers or pending reports.

No public ingress, production Machine, release/tag or automated update is authorized by this R1 candidate.

Acceptance note: a prior workflow run did not match the Machine test name and therefore did not execute the 16-child test. Do not mark R1 complete from that run. The corrected Node selector is pinned at 1465e5ce0e70c7d24a8fb5b5179493ba8dc367dc; require explicit PASS log evidence from TestM6RealLaravelMachineSupervisor16Nodes in both Redis profiles.

The initial 16-node HTTP attempt exposed a test harness route-prefix error (native Machine lifecycle is admin-authenticated). This has been corrected in Node a9210061fa6b14b0ada40a3f112ce2ebd487e826 and the Panel workflow is re-pinned. Do not count the prior failed run as R1 evidence.

The 16-node test now holds all 17 temporary port reservations until every draft/capacity check is complete, preventing ephemeral port reuse from making the test flaky. Settlement progress is counted only after HTTP 200 responses correlated back to each node, not merely request arrival. Latest Node pin: b5e88fec4aae09c51a3ab4e75bce12600cea28f9.

The Machine test no longer requests duplicate snapshots from a second control client. It captures the exact authenticated child snapshot response at the TLS reverse proxy, derives each child PSK from that response, and waits for the listener before generating wire traffic. This prevents a test-side snapshot from perturbing the real child lease/grant state. The response observer releases its mutex on all error paths. Node pin: 4cdaa5c7ee978fe42f0a12f5710fc7100e2d4258.

Machine slot lifecycle acceptance additionally retires two managed nodes, creates a replacement node using the released slot, verifies only the replacement appears in admission inventory, and confirms the retired node's historical monthly statistics and receipt replay remain available after native Machine deletion.
