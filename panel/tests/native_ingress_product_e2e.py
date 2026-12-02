#!/usr/bin/env python3
"""Actual native Laravel subscription publication gates (no production deployment)."""
import json
import os
import secrets
import sys
import urllib.error
import urllib.request
import urllib.parse
from pathlib import Path

if os.environ.get("GITHUB_ACTIONS")!="true" or os.environ.get("XSE_PRODUCT_HTTP_CI")!="1":
    raise SystemExit("isolated ingress fixture only")
path=Path(sys.argv[1]).resolve()
if path.parent!=Path(os.environ["RUNNER_TEMP"]).resolve() or path.stat().st_mode & 0o077:
    raise SystemExit("unsafe fixture")
f=json.loads(path.read_text())
BASE="http://127.0.0.1:18088"
ADMIN="/api/v2/xse-ci-admin/snell/product"
NODE="/api/v2/server/snell/native"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):
        return None
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
def call(route,token=None,data=None,expected=200,raw=False):
    headers={"Accept":"application/json"}
    if token: headers["Authorization"]="Bearer "+token
    if data is not None: headers["Content-Type"]="application/json"
    req=urllib.request.Request(BASE+route,headers=headers,data=None if data is None else json.dumps(data).encode())
    try: res=opener.open(req,timeout=5)
    except urllib.error.HTTPError as e: res=e
    with res:
        body=res.read(1048577)
        if res.status!=expected: raise AssertionError(f"HTTP {res.status} expected {expected}")
        if len(body)>1048576: raise AssertionError("oversized")
        if raw:
            if "snell_preview=1" in route and "no-store" not in res.headers.get("Cache-Control",""):
                raise AssertionError("preview response must not be cached")
            return body.decode()
    return json.loads(body)
def admin(route,data=None,expected=200):
    return call(ADMIN+route,f["admin_token"],data,expected)
def check(ok,label):
    if not ok: raise AssertionError(label)
    print("PASS "+label,flush=True)

scope=admin("/scope/create",{"name":"isolated ingress CI","kind":"node"})
sid,token=scope["scope_id"],scope["token"]
draft={"scope_id":sid,"name":"private ingress fixture","host":"8.8.8.8","port":48103,"version":6,
    "mode":"default","group_ids":[16],"rate":1,"ingress_preview":True}
admin("/create",draft,422)
draft["host"]="10.20.30.40"
nid=admin("/create",draft)["node_id"]
def state(rev,action,expected=200):
    return admin("/state",{"scope_id":sid,"node_id":nid,"revision":rev,"action":action},expected)
def publish(rev,action,expected=200):
    return admin("/publication",{"scope_id":sid,"node_id":nid,"revision":rev,"action":action},expected)
def node(route,data,expected=200):
    return call(NODE+route,token,dict(data,node_id=nid),expected)
def sub(flag,preview=True,ordinary=False):
    t=f["ordinary_subscription_token"] if ordinary else f["subscription_token"]
    args={"flag":flag,"snell":"1"}
    if preview: args["snell_preview"]="1"
    return call("/s/"+urllib.parse.quote(t,safe="")+"?"+urllib.parse.urlencode(args),raw=True)

state(1,"enable")
publish(2,"publish",409)
check("private ingress fixture" not in sub("meta"),"not published before readiness")
node("/snapshot",{"nonce":secrets.token_hex(16),"billing":True},409)
node("/snapshot",{"nonce":secrets.token_hex(16),"billing":True,"ingress_ip":"10.20.30.41"},409)
nonce=secrets.token_hex(16)
s=node("/snapshot",{"nonce":nonce,"billing":True,"ingress_ip":"10.20.30.40"})
check(s["ingress_ip"]=="10.20.30.40" and [u["id"] for u in s["users"]]==[14],"separately approved private snapshot")
node("/ingress/ready",{"nonce":secrets.token_hex(16),"listen_ip":"10.20.30.40","user_ids":[14]},409)
node("/ingress/ready",{"nonce":nonce,"listen_ip":"10.20.30.40","user_ids":[15]},409)
node("/ingress/ready",{"nonce":nonce,"listen_ip":"10.20.30.40","user_ids":[14]})
publish(2,"publish")
surge=sub("surge")
meta=sub("meta")
import hmac,hashlib
u=s["users"][0]
psk=hmac.new(bytes.fromhex(s["derivation_key"]),f"xboard-snell/psk/v1:{nid}:14:{u['uuid']}".encode(),hashlib.sha256).hexdigest()
check(psk in surge and psk in meta and "reuse=false" in surge and "udp: false" in meta and
      s["derivation_key"] not in surge and s["derivation_key"] not in meta,"native Surge and Mihomo preview format uses only independent PSK")
check(psk not in sub("meta",preview=False) and psk not in sub("meta",ordinary=True),"default and excluded native user never see preview credential")
node("/ingress/ready",{"nonce":nonce,"listen_ip":"10.20.30.40","user_ids":[]})
check(psk not in sub("meta"),"revoked readiness immediately removes test subscription")
node("/ingress/ready",{"nonce":nonce,"listen_ip":"10.20.30.40","user_ids":[14]},409)
nonce=secrets.token_hex(16)
node("/snapshot",{"nonce":nonce,"billing":True,"ingress_ip":"10.20.30.40"})
node("/ingress/ready",{"nonce":nonce,"listen_ip":"10.20.30.40","user_ids":[14]})
check(psk in sub("meta"),"fresh applied snapshot restores explicit publication")
publish(3,"unpublish")
check(psk not in sub("meta"),"manual unpublish removes preview")
publish(4,"publish")
state(5,"stop")
check(psk not in sub("meta"),"stop clears publication and readiness")
node("/ingress/ready",{"nonce":nonce,"listen_ip":"10.20.30.40","user_ids":[14]},409)
state(6,"retire")
print("PASS actual native subscription gate and lifecycle; separate runtime fixture verifies wire readiness",flush=True)
