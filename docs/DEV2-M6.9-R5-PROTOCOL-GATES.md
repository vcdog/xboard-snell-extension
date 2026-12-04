# R5 isolated protocol and candidate gates

Baseline: Xboard upstream e68fec50ef48d86f7666c5ff5e758f2a6e9fa313; core 7c011db9784758099c8ad24f2d728a2b11fc7088; Node 2efa368285f8df1207e495c89fa7ad97bfb65be8. No product flags, runtime registration, subscription schema, release tags or live hosts changed by these research gates.

## V4 boundary

Pinned reF1nd/sing-snell@96ee7c6bc2e172915030a504af06942f117d4b51 contains snellv4 client/record/reuse/packet files but no V4 server implementation. The managed inbound uses snellv5.NewMultiService for version 5 and snellv6.NewMultiService for version 6. Existing V5 test uses the V4 library client. R5 verifies the actual pinned Mihomo v1.19.34 with version=4 against the managed V5 server (TCP, distinct user identity and revocation). Even if this passes it proves only V4 client TCP interoperability with a V5 server, not a true V4 server, UDP, reuse or Surge compatibility. Do not expose managed version 4 in product until actual requirements and server semantics are verified.

## Shadow-TLS boundary

Pinned core already implements ShadowTLS inbound and TCP injection; the R5 probe uses actual sing-shadowtls v3 with TLS1.3-only local certificate trust, fixed loopback TLS server, independent wrapper credential, and the actual managed Snell V5/V6 inbound without starting its listener. Test injection mirrors the native TCP detour handoff but does not run the complete native router. Assert identity comes from the inner PSK, not wrapper username, and that invalid inner/outer credentials, removal and empty ACL cannot route payload. This is a transport feasibility gate only, not production ShadowTLS. Next integration requires a managed outer-only listener, explicit handshake destination policy, no arbitrary destinations, port ownership, safe lifecycle/reload, real tracker/ledger accounting, subscription compatibility and client testing. No public listener or automatic enable.

## Independent executable candidate

Panel joint CI compiles Node and exercises selected real Laravel tests but previously returned no separate Node workflow runs. R4 independent executable candidate workflow runs the existing full node script with pinned source revisions, unit tests, real wire tests, legacy migration, native service coexistence and amd64/arm64 packaging. It uploads unpublished Actions artifacts, not Releases, and records revision/provenance with false production_ready/live_uat_verified. Existing old R2.5.3 installer and release gate are not silently retargeted. Artifacts must be independently checked and exact joint CI verified before any candidate tag, installer or live UAT.
