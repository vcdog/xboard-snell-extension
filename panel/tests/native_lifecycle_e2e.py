#!/usr/bin/env python3
"""Real native order and entitlement lifecycle in isolated Laravel CI only."""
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
    raise SystemExit("isolated lifecycle CI only")
path = Path(sys.argv[1]).resolve()
if path.parent != Path(os.environ["RUNNER_TEMP"]).resolve() or path.stat().st_mode & 0o077:
    raise SystemExit("unsafe fixture")
f = json.loads(path.read_text())
BASE = "http://127.0.0.1:18087/api"
ADMIN = "/v2/xse-ci-admin"
NODE = "/v2/server/snell/native"
USER = "/v1/user"

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
def call(route, token=None, data=None, expected=200):
    headers = {"Accept":"application/json"}
    if token:
        headers["Authorization"]="Bearer "+token
    if data is not None:
        headers["Content-Type"]="application/json"
    req=urllib.request.Request(BASE+route,headers=headers,
        data=None if data is None else json.dumps(data).encode())
    try:
        response=opener.open(req,timeout=5)
    except urllib.error.HTTPError as e:
        response=e
    with response:
        status=response.status
        body=response.read(524289)
    if status != expected:
        # Report only the native public error message; do not expose fixture
        # credentials, order IDs, full response bodies or exception traces.
        try:
            message=json.loads(body).get("message","")
            message=str(message).replace("\\n"," ").replace("\\r"," ")[:240]
            for value in [f["admin_token"],f["user_token"],f["native_token"],*f["scope_tokens"]]:
                message=message.replace(value,"[redacted]")
        except (ValueError,AttributeError):
            message="non-JSON response"
        raise AssertionError(f"{route.split('?')[0]} returned {status}, expected {expected}: {message}")
    if len(body)>524288:
        raise AssertionError("oversized response")
    return json.loads(body)

def check(ok,label):
    if not ok:
        raise AssertionError(label)
    print("PASS "+label,flush=True)

def admin(route,data=None,expected=200):
    return call(ADMIN+route,f["admin_token"],data,expected)
def state():
    return admin("/user/getUserInfoById?id=12")["data"]
def balance(u,d,count):
    s=state()
    check((int(s["u"]),int(s["d"]),int(s["reset_count"]))==(u,d,count),
        "native balance/reset count "+str((u,d,count)))
    return s
def buy(plan,period):
    # Actual user order creation and actual native paid/open job. No
    # external gateway or fabricated payment callback is used in CI.
    trade=call(USER+"/order/save",f["user_token"],{"plan_id":plan,"period":period})["data"]
    check(isinstance(trade,str) and len(trade)>=16,"native order created")
    check(admin("/order/paid",{"trade_no":trade})["data"] is True,"native order paid/open")
    q=urllib.parse.urlencode({"trade_no":trade})
    check(call(USER+"/order/check?"+q,f["user_token"])["data"]==3,"native order completed")
def scoped(i,route,data,expected=200):
    return call(NODE+route,f["scope_tokens"][i],dict(data,node_id=21+i),expected)
def snap(i):
    return scoped(i,"/snapshot",{"nonce":secrets.token_hex(16),"billing":True})["users"]
def one(i):
    users=snap(i)
    check(len(users)==1 and users[0]["id"]==12,"native entitlement scope "+str(i))
    return users[0]
def charge(i,g,u,d):
    req={"report_id":secrets.token_hex(16),"rows":[{"user_id":12,"upload":u,"download":d}],
         "grants":{"12":g["grant_id"]},"isolate":True}
    return req,scoped(i,"/settle",req)
def native(route,data=None):
    q=urllib.parse.urlencode({"node_id":23,"token":f["native_token"]})
    return call("/v2/server/"+route+"?"+q,data=data)

deadline=time.monotonic()+30
while True:
    try:
        call(NODE+"/inventory",None,{},401)
        break
    except urllib.error.URLError:
        if time.monotonic()>=deadline:
            raise
        time.sleep(.2)
