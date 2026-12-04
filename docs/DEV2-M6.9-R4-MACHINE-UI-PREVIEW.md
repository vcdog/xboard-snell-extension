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

## R4.4 detail fidelity revision

The original user screenshots were reopened. The owned preview restores SID, heartbeat, node counts, native navigation, the original 1h/6h/12h/24h history range and CPU/memory/disk/network metrics; native Token view/reset; original installation; separate Snell installation/credential block; and associated nodes with counts, protocol, address, activation switches and native attach/detach. The preview uses a 120-second native heartbeat threshold (not yet verified against the original React implementation). History comes from the native API, missing data is not zero, and stale samples are labeled; no host metric double counting.

Native node operations use existing authenticated Manage APIs and re-read current association, activation and port before writes. These are native semantics rather than a new transactional compare-and-set API, so concurrent edits are a remaining R4.6 risk. Snell activation uses revision-checked state; no force detach or settlement bypass. The new-node link returns to the original Machine route; select the current SID to create until the unified form is ready. Native Token reset requires confirmation, clears the prior native command and never rotates Snell credentials. Exact visual parity, original React source and real UAT remain open.

The Chromium workflow captures synthetic top/bottom detail screenshots before credential retrieval and uploads them only on successful test completion (`r4-machine-detail-visual-evidence`). These are actual browser renders of the owned preview, not live UAT screenshots or the upstream React screen.

See [R4.5 node-management UI reference and shared creation entry](DEV2-M6.9-R4-NODE-UI-PREVIEW.md). The Machine detail now links to the same opt-in node workspace with the selected SID when available; otherwise the original route remains.

## Authenticated server-list comparison, 2026-12-04

Both original UAT tabs were read in the connected browser. At that moment the original server page showed eight Machines, zero online, eight offline/unreachable, zero high-load and eight associated nodes; node management showed 33 nodes. The server list includes five summary cards, search, state/node filters, name/status/load/node-count/heartbeat/actions columns, SID and notes, CPU/MEM/DISK, heartbeat age and load-report age, details/edit/delete, and page-size/page-jump/navigation. No live mutation or credential retrieval was performed.

The source-owned preview now restores the summary and table features. Its paginated admin-only Machine catalog supplements the existing native fetch with independent Scope state and non-retired managed Snell counts; no credential or installer field is returned. The single host identity is counted once, native and Snell node counts are added without double-counting. A configured and admission-enabled Snell heartbeat can mark a Machine online even if the native runtime is offline. Native heartbeat <=120s and fresh host metric >=80% are explicit preview conventions, not confirmed proprietary React constants; stale data never triggers high load. This does not infer listener health or Snell-only host resource metrics.

Search, filters, sort, paging and details/edit are implemented; deletion links to the original page for an unbound Machine, and the preview disables its delete link for a bound Scope. Safe full Machine deletion/retirement, native selection/bulk parity and real pixel-level comparison remain open. The original native path remains available. The Chromium artifact gains `machine-management.png` using synthetic records only.

## R4.6 server deletion and native association hardening
The native drop adapter now blocks deletion for any used Snell Scope, including a heartbeat-only Scope or any retained child binding, even via the original React fallback. An unused empty bound Machine may be deleted, atomically disabling its unused Scope credential while retaining a tombstone. Unbound native drop remains upstream-compatible unless the preview sends xse_safe_delete, which requires zero native associations. This intentionally replaces the old administrative behavior that allowed deleting a used Machine and relying on missing-Machine admission rejection; disabling the Machine preserves the same receipt replay and billing guarantees. No used-scope retirement automation or physical history purge is introduced. Native attach/detach now uses an admin-only compare-and-set operation, locks Machine then Scope then native node and checks activation, parent, association and all reserved ports (including retired Snell). Original native save/batch routes can still race outside this scoped operation; full cross-entry locking remains open. Real HTTP and synthetic browser regression tests cover the new boundaries. No live UAT mutations.
