# R4.5 node-management UI reference and shared creation entry

Reference: authenticated UAT node-management tab read on 2026-12-04, native Xboard e68fec5. Observed 33 nodes, search/type/server/group filters, selection, operation and sort controls, ID/visibility/node/deployment/address (internal port)/online/rate/group/traffic/actions columns and pagination. The server-management tab was not open in the connected browser; its earlier screenshots and pinned APIs were used for the server-detail work. No live UI mutation or deployment.

Opt-in `XSE_NATIVE_NODE_UI_PREVIEW=true` alongside existing native preview/product/integration flags. Default off. Route-owned UAT preview on the native node-management hash, explicit `?xse-native=1` fallback. Existing compiled React assets and original native actions remain unchanged; the preview is not a claim of React source parity.

- Unified native + managed Snell inventory: preserve IDs, protocol, native sort, deployment/host, both ports, visibility, group, rate and raw byte counters. Snell online users are unknown, displayed as an em dash, not inferred from heartbeat. Snell visibility is the existing gated publication result, not admission. Retired records remain visible with their state.
- Search/type/Machine/group filters, ID ordering, selection counts and pagination; no unsafe mixed batch mutations. Original bulk actions and edit-sort remain in the original native page.
- Shared Snell editor for both node management and Machine detail via route parameters, preselecting the existing enabled Machine Scope. Original protocol types route back to the original form. Only V5/V6, same public/internal port and unused draft editing are supported by current server contracts. No fictitious custom ID, tag, dynamic rate, quota, Shadow-TLS or V4 controls. Existing independent Snell drafts may be edited, new creation is Machine-mode only in this preview.
- Snell activation, stop, retirement and restricted publication use existing revision-checked APIs. No native write API receives a Snell ID. Legacy advanced workflow remains available until functional and visual parity is accepted.

Real browser interaction and both original pages need final visual comparison before cutover. Preserve original production path and prior billing algorithms.

The pinned Chromium workflow also exercises the owned mixed node page, filter and selection behavior, Machine preselection, Snell V5 mode restriction, draft/edit/lifecycle, publication isolation, native fallback and auth failure. Synthetic screenshots `node-management.png` and `node-snell-form.png` join the Machine visual evidence only after both browser tests pass. No live credentials or live node data are used in the artifacts.
