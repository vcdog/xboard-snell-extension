# RC2 V4/V5 HTTP obfs candidate

This development branch adds the combinations V4 plain, V4 HTTP obfs,
V5 plain and V5 HTTP obfs. HTTP obfs is opt-in per node. It is not Shadow-TLS.
Do not publish this branch or replace the old RC2 lock automatically.

| Component | Candidate commit |
| --- | --- |
| Core | `fc0e998fb572a1ff158d955ac5092824fcb8e2cd` |
| Node | `063872bcdece7779f74b445ad89d48e1985f134b` |

- On an isolated Xboard-test panel only, set `XSE_NATIVE_V45_OBFS=true`
  to enable the new drafts and authorize matching snapshots on a managed
  network Machine. Keep `XSE_NATIVE_V45_OBFS_SUBSCRIPTIONS` unset until a
  real-client rehearsal has passed. Both default off. Existing V5/V6 plain
  nodes do not receive new snapshot fields. Used nodes cannot change transport.
- Build the Node with the exact Core above; the stock binary is not the
  candidate. Keep managed UDP disabled for these tests. Test one disposable
  group and new node per case; do not reuse production PSKs or subscriptions.
- Prove each listener with an actual client and authoritative authenticated
  identity. For HTTP obfs, show both directions of transport mismatch
  fail without reaching the router. Changing a matching Host is not a
  server-side authentication mechanism. The optional Host is client metadata.
- The local core suite exercised real Mihomo v1.19.34, authenticated user
  attribution and wrong-mode rejection for all four TCP combinations,
  plus the existing V5/V6 regressions. This is not a Surge or live Machine
  result. Full node runtime tests need a runner that can create its network
  listeners; the sandbox returned `operation not permitted`.
- Verify Surge manually from the same staged subscription. Verify feature-off
  absence, draft protection, exact snapshot, reconnect, accounting and
  correct first/second client formats separately. Only enable opt-in
  subscription publication in isolated UAT after these gates; compare the
  published profile with `tests/protocol_r5/snell_v45_probe.py` and the actual
  node receipt. Keep core/node/panel pins attached to the final test result.
