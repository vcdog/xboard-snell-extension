# M6.9 UAT-P0 — pinned candidate and isolated deployment runbook

**Purpose:** move the CI-accepted M6.9 candidate into a new, isolated Linux amd64 UAT environment. This is not production deployment.

## 1. Exact candidate identity

The source of truth is `dev2/versions.lock.json`, section `m6.m69.uat_candidate`.

| Component | Pin | Role |
|---|---|---|
| Upstream Xboard | `e68fec50ef48d86f7666c5ff5e758f2a6e9fa313` | Exact panel source baseline |
| Panel runtime | `cd386b8b3ca3fcf4938ffac08118b1d2d6115f6c` | R2.5.1/R2.5.2 accepted PHP runtime |
| Panel validation | Read `panel_validation_revision` from the lock | CI-tested patch, tests and workflows |
| Node | `bb4ea90fd75af1df81bc44af546ce85189240d88` | R2.5.2 durable handoff candidate |
| Core | `7c011db9784758099c8ad24f2d728a2b11fc7088` | Pinned sing-box fork |

The panel validation revision is intentionally separate from the panel runtime revision: it contains validation/test/workflow changes on top of the accepted runtime. The runbook and gate must use the exact locked value, never a moving branch name.

## 2. Download and verify the exact artifacts

