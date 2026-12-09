# Xboard Snell Extension

**v1.0.0-dev.1 — development preview; do not deploy to paying users.**

Add Snell v4/v5/v6 to Xboard (`cedar2025/Xboard` commit `e68fec5`) without changing the existing xboard-node Xray or sing-box services. An independent Go agent manages one official Snell process per Xboard user and logical node, with optional Shadow-TLS v3. The panel owns assignments; the agent reconciles them over HTTPS. Enrollment is machine-scoped; PSKs are random and encrypted using the existing Laravel application key. The current UI is a separate same-origin admin page using existing Xboard admin authentication, not a patch of compiled React assets.

> Current RC2 UI development: [development status](docs/development/DEVELOPMENT_STATUS.md), [handoff](docs/development/HANDOFF.md), [RC2 candidate lock](deploy/xboard-test/rc2-candidate.lock.json). The historical dev.1 installation instructions below are not the RC2 UAT deployment procedure. For RC2 use [the locked RC2 runbook](docs/DEV2-M6.9-RC2-UI.md). Not production-ready.

## Repository

- `agent/`: Go agent, JSON state and lease, systemd supervisor, nftables metering, unit tests.
- `panel/`: anchor-checked PHP patch installer and rollback; Laravel API, migration, management UI, Surge/Mihomo formatters.
- `deploy/`: explicit Systemd installation, configuration example, snellctl.
- `tests/`, `.github/workflows/`: local tests and amd64/arm64 build.
- `docs/ACCEPTANCE.md`: mandatory staging acceptance and limitations.

## Build and verify

Requires Linux, Go >= 1.23, PHP >= 8.2, Python 3, Node.js, make. Run:

```sh
make test
make build
make dist
```

Official Snell and Shadow-TLS binaries are not bundled; obtain the required versions from their official distribution sources, verify integrity and use versioned paths. The agent does not download or upgrade binaries. It detects executable paths, not their actual protocol versions.

## Install on a staging panel only

1. Back up the entire Xboard database, application key, custom PHP generators and templates. Work on an isolated copy of the exact `e68fec5` source and stop concurrent application changes. Do not modify production or live bind mounts. The patch installer refuses non-unique anchors and does not replace templates. Customized generator source may need a manual merge.
2. From the extension checkout run `python3 panel/apply.py /path/to/xboard --backup /path/outside/xboard/xse-backup --check`, then the same with `--apply`. For a verified non-git image source, add `--allow-non-git` explicitly. The backup directory must not exist before apply.
3. From the patched Laravel root, run `php artisan migrate --path=database/migrations/2026_11_30_000001_create_xse_tables.php --force` only against the staging database, then `php artisan optimize:clear`. Restart staging application and queue workers as appropriate. Build the patched image through your existing deployment pipeline; do not overwrite a running container as a permanent deployment method.
4. Open `/snell-extension/index.html` on the staging panel. Provide `/api/v2/<secure_path>/snell` and an existing Xboard administrator bearer token. The UI keeps that token in memory only. Create an Agent with distinct public and loopback port pools; save its ID and short-lived enrollment token securely. Create a node assigned to the Agent and a test permission group. Initially keep the export flags off.

## Install on a dedicated staging VPS

1. Confirm no collisions with existing listeners, other agents, firewall rules or cloud security groups. Reserve separate non-overlapping public/backend TCP pools. Use only one extension agent per host. Install `nftables`, `iproute2`, systemd, and the verified binaries. Do not open backend ports publicly.
2. Run `sudo bash deploy/install.sh /absolute/path/to/bin/xboard-snell-agent`. It installs but does not start the agent. Edit `/etc/xboard-snell-agent/config.json`: use the staging HTTPS origin, Agent ID, exact matching port pools and absolute paths. Protect the file and state with root-only permissions.
3. Write the one-time token to the configured `enrollment_file` with mode 0600 (secure editor, not shell history), then `sudo snellctl validate` and `sudo snellctl register`. Registration creates its own scoped secret and deletes the enrollment file on success. Run `sudo systemctl enable --now xboard-snell-agent.service` only after firewall review.
4. Check `sudo snellctl status`, `sudo snellctl logs`, `sudo ss -lntp`, and `sudo nft list table inet xboard_snell_ext`. The agent uses dedicated `xse-snell@ID` and `xse-stls@ID` units. The nftables table counts bytes; it does not open firewall ports. Never flush existing firewall rules. Add narrowly scoped ingress rules for the reserved public ports as appropriate.
5. Verify per-user isolation, real clients, traffic, revocation and recovery using the acceptance checklist. To opt in, enable the relevant node export flags and append `snell=1` to the existing Surge or Mihomo subscription URL using `?` or `&` as appropriate. Other clients remain filtered by their existing protocol generators; client core compatibility is not guaranteed by this flag.

## Operations and rollback

`snellctl {status|versions|version|validate|register|logs|start|stop|restart}`. The panel hides disabled, not-ready and stale credentials. A normal sync stops revoked instances and preserves their port/PSK for renewal. Do not delete local state or reset nft counters independently. If accounting regresses, stop and investigate rather than resetting a ledger. Do not expose `state.json` or runtime configs.

Disable the Snell nodes and agent, allow a sync, stop the agent, confirm all owned units stopped, then restore source with `python3 panel/apply.py /path/to/xboard --backup /path/outside/xboard/xse-backup --restore`. Back up the database before removing extension rows/migration; source rollback does not remove database rows. Do not roll back the database migration with active nodes. Review or manually remove dedicated units and counters only after preserving state and evidence. Do not remove pre-existing Snell, Shadow-TLS or xboard-node files/services.

## Reference designs

Original development based on the designs of [jinqians/snell](https://github.com/jinqians/snell), [jinqians/proxy-stack](https://github.com/jinqians/proxy-stack), [missuo/snell-panel](https://github.com/missuo/snell-panel), [vcdog/snell-panel](https://github.com/vcdog/snell-panel), [vcdog/snell-webUI](https://github.com/vcdog/snell-webUI), and [cedar2025/Xboard-Node](https://github.com/cedar2025/Xboard-Node). No upstream proprietary binaries or third-party code bundles included. License: GPL-3.0; confirm compatibility before any future code import.
