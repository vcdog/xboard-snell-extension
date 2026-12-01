# M2.3 / M3 progress and standard PSK evaluation

## Verified core

cedar-based vcdog/sing-box `47ed98379c3f11706f26bffe30a808f6ef03560a`: run 46594568849 passed all four jobs. The preceding compatibility baseline is `1aed78d` (run 46593153307). The core uses the exact pinned upstream sing-snell dependency plus a reviewed atomic user table patch in a disposable checkout. The managed native inbound and user revocation tests run on TCP loopback. No production module graph changes or release.

Xboard-Node `223d4b68334786c52d4c8bc4b6bd26a0ac608698` adds a build-tag-gated loopback-only TCP integration. Tracker is registered before listen, user snapshots are staged with accounting IDs, revoked physical connections are closed. Node CI is a separate gate. The preview does not advertise Snell as a supported panel protocol; no production subscriptions, real entitlement polling, UDP accounting, or billing is enabled. The test fixture uses synthetic UUIDs, a local echo target and the actual Node tracker.

## Standard PSK research

Surge's documented Snell policy uses psk/version and does not document UserKey. Mihomo documents UserKey for v6 only. Do not claim standard Surge compatibility for the current preview.

Source inspection found a public PSK multi-user candidate:
- https://github.com/michongs/sing-box/tree/f88982450a13a818f680de884663fa914798e84a/protocol/snell
- https://github.com/reF1nd/sing-snell/tree/96ee7c6bc2e172915030a504af06942f117d4b51
- The reference adapter pins the latter through go.mod; the fork has a GPL-3.0-or-later license and supports MultiUserAuthenticationPSK for v5/v6, with no shared server PSK in that mode.
- It identifies the credential by authenticating the initial encrypted record and carries the resulting user into the routing context. Its tests include PSK-only TCP loopback, v6 default/unshaped, unsafe-raw rejection and concurrent user updates. Run these exact upstream tests independently in CI, without modifying the core runtime dependency.

Review blockers:
1. Per-connection PSK matching may attempt every credential in the worst case, including invalid traffic. The candidate has hot-key ranking and parallel workers; this is not proof of safe 500/2000-user performance. Test CPU, memory, tail latency, bounded concurrent authentication, deadlines and backpressure before selecting it.
2. The fork rejects an empty UpdateUsers list. Existing sessions can keep earlier authorization state. Preserve the new managed admission and physical-session revocation gates rather than assuming the fork implements complete lifecycle enforcement.
3. v6 default mode reads up to the maximum initial header across configured PSK profiles; test short request, fragmented handshake, reuse, replay behavior, and actual Surge interoperability. The candidate is an older divergent wire implementation; do not replace our current tested protocol library without regression and security review.
4. Shared-PSK + ClientID/UserKey is an experimental identity contract, not proof of confidentiality between subscribers; shared encryption credentials may undermine tenant isolation if peers observe each other's traffic. Standard per-user PSK is the preferred commercial route.
5. No actual Surge or Mihomo client run has been performed. Candidate's own PSK-only client tests are not independent client compatibility proof. Do not distribute production subscriptions or deploy before verification.

References:
- https://manual.nssurge.com/policies/snell.html
- https://wiki.metacubex.one/config/proxies/snell/
- https://sing-box.sagernet.org/configuration/inbound/snell/

Deployment remains independent Snell Edition; existing production nodes are untouched.
