#!/usr/bin/env python3
"""Managed Snell copy actions, including ShadowTLS credential isolation."""
import json
import os
import secrets
import sys
import urllib.error
import urllib.request
from pathlib import Path


if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("XSE_PRODUCT_HTTP_CI") != "1":
    raise SystemExit("isolated product copy CI only")

path = Path(sys.argv[1]).resolve()
if path.parent != Path(os.environ["RUNNER_TEMP"]).resolve() or path.stat().st_mode & 0o077:
    raise SystemExit("unsafe fixture")
fixture = json.loads(path.read_text())

BASE = "http://127.0.0.1:18088/api/v2"
ROOT_ADMIN = "/xse-ci-admin"
PRODUCT_ADMIN = ROOT_ADMIN + "/snell/product"
NODE = "/server/snell/native"


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())


def call(route, token, data=None, expected=200):
    headers = {
        "Authorization": "Bearer " + token,
        "Accept": "application/json",
        "Content-Type": "application/json",
    }
    req = urllib.request.Request(
        BASE + route,
        headers=headers,
        data=None if data is None else json.dumps(data).encode(),
    )
    try:
        response = opener.open(req, timeout=5)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body = response.read(524289)
        if response.status != expected:
            raise AssertionError(
                f"{route.split('?')[0]}: HTTP {response.status}, expected {expected}"
            )
    if len(body) > 524288:
        raise AssertionError("oversized response")
    return json.loads(body)


def root_admin(route, data=None, expected=200):
    return call(ROOT_ADMIN + route, fixture["admin_token"], data, expected)


def admin(route, data=None, expected=200):
    return call(PRODUCT_ADMIN + route, fixture["admin_token"], data, expected)


def node(token, route, data=None, expected=200):
    return call(NODE + route, token, data, expected)


def check(ok, label):
    if not ok:
        raise AssertionError(label)
    print("PASS " + label, flush=True)


machine = root_admin("/server/machine/save", {"name": "isolated copy actions Machine"})["data"]["id"]
scope = admin(
    "/scope/create",
    {"name": "isolated copy actions scope", "kind": "machine", "native_machine_id": machine},
)
sid, scope_token = scope["scope_id"], scope["token"]


def create(name, port, version=6, mode="default"):
    return admin(
        "/create",
        {
            "scope_id": sid,
            "name": name,
            "host": "127.0.0.1",
            "port": port,
            "version": version,
            "mode": mode,
            "group_ids": [16],
            "rate": "1.00",
        },
    )["node_id"]


def state(node_id, revision, action, expected=200):
    return admin(
        "/state",
        {"scope_id": sid, "node_id": node_id, "revision": revision, "action": action},
        expected,
    )


def transport(node_id, revision, handshake, target):
    return admin(
        "/transport/draft",
        {
            "scope_id": sid,
            "node_id": node_id,
            "revision": revision,
            "shadowtls_enabled": True,
            "handshake_port": handshake,
            "target_port": target,
            "sni": "tls.example.invalid",
        },
    )


def copy_node(source_id, source_revision, name, port, expected=200, **extra):
    payload = {
        "source_scope_id": sid,
        "source_node_id": source_id,
        "source_revision": source_revision,
        "scope_id": sid,
        "name": name,
        "host": "127.0.0.1",
        "port": port,
    }
    payload.update(extra)
    return admin("/copy", payload, expected)


def index_node(node_id):
    rows = admin("/index?limit=100")["nodes"]
    return next(row for row in rows if row["node_id"] == node_id)


# Plain copies retain protocol version/mode and start as independent revision-1 drafts.
plain_v6 = create("copy source v6", 43401, 6, "unshaped")
plain_v6_copy = copy_node(plain_v6, 1, "copy target v6", 43402)
check(plain_v6_copy["revision"] == 1 and plain_v6_copy["state"] == "draft",
      "V6 copy starts as a revision-1 draft")
plain_v6_row = index_node(plain_v6_copy["node_id"])
check(
    plain_v6_row["version"] == 6
    and plain_v6_row["mode"] == "unshaped"
    and plain_v6_row["traffic_upload"] == "0"
    and plain_v6_row["traffic_download"] == "0"
    and not plain_v6_row["publication_enabled"]
    and not plain_v6_row["shadowtls"]["enabled"],
    "V6 copy keeps protocol policy without traffic or publication",
)

plain_v5 = create("copy source v5", 43403, 5, "default")
plain_v5_copy = copy_node(plain_v5, 1, "copy target v5", 43404)
plain_v5_row = index_node(plain_v5_copy["node_id"])
check(
    plain_v5_copy["revision"] == 1
    and plain_v5_row["version"] == 5
    and plain_v5_row["mode"] == "default",
    "V5 copy keeps the native default protocol",
)

# Configure and enable a local ShadowTLS source. The source remains copyable even
# while enabled; this is ordinary copy, not draft relocation.
tls_source = create("copy source ShadowTLS", 43411)
tls_draft = transport(tls_source, 1, 44431, 44432)
check(tls_draft["revision"] == 2 and tls_draft["shadowtls"]["generation"] == 1,
      "source ShadowTLS draft has generation one")
