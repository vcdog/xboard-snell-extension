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

The M6.9 UAT candidate is installed through the pinned one-command entrypoint deploy/snell/install-snell.sh. The Xboard-test Snell server manager creates the native Machine scope and generates the command. The installer verifies the prerelease asset SHA256, installs the separate xboard-node-snell / xbctl-snell edition, binds the Machine and starts only xboard-node-snell.service. CI acceptance is not live-host acceptance. See the [M6.9 UAT quickstart](DEV2-M6.9-UAT-P0-RUNBOOK.md). The public listener, public subscription and production release remain disabled.
