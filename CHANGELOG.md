# Changelog

## v1.0.0-dev.1 (development preview)

- Initial original Go agent with scoped enrollment, JSON state, desired-state polling and systemd supervision.
- Laravel additive controller and model/route/protocol patches for Xboard e68fec5.
- Independent Xboard-admin-authenticated Snell page; no second login database.
- Per-user PSK and port assignment, v4/v5/v6 config rendering, optional Shadow-TLS v3.
- nftables wire-level cumulative counter reports; audit-only by default; guarded experimental billing path.
- Explicit opt-in for Surge/Mihomo export; preserves existing subscription templates.
- Offline lease enforcement, soft disable, source patch preflight and restore.
- Unit tests, PHP syntax checks, synthetic patch tests and Linux amd64/arm64 build recipe.

Not a production release. See README and docs/ACCEPTANCE.md for remaining blockers.