tls_enabled = state(tls_source, 2, "enable")
check(tls_enabled["revision"] == 3, "ShadowTLS source enables at revision three")

tls_copy = copy_node(tls_source, 3, "copy target ShadowTLS", 43412)
check(
    tls_copy["revision"] == 1
    and tls_copy["state"] == "draft"
    and tls_copy["shadowtls"]["enabled"]
    and tls_copy["shadowtls"]["generation"] == 1,
    "enabled ShadowTLS copy keeps public transport metadata at generation one",
)
tls_copy_json = json.dumps(tls_copy, sort_keys=True).lower()
check(
    all(secret_name not in tls_copy_json for secret_name in ("password", "outer_key", "derivation_key")),
    "ShadowTLS copy response contains no credential",
)
tls_target = tls_copy["node_id"]
tls_target_enabled = state(tls_target, 1, "enable")
check(tls_target_enabled["revision"] == 2, "copied ShadowTLS target enables from revision one")

lab = {"handshake_port": 44431, "target_port": 44432}
source_snapshot = node(
    scope_token,
    "/snapshot",
    {"node_id": tls_source, "nonce": secrets.token_hex(16), "billing": True, "shadowtls_lab": lab},
)
target_snapshot = node(
    scope_token,
    "/snapshot",
    {"node_id": tls_target, "nonce": secrets.token_hex(16), "billing": True, "shadowtls_lab": lab},
)
source_outer = source_snapshot["shadowtls"]["password"]
target_outer = target_snapshot["shadowtls"]["password"]
check(
    source_outer != target_outer
    and source_snapshot["derivation_key"] != target_snapshot["derivation_key"]
    and source_outer not in tls_copy_json,
    "ShadowTLS copy generates an independent outer credential and derivation key",
)
source_row_after_copy = index_node(tls_source)
target_row_after_copy = index_node(tls_target)
check(
    source_row_after_copy["state"] == "enabled"
    and source_row_after_copy["revision"] == 3
    and source_row_after_copy["shadowtls"]["generation"] == 1
    and target_row_after_copy["traffic_upload"] == "0"
    and target_row_after_copy["traffic_download"] == "0"
    and not target_row_after_copy["publication_enabled"],
    "ShadowTLS copy leaves source and accounting/publication state unchanged",
)

# A used/stopped source remains copyable, while stale and retired identities do not.
stopped_source = state(tls_source, 3, "stop")
stopped_copy = copy_node(tls_source, stopped_source["revision"], "copy stopped ShadowTLS", 43413)
check(stopped_copy["revision"] == 1 and index_node(tls_source)["state"] == "stopped",
      "stopped ShadowTLS source remains copyable")
copy_node(tls_source, 3, "copy stale source", 43414, 409)
check(not any(row["name"] == "copy stale source" for row in admin("/index?limit=100")["nodes"]),
      "stale source copy is rejected without a partial target")
# A transport port collision must abort the whole copy transaction. The source
# ShadowTLS fixture reserves its handshake port as a Machine listener resource.
copy_node(tls_source, stopped_source["revision"], "copy colliding port", 44431, 409)
check(not any(row["name"] == "copy colliding port" for row in admin("/index?limit=100")["nodes"]),
      "conflicting transport/listener port rolls back target creation")
retired = state(tls_source, stopped_source["revision"], "retire")
check(retired["revision"] == stopped_source["revision"] + 1, "source retirement advances its revision")
copy_node(tls_source, retired["revision"], "copy retired source", 43415, 409)
check(not any(row["name"] == "copy retired source" for row in admin("/index?limit=100")["nodes"]),
      "retired source copy is rejected without a partial target")

# ShadowTLS relocation is deliberately not implicit: it must not move a live
# transport profile or reuse its credential. A separate Machine scope proves the
# explicit rejection without weakening ordinary copy semantics.
machine2 = root_admin("/server/machine/save", {"name": "isolated copy relocation Machine"})["data"]["id"]
scope2 = admin("/scope/create", {"name": "isolated copy relocation scope", "kind": "machine", "native_machine_id": machine2})
sid2 = scope2["scope_id"]
tls_draft_source = create("copy relocation ShadowTLS", 43416)
transport(tls_draft_source, 1, 44431, 44432)
relocate_result = admin(
    "/copy",
    {
        "source_scope_id": sid,
        "source_node_id": tls_draft_source,
        "source_revision": 2,
        "scope_id": sid2,
        "name": "relocated ShadowTLS",
        "host": "127.0.0.1",
        "port": 43417,
        "relocate_draft": True,
    },
    409,
)
check(relocate_result.get("message") != "", "ShadowTLS relocation is explicitly rejected")
check(index_node(tls_draft_source)["state"] == "draft",
      "rejected ShadowTLS relocation leaves the source draft unchanged")
check(not any(row["name"] == "relocated ShadowTLS" for row in admin("/index?limit=100")["nodes"]),
      "rejected ShadowTLS relocation creates no destination")

print("PASS managed plain/ShadowTLS copy action isolation", flush=True)
