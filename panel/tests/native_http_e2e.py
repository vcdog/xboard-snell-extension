#!/usr/bin/env python3
"""Real Laravel route/middleware test against the disposable CI panel only."""
import json
import os
import secrets
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("XSE_HTTP_CI") != "1":
    raise SystemExit("isolated HTTP CI only")
path = Path(sys.argv[1]).resolve()
if path.parent != Path(os.environ["RUNNER_TEMP"]).resolve() or path.stat().st_mode & 0o077:
    raise SystemExit("unsafe fixture file")
f = json.loads(path.read_text())
BASE = "http://127.0.0.1:18080/api/v2"
NODE = "/server/snell/native"
ADMIN = "/xse-ci-admin"
def call(route, token=None, data=None, expected=200):
    headers = {"Accept": "application/json"}
    if token:
        headers["Authorization"] = "Bearer " + token
    if data is not None:
        headers["Content-Type"] = "application/json"
    request = urllib.request.Request(BASE + route, headers=headers,
        data=None if data is None else json.dumps(data).encode())
    # Never use environment proxy settings or follow redirects with a token.
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *args, **kwargs):
            return None
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
    try:
        response = opener.open(request, timeout=5)
    except urllib.error.HTTPError as e:
        response = e
    with response:
        status = response.status
        body = response.read(524289)
    if status != expected:
        raise AssertionError(f"{route.split('?')[0]} returned {status}, expected {expected}")
    if len(body) > 524288:
        raise AssertionError("oversized response")
    return json.loads(body)

def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print("PASS " + label, flush=True)

def snapshot():
    nonce = secrets.token_hex(16)
    result = call(NODE + "/snapshot", f["scope_token"],
        {"node_id": 11, "nonce": nonce, "billing": True})
    check(result["scope_id"] == 1 and result["node_id"] == 11 and result["nonce"] == nonce,
        "actual Laravel snapshot identity")
    users = {u["id"]: u["grant_id"] for u in result["users"]}
    check(set(users) == {1, 2}, "allowlist and native eligibility")
    return users

def report(report_id, rows, grants):
    return {"node_id": 11, "report_id": report_id, "rows": rows,
        "grants": {str(k): v for k, v in grants.items()}, "isolate": True}
def row(uid, up, down):
    return {"user_id": uid, "upload": up, "download": down}
def settle(data, status=200):
    return call(NODE + "/settle", f["scope_token"], data, status)
def monthly(kind, uid):
    return call(ADMIN + "/snell/native/monthly?" + urllib.parse.urlencode(
        {"kind": kind, "id": uid, "month": f["month"]}), f["admin_token"])

deadline = time.monotonic() + 30
while True:
    try:
        call(NODE + "/inventory", None, {}, 401)
        break
    except urllib.error.URLError:
        if time.monotonic() >= deadline:
            raise
        time.sleep(0.2)
check(True, "actual route requires scope bearer")
call(NODE + "/inventory", "0" * 64, {}, 403)
call(ADMIN + "/snell/native/index", f["ordinary_token"], expected=403)
call(ADMIN + "/snell/native/index", f["scope_token"], expected=403)
check(True, "ordinary users and scoped node token cannot access admin routes")
check(call(NODE + "/inventory", f["scope_token"], {})["nodes"] == [11], "actual scoped inventory")
old = snapshot()
first = report(secrets.token_hex(16), [row(1, 3, 5), row(2, 7, 9)], old)
a = settle(first)
b = settle(first)
check(a["charged"] and b["status"] == "duplicate" and a["digest"] == b["digest"], "HTTP lost-ACK idempotency")
mutated = dict(first, rows=[row(1, 4, 5), row(2, 7, 9)])
settle(mutated, 409)
check(monthly("user", 1) == {"upload": 6, "download": 10}, "native HTTP monthly statistics")
call(ADMIN + "/traffic-reset/reset-user", f["ordinary_token"], {"user_id": 1}, 403)
call(ADMIN + "/traffic-reset/reset-user", f["admin_token"], {"user_id": 1, "reason": "fixture reset"})
new = snapshot()
check(new[1] != old[1] and new[2] == old[2], "real native reset changes only affected grant")
late = report(secrets.token_hex(16), [row(1, 2, 3)], {1: old[1]})
evidence = settle(late)
check(evidence["status"] == "isolated" and evidence["isolated_users"] == [1] and not evidence["charged"],
    "late old period never debits new quota")
fresh = report(secrets.token_hex(16), [row(1, 4, 5)], {1: new[1]})
check(settle(fresh)["charged"], "fresh period accepts current grant")
decision = {"scope_id": 1, "report_id": late["report_id"], "user_id": 1,
    "digest": evidence["digest"], "action": "historical", "record_day": f["day"], "reason": "fixture historical review"}
route = ADMIN + "/snell/native/reconciliation/resolve"
call(route, f["ordinary_token"], decision, 403)
review = call(route, f["admin_token"], decision)
again = call(route, f["admin_token"], decision)
check(review["id"] == again["id"] and review["operator_id"] == 3, "real admin historical decision and retry")
call(route, f["admin_token"], dict(decision, reason="changed"), 409)
check(monthly("user", 1) == {"upload": 18, "download": 26}, "historical and current native statistics")
check(monthly("user", 2) == {"upload": 14, "download": 18}, "other user statistics unchanged")
check(monthly("server", 11) == {"upload": 16, "download": 22}, "raw native node statistics")
check(settle(late) == evidence, "isolated receipt immutable after administrator resolution")
