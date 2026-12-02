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
BARRIER_MODE = len(sys.argv) == 3 and sys.argv[2] == "barrier"
COMPAT_MODE = len(sys.argv) == 3 and sys.argv[2] == "compat"
BASE = "http://127.0.0.1:%s/api/v2" % (18085 if COMPAT_MODE else 18081 if BARRIER_MODE else 18080)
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

if COMPAT_MODE:
    def scoped(route, data, expected=200):
        return call(NODE+route,f["scope_token"],dict(data,node_id=17),expected)
    def snap(**extra):
        return scoped("/snapshot",dict(nonce=secrets.token_hex(16),billing=True,**extra))
    def native(route, data=None):
        q=urllib.parse.urlencode({"node_id":18,"token":f["native_token"]})
        return call("/server/"+route+"?"+q,data=data)
    deadline=time.monotonic()+30
    while True:
        try:
            call(NODE+"/inventory",None,{},401)
            break
        except urllib.error.URLError:
            if time.monotonic()>=deadline:raise
            time.sleep(.2)
    g=snap()["users"]
    check(len(g)==1 and g[0]["id"]==10 and "quota_raw_limit" not in g[0],"mixed user eligible in compatible mode without quota reservation")
    scoped("/snapshot",{"nonce":secrets.token_hex(16),"billing":True,"reset_drain":True},409)
    native("report",{"traffic":{"10":[10,10]},"alive":{"10":["192.0.2.10"]}})
    def devices(ips,expected=200):
        return scoped("/devices",{"rows":[{"user_id":10,"grant_id":g[0]["grant_id"],"ips":ips}]},expected)
    check(devices(["192.0.2.10","::ffff:192.0.2.10","2001:db8::1"])["devices"]==
        [{"user_id":10,"ips":["192.0.2.10","2001:db8::1"]}],"native Redis IP dedup across VLESS and Snell")
    check(native("alivelist")["alive"]=={"10":2},"native alivelist sees Snell devices")
    devices(["not-an-ip"],422)
    scoped("/devices",{"rows":[{"user_id":1,"grant_id":g[0]["grant_id"],"ips":["192.0.2.3"]}]},409)
    check(devices([])["devices"]==[{"user_id":10,"ips":["192.0.2.10"]}],"explicit Snell cleanup preserves native VLESS IP")
    check(native("alivelist")["alive"]=={"10":1},"original native device count after cleanup")
    check(snap()["users"]==g,"native debit retains valid Snell authorization")
    req={"report_id":secrets.token_hex(16),"rows":[row(10,10,10)],"grants":{"10":g[0]["grant_id"]},"isolate":True}
    check(scoped("/settle",req)["charged"] and scoped("/settle",req)["status"]=="duplicate","mixed Snell debit and lost ACK are idempotent")
    check(snap()["users"]==g,"same account remains below shared quota")
    final=dict(req,report_id=secrets.token_hex(16),rows=[row(10,5,5)])
    check(scoped("/settle",final)["charged"],"Snell exhausts remaining native quota")
    check(snap()["users"]==[],"Snell snapshot sees shared quota exhausted")
    devices(["192.0.2.50"],409)
    check(devices([])["devices"]==[],"revoked grant may clear own state but cannot add IPs")
    users=native("user")
    check(users=={"users":[]} or isinstance(users,dict) and users.get("users")==[],"native VLESS authorization sees same exhausted quota")
    print("PASS actual original native VLESS HTTP report and Snell settlement share quota",flush=True)
    sys.exit(0)

