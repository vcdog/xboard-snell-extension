# R4.1–R4.4 source-owned Machine workspace (UAT preview)

The pinned upstream still distributes compiled React only. Instead of editing the minified bundle or adding text-selector DOM hooks, this candidate is a separately maintained Blade/JS/CSS workspace using native Machine fetch/save/nodes/installCommand and existing Snell admin APIs. It is a route-level preview, **not a patch to the original React form**.

Default off. Only when `XSE_NATIVE_MACHINE_INTEGRATION=true`, `XSE_NATIVE_MACHINE_UI_PREVIEW=true` and existing product/preview gates are enabled in an isolated test environment does the Blade shell include the workspace. It is active only at the exact native Machine hash route on `https://cloud-test.ijeko.com`. The old blue launcher is suppressed only on this preview route; `#/server/machine?xse-native=1` explicitly returns to the unmodified native page and existing advanced Snell management. Other pages remain native. No live environment is changed by this commit.

## Implemented UI

- Native server list and create/edit with default-off Snell switch, atomic native save + scope creation; no separate host registry.
- Details with independent native/Snell heartbeat and admission, independent installation commands, combined read-only associated nodes.
- One-time Snell bootstrap command, safe rotation only when unused, clear on close/route change/page visibility loss. Read-only status does not return a token. Existing native command must match the exact UAT origin, upstream command shape and current Machine ID; wrong app_url is blocked rather than silently rewriting production URLs.
- Used-token rotation, real listener health, full native history graphs, node creation/link/activation and all destructive native actions are deliberately not implemented in this preview. Return to native page for those functions. Native bootstrap uses the upstream dev installer URL; production image/installer provenance remains a release gate.

## Cutover criteria

Do not remove fallback or claim original React integration until the exact upstream source or a stable supported integration contract is available, or the user accepts a fully tested route-level workspace with native feature parity. Browser tests are isolated mock transport checks plus existing real Laravel HTTP contract tests, not live site UAT. Before enabling on the real UAT site, apply migration 000020, verify app_url, test authentication/session lifecycle and compare native page parity.

The `Snell R4 Machine browser contract` workflow runs the actual owned Blade/CSS/JS and legacy launcher in Chromium with intercepted synthetic same-origin API responses. It exercises default-off creation, edit/disable, mixed-node display, independent command generation and clearing, rejection of a production `app_url`, fallback and auth failure. The fixture native shell is not the original React runtime; real UAT browser parity is still mandatory.
