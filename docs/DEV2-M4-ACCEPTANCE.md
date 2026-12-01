# M4 acceptance evidence and remaining release gates

Branches: feature/snell-m4-dev2 in all three repositories. M2.4/M3 preview branches and default branches are preserved. No production use or release.

## Verified evidence

- Core 7c011db9784758099c8ad24f2d728a2b11fc7088, [run 46608334216](https://github.com/vcdog/sing-box/actions/runs/46608334216), four jobs passed: baseline, safety, performance pilot, real Mihomo client.
- [Initial serial pilot](https://github.com/vcdog/sing-box/actions/runs/46607003914/job/142502211774): 432 real fresh loopback TCP attempts. Mixed pilot: 1800 further attempts, concurrency 4, 100 valid and 100 invalid per version/mode/population. The process includes both client and server. For v6 default at 500/1000/2000 credentials, mixed valid p95 = 38.05/76.12/145.94 ms, invalid p95 = 43.90/97.50/169.37 ms; aggregate throughput = 131.58/63.67/33.29 attempts/s. Combined serial and mixed job max RSS 37844 KiB. At 2000 v6 default credentials, mixed 200 attempts allocated ~3.59 GB cumulatively (not resident RAM). GC/CPU and worst-case scanning remain important. No production sizing or sustained attack-resistance conclusion.
- Replay: v6 authenticated first-record salt digest, retained across user updates, bounded two generations. Short fragmented requests, replay rejection, capacity and atomic duplicate reservation pass. Not persisted across process restarts; no shared multi-node replay state.
- Reuse: library clients used two logical connections on one physical transport, then idle revocation; v5/v6 default/unshaped passed. Independent Mihomo reuse not tested.
- Node 6844c8a7cd843f5eba37db854667958379114af1, [run 46607916642](https://github.com/vcdog/Xboard-Node/actions/runs/46607916642), both jobs passed: asymmetric TCP/UDP payload accounting, UDP removal and unchanged-user continuation, local synthetic entitlement expiry/quota/ban/renewal. The latest Node test-only follow-up 72600e0947af7eda8381dad4fddf6d6a9814be3e [run 46608521399](https://github.com/vcdog/Xboard-Node/actions/runs/46608521399) adds native delta/restore and UDP limiter/cancellation checks; verify its CI before accepting the follow-up.
- Real client: official Mihomo v1.19.34 Linux amd64-v1 verified compressed asset digest. Three actual TCP client modes passed (v5, v6 default, v6 unshaped), distinct PSK identity, one-user revocation, other-user success. [Run](https://github.com/vcdog/sing-box/actions/runs/46608334216/job/142506755066). Source: https://github.com/MetaCubeX/mihomo/blob/v1.19.34/adapter/outbound/snell.go . The PHP fixture supports those exact modes, still disables UDP/reuse until independent client verification. No public subscription API calls it.

## Native panel contract and billing gap

Pinned panel source: https://github.com/cedar2025/Xboard/blob/e68fec50ef48d86f7666c5ff5e758f2a6e9fa313/app/Services/ServerService.php . getAvailableUsers filters group membership, u+d<transfer_enable, expired_at>=time() or NULL, banned=0; returns id/uuid/speed_limit/device_limit. Reuse this authoritative filter; local fixtures normalize NULL lifetime explicitly. Node service trackAndEnforce feeds cumulative counters to Tracker.Process; pushReportAsync flushes deltas and restores on report error. This is not proof of exactly-once remote billing: a report accepted by panel but ACK lost can be retransmitted; node process crash can lose in-memory pending data. Native processTraffic calls UserService trafficFetch. Do not enable billing until real UAT verifies rate, daily/monthly stats, retries/duplicate delivery, durable pending data and quota consistency. Acknowledged report IDs/transactional dedupe and a bounded authorization freshness lease are release gates, not implemented here.

## Real Surge and expanded Mihomo UAT (pending)

Use separate non-production VPS/Machine binding, isolated credentials and assigned non-conflicting port; no existing production services. Preview runtime is still loopback-only; first build a safe UAT deployment before connecting a phone. Do not reuse existing node keys or enroll production accounts.

Record client platform, exact build, protocol/version/mode, reuse and UDP setting, server revision, node ID, time and sanitized test result. Using synthetic A/B users on one endpoint, verify independent credentials, bad PSK, remove/rotate A while B continues, renewal, expire/quota/ban, accurate asymmetric payload counts, TCP reuse with idle/active revocation, UDP and DNS behavior. Surge v5 QUIC traffic and v6 default/unshaped must be evaluated separately; no QUIC approval here. Test real Mihomo UDP and reuse separately. Keep secrets and captured traffic out of shared logs.

## Production blockers

Actual panel user/report/entitlement refresh (including stale/failed sync), durable idempotent report delivery and rate/quota billing; longer and saturated valid/invalid handshake tests on representative hardware; actual Surge and expanded real-client UDP/reuse; independent install, upgrade, rollback; native Machine and panel management/subscribe integration. No auto deployment or production release.
