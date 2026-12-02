# M6.6-R final acceptance evidence

Classification: **CI-accepted isolated UAT candidate**. Production readiness remains false.

## Fixed source identities

- Panel runtime: c103e1d404a4c3bc0c0386650b3f9940258c40c1
- Panel validation: b40424e3b97db3f2850d2774f3119cdad232f86c
- Node: 20b346a30ffaaa0640cc1acead6d796904a96264
- Core: 7c011db9784758099c8ad24f2d728a2b11fc7088
- Upstream panel: e68fec50ef48d86f7666c5ff5e758f2a6e9fa313

The reviewed compare between panel runtime and validation revisions contains only the workflow pin, lock, test, gate and documentation files. No panel runtime change is hidden by this distinction.

| Check | Run | Result |
|---|---|---|
| node | [46856659538](https://github.com/vcdog/Xboard-Node/actions/runs/46856659538) | success |
| panel_build | [46857151212](https://github.com/vcdog/xboard-snell-extension/actions/runs/46857151212) | success |
| panel_matrix | [46857151238](https://github.com/vcdog/xboard-snell-extension/actions/runs/46857151238) | success |
| panel_http | [46857151245](https://github.com/vcdog/xboard-snell-extension/actions/runs/46857151245) | success |

## Verified Node and migration evidence

The Node CI completed the original pinned 46150cf Shell installation from source, both Node and Machine migration modes, invalid digest refusal, enabled-unit refusal, writer lock and pending report refusal, preserved config/token/checkpoint, preserved previous binary and unit archive, marker-aware systemd condition, state-preserving uninstall and running native-service sentinel PID/config/binary checksum preservation. The sentinel is a test service, not an actual production upstream executable. Independent existing regression tests exercise real Snell payloads, restricted ingress and two-node supervisor; panel HTTP separately exercises mixed VLESS/Snell and actual native billing.

## Actual ZIP verification

The following exact Actions ZIPs were downloaded into an isolated verification container and verified with the repository's release gate (source Git blob 04a5c125fc5a9cd8e4f0e9d5db9dd054a08257ac), including the outer SHA256, safe exact file list, all five payload digests and both ELF machine headers. Wrong architecture was refused. The amd64 binaries were executed only with the version command; both identified the exact Node revision. ARM64 is cross-build/ELF verification only.

| Architecture | Artifact | ZIP SHA256 |
|---|---|---|
| linux-amd64 | [15589984924](https://github.com/vcdog/Xboard-Node/actions/runs/46856659538/artifacts/15589984924) | `1c9e515e9da170689bc85922582bf9cbb587dedd69fcb50b097f57a62a1268e0` |
| linux-arm64 | [15592051200](https://github.com/vcdog/Xboard-Node/actions/runs/46856659538/artifacts/15592051200) | `667fb4ef03ad17b0bd83ae4a585c9880ed6a1357c67bfc7d4ab7f103c36d9ea0` |

Old Shell archive 15586975402 was also independently downloaded, verified as legacy, and refused as compiled ELF. Its archived Node/CLI/unit checksums are in the UAT runbook.

The gate refuses production, mismatched CI head, pending migration/HTTP and unverified archives. Both current real Laravel Redis jobs passed the actual compiled CLI, scoped native monthly statistics and stopped/retired receipt tests. Both job logs were explicitly verified for these assertions.

## Remaining release boundary

Native ARM64 host, real-host UAT, actual public ingress security and real Surge/Mihomo client verification, multi-process Laravel Machine scale/limit acceptance, browser React integration and production/tag approval remain M6.9 or later. No production deployment, published subscription, auto-update, release or tag was made in this acceptance.

The M6.6-R R1–R8 planned preview code and fixed CI acceptance are complete. The compiled gate permits only a verified isolated UAT artifact; it does not certify a live host or production readiness. No formal tag or Release has been created.

## M6.9 environment selection
Per the project owner's 2026-12-03 instruction, all remaining M6.9 testing is standardized on MariaDB 10.7.3 + embedded Redis 8.10.3 Unix socket from the pinned Xboard image. Redis 6.2.17 has been removed from the active HTTP workflow. The Redis 6.2.17 CI run remains historical and is not repeated or used as a future acceptance gate.