Download these artifacts from the Node workflow [47067606896](https://github.com/vcdog/Xboard-Node/actions/runs/47067606896):

- `xboard-node-snell-linux-amd64-m6-candidate` — artifact ID `15701186005`
- `xboard-node-snell-linux-arm64-m6-candidate` — artifact ID `15700377354`

The expected outer ZIP SHA256 values are recorded in the lock file. Download the artifacts from the Actions run, copy them to a trusted UAT staging directory, and preserve the original ZIPs. The artifacts expire according to GitHub Actions retention; archive them securely before expiry.

From a reviewed checkout of this extension repository at the evidence-lock commit, run the offline gate. Values are read from the lock rather than typed from memory:

```sh
LOCK=dev2/versions.lock.json
PANEL_SHA=$(jq -r '.m6.m69.uat_candidate.panel' "$LOCK")
PANEL_VALIDATION_SHA=$(jq -r '.m6.m69.uat_candidate.panel_validation_revision' "$LOCK")
NODE_SHA=$(jq -r '.m6.m69.uat_candidate.node' "$LOCK")
CORE_SHA=$(jq -r '.m6.m69.uat_candidate.core' "$LOCK")
UPSTREAM_SHA=$(jq -r '.m6.m69.uat_candidate.upstream' "$LOCK")

python3 scripts/m6-release-gate.py \
  --candidate m69 --mode uat --architecture linux-amd64 \
  --panel-sha "$PANEL_SHA" \
  --panel-validation-sha "$PANEL_VALIDATION_SHA" \
  --node-sha "$NODE_SHA" --core-sha "$CORE_SHA" \
  --upstream-sha "$UPSTREAM_SHA" \
  --archive /secure/uat/xboard-node-snell-linux-amd64-m6-candidate.zip
```

For ARM64, run the same gate with `--architecture linux-arm64` and the ARM64 ZIP. This verifies archive checksums and ELF architecture only; **it is not native ARM64 runtime certification**. The initial live UAT target is amd64.

The gate is offline and read-only. It verifies exact commit pins, all four successful CI run IDs and their head SHAs, artifact provenance, the downloaded ZIP digest, exact payload list, inner SHA256 manifest and ELF architecture. It does not install anything or certify a live host.

## 3. Isolated UAT environment — mandatory boundary

Use a new disposable UAT stack and a dedicated Linux amd64 host. Do not reuse production or the existing shared Xboard MariaDB/Redis container, database, schema, credentials, Machine IDs, ports, firewall rules or paying users.

Required baseline:

- Xboard source/image at the exact upstream pin above.
- MariaDB `10.7.3-MariaDB-1:10.7.3+maria~focal`, InnoDB.
- Redis `8.10.3` over the Xboard Unix socket `/data/redis.sock`, TCP disabled.
- New Docker Compose project, owned data volume, isolated schema and least-privilege DB account.
- New synthetic administrator, synthetic users, native Machine and Snell scope.
- Distinct ports and credentials. Use a private UAT client network or allowlist only the exact test-client source IP to the designated test port. Do not enable general-purpose public ingress/egress or public subscription; allow only the minimum control-plane HTTPS and the required UAT client path.

Run the read-only environment preflight from the extension checkout:

```sh
python3 scripts/uat-preflight.py \
  --directory /srv/xboard-m69-uat \
  --project xboard_m69_uat \
  --schema xboard_m69_uat \
  --username xboard_m69_uat
```

The directory must be the selected isolated Compose project. The preflight checks Compose identity/mounts, exact Xboard source, database version/schema/account/grants, Redis version/transport and project-owned data volume. It does not create, migrate, restart or modify anything. A failure is a stop condition; do not weaken the check to make an existing shared environment pass.

Before applying the patch:
1. Back up the isolated UAT schema and configuration.
2. Restore that backup into a second disposable schema and verify it is usable.
3. Confirm the Xboard checkout is clean and at the exact upstream pin.
4. Confirm the extension checkout is at the evidence-lock commit and its panel patch files match the locked runtime:

```sh
git diff --exit-code "$PANEL_SHA" HEAD -- panel/apply.py panel/files
```

## 4. Apply the panel patch and migrations

From the reviewed extension checkout:

```sh
python3 panel/apply.py /srv/xboard-m69-uat/source \
  --backup /secure/uat/xse-panel-source-backup --check
```

Use the actual host-side source tree that backs the container's `/www` path. If `/www` exists only inside an immutable image, build a disposable derived UAT image from the pinned source and apply the patch during image build; do not patch a running container in place. Review the check output and exact diff. If any anchor is missing, duplicated or changed, stop and resolve it; do not use a force option.

Only after the source diff is reviewed:

```sh
python3 panel/apply.py /srv/xboard-m69-uat/source \
  --backup /secure/uat/xse-panel-source-backup --apply
```

Run migrations only against the verified isolated schema. Execute from the Compose project directory:

```sh
cd /srv/xboard-m69-uat
docker compose -p xboard_m69_uat exec -T xboard php artisan migrate --force
docker compose -p xboard_m69_uat exec -T xboard php artisan optimize:clear
```

Record the migration status and restart only the isolated UAT application/queue processes. Verify native Xboard routes, subscriptions and existing native nodes remain unchanged.

## 5. Feature activation — staged and allowlisted

Initially keep every experimental feature disabled. After patch/migration and admin authentication checks, create synthetic users and a new native Machine. Then enable only the preview functions under test.

Example isolated UAT `.env` values (replace IDs with the synthetic IDs created in this stack):

```dotenv
XSE_BILLING_MODE=strict
XSE_NATIVE_PREVIEW=true
XSE_NATIVE_BILLING_PREVIEW=true
XSE_NATIVE_BILLING_ISOLATION=true
XSE_NATIVE_BILLING_USERS=91001,91002
XSE_NATIVE_PERIOD_FENCE=true
XSE_NATIVE_RESET_BARRIER=true
XSE_NATIVE_QUOTA_RESERVATION=true
XSE_NATIVE_QUOTA_USERS=91001,91002
XSE_NATIVE_QUOTA_WINDOW_RAW=67108864
XSE_NATIVE_PRODUCT_ADMIN=true
XSE_NATIVE_PRODUCT_INGRESS=false
XSE_NATIVE_PRODUCT_SUBSCRIPTION=false
```

The quota user list must be a subset of the billing preview allowlist. Keep the allowlist minimal. Do not copy these example IDs into another environment. Keep product ingress and subscription disabled for the first acceptance pass. Do not enable a flag merely because it exists; only enable the features under the current test case.

## 6. Install the independent Node/CLI bundle

On the isolated amd64 host, verify the inner manifest again:

```sh
unzip -q /secure/uat/xboard-node-snell-linux-amd64-m6-candidate.zip -d /secure/uat/xboard-node-snell-m69
cd /secure/uat/xboard-node-snell-m69
sha256sum -c SHA256SUMS.txt
```

Extract the exact Node and CLI digests from the verified inner manifest. The installer accepts both hashes and leaves the service stopped/disabled:

```sh
NODE_SHA=$(awk '$2=="xboard-node-snell"{print $1}' SHA256SUMS.txt)
CLI_SHA=$(awk '$2=="xbctl-snell"{print $1}' SHA256SUMS.txt)
sudo bash install.sh install ./xboard-node-snell "$NODE_SHA" machine "$CLI_SHA"
```

Follow the bundled `snell-m6-executable.md` and the pinned Node source document [`docs/snell-cli.md`](https://github.com/vcdog/Xboard-Node/blob/bb4ea90fd75af1df81bc44af546ce85189240d88/docs/snell-cli.md) for the exact private config, token-file permissions and binding commands. Use a new extension Machine scope token, not the ordinary Xboard node token. Keep token files root-owned/service-owner-readable (0600), state directories private (0700), and never put credentials in command arguments, environment dumps or logs.

Before starting:
- Verify the panel URL, Machine ID, extension scope ID and local binding.
- Run `xbctl-snell check`, `config check`, `list` and `health` as documented.
- Confirm the official `xboard-node.service`, its binaries/config and existing listeners are unchanged.
- Confirm the Snell edition has a distinct service, binary, CLI, config/state paths and ports.
- Confirm no listener is exposed publicly and no public firewall rule was added.

Only then start the isolated service manually using the compiled CLI. Do not enable auto-start until start/stop/restart and recovery checks have been observed.

## 7. UAT acceptance sequence

Record exact timestamps, source pins, host OS/kernel/architecture, database and Redis versions, migration status, binary hashes and test user IDs (synthetic only).

1. Panel admin: authenticate, create/edit/retire a test Machine and node, reject unauthorized operations.
2. Machine: start/stop, add/remove a child, restart, verify 16-node cap and that a 17th child is refused.
3. Data plane: real Snell TCP and UDP client traffic; verify exact per-node raw upload/download and no cross-user credential access.
4. Billing: compare native monthly user counters, weighted quota, raw node counters and immutable receipts. Verify duplicate Report ID is charged once.
5. R2.5.1: inspect cross-scope reservation balances; confirm the read-only recovery query does not mutate or release balances.
6. R2.5.2: perform a controlled handoff/restart test; verify the exact persisted owner/proof replay and no duplicate allowance.
7. Reset: drain every participant, verify ACK revision, complete one synthetic user's reset, and prove old-period traffic cannot debit the new period.
8. Recovery: stop/restart the service and inspect pending reports/markers. Never clear a marker or infer missing bytes are zero.
9. Client: test actual Surge/Mihomo versions selected for UAT; record compatibility and traffic reconciliation.
10. Rollback: unpublish/disable preview features, stop admission, drain pending reports, preserve state/markers, restore source from the verified backup and verify native Xboard service/subscriptions remain unchanged.

Do not run destructive reset, power-loss or disk-full tests against any non-disposable data. The CI lost-ACK test is not a substitute for the controlled live-host UAT.

## 8. Evidence and exit criteria

Complete and retain the following evidence before declaring live UAT passed:

| Gate | Evidence |
|---|---|
| Candidate | Gate output, exact artifact ZIP SHA256 and inner manifest |
| Panel | Runtime/validation/upstream SHAs, patch diff, migration output |
| Environment | Preflight output, image digest, MariaDB/Redis versions, isolated project/schema |
| Host | OS/kernel/arch, systemd unit state, listener/firewall snapshots |
| Machine | Node inventory, 16/17 boundary, restart and child lifecycle |
| Billing | Per-node raw counters, native monthly weighted counters, receipt identities |
| R2.5.1/R2.5.2 | Reservation audit and lost-ACK handoff evidence |
| Client | Client/core version, protocol, TCP/UDP results, accounting reconciliation |
| Rollback | Source/config/database backup, restore result, native service comparison |

**UAT-P0 is a candidate packaging and runbook gate. UAT-P1 is the actual isolated host deployment and acceptance.** Passing this offline gate does not mean a host has been deployed or tested. ARM64 remains cross-build-only until a native ARM64 host is tested. No production Tag, Release, public listener, public subscription or production rollout is authorized by this runbook.