check(snap(0)==[] and snap(1)==[],"unsubscribed account not admitted")
buy(6,"month_price")
s=balance(0,0,1)
g=one(0)
check(snap(1)==[] and s["plan_id"]==6 and s["group_id"]==14 and int(s["transfer_enable"])==1073741824 and
      g["speed_limit"]==100 and g["device_limit"]==2,"purchase uses native plan/group/quota/limits")
old_exp=s["expired_at"]
r,receipt=charge(0,g,3,5)
check(receipt["charged"],"first period settles")
balance(6,10,1)
buy(6,"month_price")
s=balance(6,10,1)
check(s["expired_at"]>old_exp and one(0)["grant_id"]==g["grant_id"],"same-plan renewal keeps quota and grant")
buy(7,"month_price")
s=balance(6,10,1)
h=one(1)
check(snap(0)==[] and s["plan_id"]==7 and s["group_id"]==15 and h["grant_id"]!=g["grant_id"] and
      h["speed_limit"]==200 and h["device_limit"]==3,"native plan change updates groups and limits")
check(charge(0,g,1,1)[1]["status"]=="isolated","late old-group traffic isolated")
check(scoped(0,"/settle",r)["status"]=="duplicate","old-group exact receipt retry remains idempotent")
native_users=native("user")["users"]
check(len(native_users)==1 and native_users[0]["id"]==12,"original VLESS shares new native entitlement")
check(charge(1,h,2,4)[1]["charged"],"new plan charged")
native("report",{"traffic":{"12":[2,2]}})
balance(12,20,1)
buy(7,"reset_price")
balance(0,0,2)
j=one(1)
check(j["grant_id"]!=h["grant_id"] and charge(1,h,1,1)[1]["status"]=="isolated","native purchased reset rotates grant and isolates late bytes")
check(charge(1,j,1,1)[1]["charged"],"new reset epoch charged")
balance(2,2,2)
admin("/traffic-reset/reset-user",{"user_id":12})
balance(0,0,3)
k=one(1)
check(k["grant_id"]!=j["grant_id"] and charge(1,k,4,5)[1]["charged"],"native manual reset rotates epoch")
balance(8,10,3)
buy(7,"onetime_price")
s=balance(0,0,4)
l=one(1)
check(s["expired_at"] is None and l["grant_id"]!=k["grant_id"] and charge(1,l,2,3)[1]["charged"],"native one-time purchase resets into lifetime entitlement")
balance(4,6,4)
buy(7,"month_price")
s=balance(0,0,5)
m=one(1)
check(s["expired_at"]>int(time.time()) and m["grant_id"]!=l["grant_id"] and charge(1,m,3,4)[1]["charged"],"native lifetime-to-period purchase resets correctly")
s=balance(6,8,5)
expiry=s["expired_at"]
admin("/user/update",{"id":12,"banned":True})
check(snap(1)==[] and native("user")["users"]==[],"native ban revokes both protocols")
admin("/user/update",{"id":12,"banned":False})
check(one(1)["grant_id"]==m["grant_id"],"unban restores same billing period")
admin("/user/update",{"id":12,"expired_at":int(time.time())-60})
check(snap(1)==[] and native("user")["users"]==[],"native expiry revokes both protocols")
admin("/user/update",{"id":12,"expired_at":expiry})
check(one(1)["grant_id"]==m["grant_id"],"same-kind expiry extension restores same grant")
admin("/user/resetSecret",{"id":12})
z=one(1)
check(z["uuid"]!=m["uuid"] and z["grant_id"]!=m["grant_id"] and charge(1,m,1,1)[1]["status"]=="isolated",
    "native credential reset rotates grant and isolates stale traffic")
check(charge(1,z,1,2)[1]["charged"],"new credential settles")
balance(8,12,5)
print("PASS complete native-compatible original order lifecycle",flush=True)
