#!/usr/bin/env python3
"""Managed Snell editing, period reset and logical deletion accounting."""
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


machine = root_admin("/server/machine/save", {"name": "isolated node operations Machine"})["data"]["id"]
scope = admin("/scope/create", {"name": "isolated node operations scope", "kind": "machine", "native_machine_id": machine})
sid, token = scope["scope_id"], scope["token"]

def create(port, **extra):
    payload = {"scope_id": sid, "name": "operations draft", "host": "ops.example.invalid", "port": port,
               "version": 6, "mode": "default", "group_ids": [16], "rate": "1.00", "transfer_enable": "2"}
    payload.update(extra)
    return admin("/create", payload)["node_id"]

def key(n, rev):
    return {"scope_id": sid, "node_id": n, "revision": rev}

def row(n):
    return next(x for x in admin("/index?limit=100")["nodes"] if x["node_id"] == n)

def state(n, rev, action, expected=200):
    return admin("/state", dict(key(n, rev), action=action), expected)

def reset(n, rev, seq, kind=None, expected=200):
    payload = dict(key(n, rev), expected_sequence=seq)
    if kind: payload["kind"] = kind
    return admin("/usage/reset", payload, expected)

def snapshot(n, expected=200):
    return node(token, "/snapshot", {"node_id": n, "nonce": secrets.token_hex(16), "billing": True}, expected)

n = create(43501)
edit = dict(key(n, 1), name="operations edited", host="ops-new.example.invalid", port=43502,
            version=5, mode="default", group_ids=[16], rate="1.00", transfer_enable="2")
check(admin("/edit", edit)["revision"] == 2 and row(n)["port"] == 43502, "unused draft endpoint edit updates identity")
admin("/edit", edit, 409)
other = create(43503)
admin("/edit", dict(edit, revision=2, port=43503), 409)
check(row(n)["port"] == 43502 and row(n)["revision"] == 2, "conflicting endpoint edit rolls back")
state(n, 2, "enable")
admin("/edit", dict(edit, revision=3), 409)
grant = snapshot(n)["users"][0]["grant_id"]
report = {"node_id": n, "report_id": secrets.token_hex(16), "rows": [{"user_id": 14, "upload": 1, "download": 1}],
          "grants": {"14": grant}, "isolate": True}
check(node(token, "/settle", report)["charged"] and row(n)["limit_reached"], "settled traffic reaches node period cap")
summary = node(token, "/billing/summary", {"node_ids": [n]})
check(reset(n, 3, 0)["display_only"] and row(n)["traffic_period_sequence"] == 0 and row(n)["limit_reached"],
      "legacy display reset cannot reopen traffic admission")
call(PRODUCT_ADMIN+"/usage/reset", fixture["ordinary_token"], dict(key(n, 3), kind="traffic", expected_sequence=1), 403)
changed = reset(n, 3, 1, "traffic")
check(changed["traffic_period_reset"] and not changed["display_only"] and changed["traffic_period_sequence"] == 2
      and changed["revision"] == 3 and not row(n)["limit_reached"], "traffic reset starts a new cap period without revision drift")
check(row(n)["traffic_upload"] == "1" and row(n)["traffic_period_upload"] == "0"
      and node(token, "/billing/summary", {"node_ids": [n]}) == summary
      and node(token, "/settle", report)["status"] == "duplicate", "reset preserves counters, monthly ledger and receipt replay")
reset(n, 3, 1, "traffic", 409)
reset(n, 2, 2, "traffic", 409)
late = dict(report, report_id=secrets.token_hex(16))
node(token, "/settle", late)
check(row(n)["traffic_upload"] == "2" and row(n)["traffic_period_upload"] == "1" and row(n)["limit_reached"],
      "delayed grant settlement counts at its actual settlement boundary")
reset(n, 3, 2, "traffic")
state(n, 2, "delete", 409)
removed = state(n, 3, "delete")
check(removed["deleted"] and removed["revision"] == 4 and row(n)["deleted"] and not row(n)["published"],
      "active delete atomically stops admission and retains a tombstone")
snapshot(n, 404)
state(n, 4, "enable", 409)
reset(n, 4, 3, "traffic", 409)
state(n, 4, "delete", 409)
check(node(token, "/settle", report)["status"] == "duplicate", "deleted node retains immutable receipt replay")
check(node(token, "/settle", dict(report, report_id=secrets.token_hex(16)))["charged"]
      and row(n)["traffic_upload"] == "3", "deleted node accepts already-issued late settlement")
check(state(other, 1, "delete")["deleted"], "unused draft supports logical deletion")
print("PASS managed node operations HTTP regression")