if BARRIER_MODE:
    tokens = f["scope_tokens"]
    def scoped(i, route, data, expected=200):
        return call(NODE + route, tokens[i], dict(data, node_id=12+i), expected)
    def snap(i, drain=True, expected=200):
        return scoped(i, "/snapshot", {"nonce":secrets.token_hex(16),"billing":True,"reset_drain":drain}, expected)
    def users(s):
        return {u["id"]:u["grant_id"] for u in s["users"]}
    def charge(i, uid, grant, up, down):
        req={"report_id":secrets.token_hex(16),"rows":[row(uid,up,down)],"grants":{str(uid):grant},"isolate":True}
        return req, scoped(i,"/settle",req)
    def reset(expected):
        return call(ADMIN+"/traffic-reset/reset-user",f["admin_token"],{"user_id":4},expected)
    def status(token=None, expected=200):
        return call(ADMIN+"/snell/native/reset/status?user_id=4",token or f["admin_token"],expected=expected)
    def ack(i,t,expected=200):
        return scoped(i,"/drain/ack",{k:t[k] for k in ("request_id","grant_id","revision")},expected)
    deadline=time.monotonic()+30
    while True:
        try:
            call(NODE+"/inventory",None,{},401)
            break
        except urllib.error.URLError:
            if time.monotonic()>=deadline:raise
            time.sleep(.2)
    snap(0,False,409)
    before=[users(snap(i)) for i in range(2)]
    check(all(set(u)=={4,5} for u in before),"two independent scope snapshots")
    charge(0,4,before[0][4],4,4)  # weighted 5,5
    charge(1,4,before[1][4],2,3)  # weighted 4,6
    charge(1,5,before[1][5],1,1)
    check(reset(409)["status"]=="reset_pending","real native reset defers")
    status(f["ordinary_token"],403)
    state=status()
    check(state["pending"] and state["remaining"]==2 and state["generation_matches"],"administrator sees both participants")
    s=[snap(i) for i in range(2)]
    check(all(users(s[i])=={5:before[i][5]} for i in range(2)),"both scopes freeze only affected user")
    t=[s[i]["drain_targets"][0] for i in range(2)]
    ack(0,t[1],409)
    ack(0,t[0])
    check(status()["remaining"]==1 and reset(409)["status"]=="reset_pending","offline second scope prevents reset")
    late,receipt=charge(0,4,before[0][4],1,4)  # weighted 1,5 => totals 10,16
    check(receipt["charged"],"late old-period report settles during barrier")
    ack(0,t[0],409)
    t[0]=snap(0)["drain_targets"][0]
    ack(0,t[0])
    check(scoped(0,"/settle",late)["status"]=="duplicate" and status()["remaining"]==1,"lost receipt retry does not invalidate ACK")
    ack(1,t[1])
    check(status()["remaining"]==0,"both scopes confirmed")
    reset(200)
    check(not status()["pending"],"actual native reset completed")
    new=[users(snap(i)) for i in range(2)]
    check(all(new[i][4]!=before[i][4] and new[i][5]==before[i][5] for i in range(2)),"fresh epoch and unaffected user")
    charge(0,4,new[0][4],4,4)
    ack(0,t[0])
    print("PASS real two-scope Laravel HTTP reset barrier",flush=True)
    sys.exit(0)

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
call(route, f["admin_token"], dict(decision, adjustment=[]), 422)
call(route, f["admin_token"], dict(decision, action="adjusted"), 422)
call(route, f["admin_token"], dict(decision, action="adjusted", adjustment={"policy_hash":"0"*64,"rate_units":200,"upload":2,"download":3}), 409)
check(True, "adjustment parameter and fixed grant rejection")
review = call(route, f["admin_token"], decision)
again = call(route, f["admin_token"], decision)
check(review["id"] == again["id"] and review["operator_id"] == 3, "real admin historical decision and retry")
call(route, f["admin_token"], dict(decision, reason="changed"), 409)
check(monthly("user", 1) == {"upload": 18, "download": 26}, "historical and current native statistics")
check(monthly("user", 2) == {"upload": 14, "download": 18}, "other user statistics unchanged")
check(monthly("server", 11) == {"upload": 16, "download": 22}, "raw native node statistics")
check(settle(late) == evidence, "isolated receipt immutable after administrator resolution")
