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
