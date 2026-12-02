# M6 isolated UAT and release candidate gate

Preview only. Use a new isolated UAT stack, disposable synthetic users and
an isolated Linux amd64 host. Never point this candidate at existing
production users, machine IDs, credentials, Redis, database or ports.

## 1. Candidate identity

Read exact revisions, workflow IDs and artifact ZIP SHA256 from
`dev2/versions.lock.json` (m6.release_candidate). The panel runtime
revision is distinct from subsequent documentation/gate-only revisions.
Check actual GitHub Actions results and download the exact recorded ZIP.
Do not substitute another artifact or moving branch. If the artifact expires,
regenerate and review a newly pinned candidate.

From a reviewed checkout of this extension:

```sh
python3 scripts/m6-release-gate.py --mode uat \
  --panel-sha 3ce0cdde8a0fe8f12547919bb44bc7f46a38a157 \
  --node-sha 46150cffcf018c2072a72aef792dd54f3a375b4c \
  --core-sha 7c011db9784758099c8ad24f2d728a2b11fc7088 \
  --archive /secure/uat/xboard-node-snell-linux-amd64-m6-candidate.zip
```

The read-only gate checks recorded successful CI, ZIP digest, safe exact
file list and payload checksums. It does not independently authenticate
the lock file or GitHub evidence; verify their provenance. Production mode
always fails for this preview.

## 2. Environment and panel

- Confirm a clean pinned upstream Xboard checkout
  (`e68fec50ef48d86f7666c5ff5e758f2a6e9fa313`).
- Record image digest, isolated project/schema/account and Redis configuration.
  For the MariaDB/Unix-socket baseline use
  `scripts/uat-preflight.py --directory /path/to/uat --project xboard_uat --schema xboard_uat --username xboard_uat`.
  Other matrix profiles require separate reviewed evidence.
- Back up the test database and config; verify restoration to another isolated
  database. Do not copy production tokens.
- Run `python3 panel/apply.py /path/to/xboard --backup /secure/uat/source-backup --check`.
  Review anchors/diff before applying with `--apply`.
- Review and run extension migrations, including M6 migrations 17-19,
  only on the verified UAT schema. Clear cache and restart only UAT
  processes. Record migration status.
- Keep product ingress and subscription disabled initially. Use native group
  authorization and the documented synthetic user allowlist.

## 3. Isolated node

Extract the verified ZIP into a new owner-controlled directory. Run
`sha256sum -c SHA256SUMS.txt` again. Read the bundled executable docs.
The local installer accepts a binary path, exact SHA256 and node/machine
mode; it does not start the service. Provision credentials/config separately
with least privilege. Never paste secrets in tickets or logs. Use
`xbctl-snell check` before manually starting the isolated service.

## 4. Evidence checklist (not live-verified)

| Check | Required evidence |
|---|---|
| Native admin | Real browser login, scope, machine, edit/retire, auth rejection |
| Machine | Two processes against real Laravel; add/remove/restart; scale/rate limits |
| Billing | Payload vs panel upload/download and multiplier, replay, drain, reset |
| Service | Actual systemd startup, shutdown, upgrade, rollback; native service unchanged |
| Ingress | Private bind/source, firewall verification, echo only, wrong destination rejected |
| Subscription | Synthetic users only, no-store, expiry, unpublish, real client compatibility |
| Recovery | Durable state retained, pending reports reconciled, no duplicate debit |

No general Internet forwarding/public listener is supported by this
candidate. Do not open a public firewall port. Readiness is node-asserted,
not independent reachability evidence.

## 5. Rollback

Unpublish, disable preview subscription/ingress flags and stop admission.
Keep the panel available while pending reports drain. Confirm settlement
and clean node exit before stopping the UAT control plane. Preserve any
recovery marker and reconcile; never bypass it. Back up extension state
and configuration. Use local binary rollback only when a verified compatible
previous binary exists; otherwise keep the service stopped. Uninstall
preserves state/config and service account.

Source restore is separate: `panel/apply.py ... --restore` requires the
original backup and refuses changed patched files. Do not downgrade the
schema while usage/receipts/reservations exist. Destructive rehearsal is
limited to disposable database clones. Verify native protocols, original
systemd service, native subscriptions and accounting after rollback.

## 6. Release decision

Do not create a production tag or enable auto-update. Record live UAT,
client and rollback results against exact pinned revisions, then review
all remaining blockers explicitly. Production readiness remains false.

## M6.6-R compiled CLI candidates
The previous `m6.release_candidate` remains the legacy Shell-CLI candidate. New compiled binaries use `m6.cli_candidate`, a separate lock and `scripts/m6-release-gate.py --candidate cli --architecture linux-amd64` (or `linux-arm64`) together with the exact pinned revisions and archive path. The gate refuses missing/unverified artifact or pending CI and verifies ELF headers of both executables against the selected architecture. ARM64 cross-build is not native runtime certification. Do not substitute legacy install arguments for the compiled bundle; both Node and CLI digests are required. The exact new build/HTTP evidence must be recorded after CI succeeds; pending entries do not authorize deployment.
