#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
[[ $EUID == 0 ]] || { echo 'Run as root' >&2; exit 1; }
[[ $# == 1 && -x $1 ]] || { echo 'Usage: install.sh /absolute/path/to/compiled-agent' >&2; exit 2; }
command -v nft >/dev/null; command -v ss >/dev/null; command -v systemctl >/dev/null
if systemctl is-active --quiet xboard-snell-agent.service; then echo 'Stop existing agent before an explicit upgrade.' >&2; exit 1; fi
if ! getent group xboard-snell >/dev/null; then groupadd --system xboard-snell; fi
if ! id xboard-snell >/dev/null 2>&1; then useradd --system --gid xboard-snell --no-create-home --shell /usr/sbin/nologin xboard-snell; fi
install -d -m 0750 -o root -g xboard-snell /etc/xboard-snell-agent /etc/xboard-snell-agent/instances
install -d -m 0700 /var/lib/xboard-snell-agent
install -m 0755 "$1" /usr/local/bin/xboard-snell-agent
install -m 0755 snellctl /usr/local/bin/snellctl
install -m 0644 systemd/*.service /etc/systemd/system/
if [[ ! -e /etc/xboard-snell-agent/config.json ]]; then install -m 0600 config.example.json /etc/xboard-snell-agent/config.json; fi
systemctl daemon-reload
echo 'Installed but not started. Configure the Agent, enroll it, and verify ports before starting.'
