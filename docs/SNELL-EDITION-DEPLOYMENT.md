# Snell Edition deployment contract (M6 preview)

Do not run the upstream cedar installer to install or upgrade the Snell edition. It would write the official binary, CLI and systemd unit.

| Resource | Official | Snell edition |
|---|---|---|
| executable | /usr/local/bin/xboard-node | /usr/local/bin/xboard-node-snell |
| CLI | /usr/local/bin/xbctl | /usr/local/bin/xbctl-snell |
| configuration | /etc/xboard-node/ | /etc/xboard-node-snell/ |
| systemd service | xboard-node.service | xboard-node-snell.service |
| release channel | cedar2025/Xboard-Node | vcdog/Xboard-Node |
| container image | official image | separate vcdog image, pinned tag/digest |

Implementation acceptance: separate runtime/state/cache and log ownership; no references to official service in installation, update, rollback or uninstall operations; distinct node IDs or Machine bindings, secrets, listener and health ports; refuse duplicate bindings and port conflicts; no changes to existing 33 production nodes; no official auto-update for the custom executable. Never auto-deploy CI candidates.

The M6 preview includes an independent Linux amd64 executable, Machine supervisor, installer, management CLI, systemd unit, isolated data-plane fixture tests and a pinned CI candidate archive. The container release, public listener, real client UAT and production release remain unimplemented or unverified. Use the [M6 UAT runbook](DEV2-M6-UAT-RUNBOOK.md) and offline release gate. Do not deploy CI candidates automatically.
