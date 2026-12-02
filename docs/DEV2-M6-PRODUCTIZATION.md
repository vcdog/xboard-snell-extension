# M6 productization — first increment
M5.3-R frozen by exact SHAs and verified CI. Original branches and core unchanged.
 
## M6.1 / M6.3 / M6.4
Opt-in XSE_NATIVE_PRODUCT_ADMIN=false by default. Admin APIs under the original authenticated /api/v2/{admin-prefix}/snell/product:
- GET index (bounded keyset pagination, no keys or token hashes; last snapshot time is not listener readiness)
- POST create (use original /snell/native/scope/create with kind=node first, keep disabled)
- POST edit (scope_id/node_id/revision plus name, group_ids, rate, version, mode; unused drafts only)
- POST state (scope_id/node_id/revision/action enable|stop|retire).
 
Activation requires native-compatible profile, explicit synthetic allowlist, billing and isolation gates. Never enable ordinary v2_server.show or enabled and never attach ordinary machine_id. Existing preview/strict nodes cannot be adopted. Native groups remain authoritative; no separate user database. Stop blocks new snapshots, retains scope for settlement of already-issued grants. Retirement is a permanent tombstone with endpoint and historical evidence retained, not deletion or guaranteed drain proof. Activated nodes cannot edit rate/version/groups in place in this increment; planned safe config lifecycle later. Stale revision rejected. Generic preview enable route cannot bypass managed lifecycle. 
Migration 000017 adds extension-only managed lifecycle fields; destructive down blocked if records exist.
 
## M6.2 / M6.5
Independent Node candidate b014f41; Linux loopback executable uses durable M5.3-R runner. No public bind or machine supervisor yet. Native admin frontend is a pinned xboard-admin-dist submodule; do not overwrite minified distribution or existing custom templates. Actual native React form, machine mode, safe external listener and production subscriptions remain separate acceptance gates.
 
All code is development preview. CI candidate, no deployment.

## Real product fixture
Initial panel matrix 46839912026 passed all six jobs. Node b014f41 built the new binary, but its new test compilation failed (missing strconv import; run 46839586891); Node 7dc0cf3 fixes it and adds a real pinned-Laravel test. The CI now creates a scoped node via actual admin routes, validates malformed drafts and stale revisions, edits group linkage, enables compatible billing, starts the independent binary, transmits real Snell TCP bytes, stops admission, drains/settles on SIGTERM, retires, and retries an actual captured report. Independent PHP verifies native user and node counters, group linkage, grants and preserved receipt. Both Redis variants run the same test. Pending CI; no frontend, public listener, or live deployment claim.

## M6.5 first increment — native Machine binding
The existing native Machine record is authoritative for host grouping and admission; create a machine using the normal Xboard admin, then create a scope with kind=machine and native_machine_id. Exactly one independent hashed extension token per native Machine; existing ordinary Machine token is not copied or reused. Legacy unbound preview scopes cannot be adopted into product mode. Add up to 16 managed nodes; each draft has an independent lifecycle, PSK and accounting binding. Port collision checks cover sibling listeners even with different DNS names and ordinary native Machine nodes already registered; retired endpoints remain reserved. An original Machine disable/delete blocks new snapshots and removes admission inventory, while already-issued settlement and duplicate receipts remain available. Never set v2_server.machine_id for Snell in this increment: the ordinary dispatcher remains untouched. Native Machine UI does not yet list these extension bindings; the product API does. CI exercises actual admin routes, two managed nodes, duplicate-port rejection, separate credentials, lifecycle, and receipt replay after native disable/delete. No public listener, supervisor, ordinary port-change transaction integration or live deployment; runtime OS bind remains the final port collision authority. Candidate until both Redis-mode HTTP jobs pass.

## M6.5 supervisor contract
Machine inventory includes native_machine_id for bound scopes; the executable must match both scope and original Machine identity. Generic preview activation is blocked even for an empty bound scope. The node supervisor candidate 450a3ac implements loopback child discovery, per-node durable state, parallel shutdown and a persistent unclean-exit recovery marker. Real two-node wire tests use a TLS mock; panel CI exercises native Machine HTTP lifecycle separately. Production ingress remains closed.

## M6.3 additive native admin shell integration
The pinned upstream admin submodule ef5f43d contains compiled assets only (no verified React source). Do not reverse-engineer or overwrite the minified bundle. A feature-gated dialog is mounted next to the original React root in admin.blade.php, using the existing native admin and audit middleware, bounded product resource catalogs and lifecycle APIs. No separate user store/login service or credential persistence. The operator explicitly supplies an existing native admin bearer (kept in window memory; cleared on close); one-time scope token is displayed only on creation, with explicit copy/clear. Uses native group selection, existing Machine selection, scope creation, draft edit and enable/stop/retire. UI does not claim listener readiness. This is additive shell integration, not a native React route or automatic reuse of its private auth store; full React integration requires licensed compatible source. Unit contract, anchor rollback and real HTTP API tests added; browser interaction acceptance still required.
