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

# C3: ordinary paid users (including ID 15 outside the old synthetic list)
# receive distinct keys through their original native subscription address.
machine=call("/api/v2/xse-ci-admin/server/machine/save",f["admin_token"],{"name":"C3 network fixture"})["data"]["id"]
scope=admin("/scope/create",{"name":"C3 normal subscription","kind":"machine","native_machine_id":machine})
sid,token=scope["scope_id"],scope["token"]
draft={"scope_id":sid,"name":"C3 normal network","host":"c3.example.invalid","port":48319,"version":6,
       "mode":"default","group_ids":[16],"rate":1,"network_mode":True}
nid=admin("/create",draft)["node_id"]
state(1,"enable")
publish(2,"publish",409)
def normal_sub(flag,ordinary=False,extra=None):
    t=f["ordinary_subscription_token"] if ordinary else f["subscription_token"]
    return call("/s/"+urllib.parse.quote(t,safe="")+"?"+urllib.parse.urlencode(dict({"flag":flag},**(extra or {}))),raw=True)
def network_snapshot(expected_ids):
    nonce=secrets.token_hex(16)
    s=node("/snapshot",{"nonce":nonce,"billing":True,"network_contract":1})
    check(s["network_subscription_ready"] and [u["id"] for u in s["users"]]==expected_ids,"C3 native group authorization outside synthetic list")
    return s
def ack(s,ids,expected=200):
    return node("/network/ready",{"nonce":s["nonce"],"user_ids":ids},expected)
def key(s,uid):
    u=next(u for u in s["users"] if u["id"]==uid)
    return hmac.new(bytes.fromhex(s["derivation_key"]),f"xboard-snell/psk/v1:{nid}:{uid}:{u['uuid']}".encode(),hashlib.sha256).hexdigest()
s=network_snapshot([14,15]);ack(s,[14,99999],409);ack(s,[14,15])
check(key(s,14) not in normal_sub("meta"),"C3 no subscription without explicit publication")
publish(2,"publish")
# Publication revision changes the readiness key; old ACK cannot survive it.
ack(s,[14,15],409)
s=network_snapshot([14,15]);ack(s,[14,15])
a,b=key(s,14),key(s,15)
x,y=normal_sub("meta"),normal_sub("meta",True)
check(a in x and b not in x and b in y and a not in y and s["derivation_key"] not in x+y,"C3 native subscription distinct credentials without preview flags")
check(a in normal_sub("surge") and a not in normal_sub("v2ray") and a not in normal_sub("meta",extra={"types":"vless"}) and a not in normal_sub("meta",extra={"snell":"0"}),"C3 protocol selection, native types and opt-out respected")
report={"node_id":nid,"report_id":secrets.token_hex(16),"rows":[{"user_id":15,"upload":2,"download":3}],"grants":{"15":next(u["grant_id"] for u in s["users"] if u["id"]==15)},"isolate":True}
check(call(NODE+"/settle",token,report)["charged"] and call(NODE+"/settle",token,report)["status"]=="duplicate","C3 ordinary user shared native ledger and idempotent replay")
ack(s,[])
check(a not in normal_sub("meta") and b not in normal_sub("meta",True),"C3 readiness revocation removes both credentials")
s=network_snapshot([14,15]);ack(s,[14,15])
publish(3,"unpublish")
check(a not in normal_sub("meta"),"C3 unpublish retains settlement but removes subscription")
state(4,"stop");state(5,"retire")
check(call(NODE+"/settle",token,report)["status"]=="duplicate","C3 retirement preserves paid receipt replay")
# Per-node managed UDP is negotiated with a capable node before export.
nid=admin("/create",dict(draft,name="UDP pilot",port=48325,udp_relay=True))["node_id"]
state(1,"enable")
def udp_snapshot():
    return node("/snapshot",{"nonce":secrets.token_hex(16),"billing":True,"network_contract":1,"udp_contract":1})
legacy=network_snapshot([14,15])
check("udp_relay" not in legacy,"old strict decoder sees no new UDP snapshot field")
ack(legacy,[14,15]);publish(2,"publish")
s=udp_snapshot()
check(s["udp_relay"] is True,"opted-in UDP offered only through negotiated contract")
ack(s,[14,15],409)
node("/network/ready",{"nonce":s["nonce"],"user_ids":[14,15],"udp_relay":True})
entry=next(line for line in normal_sub("surge").splitlines() if "UDP pilot" in line)
check("reuse=false, tfo=false" in entry and "udp-relay=" not in entry,"Surge UDP export preserves connection settings")
row=next(n for n in admin("/index")["nodes"] if n["node_id"]==nid)
check(row["udp_relay"] is True and row["udp_relay_active"] is True,"catalog follows node UDP acknowledgement")
result=admin("/udp",{"scope_id":sid,"node_id":nid,"revision":3,"udp_relay":False})
check(result["revision"]==4 and result["udp_relay_active"] is False,"existing used node can disable UDP independently")
check("udp_relay" not in udp_snapshot(),"disabling UDP removes the next runtime offer")
node("/network/ready",{"nonce":s["nonce"],"user_ids":[14,15],"udp_relay":True},409)
s=network_snapshot([14,15]);ack(s,[14,15])
entry=next(line for line in normal_sub("surge").splitlines() if "UDP pilot" in line)
check("udp-relay=false" in entry,"UDP disabled subscription follows a fresh acknowledgement")
state(4,"stop");state(5,"retire")
# Native group 17 has no eligible product user.
other=admin("/create",dict(draft,name="C3 wrong group",host="c3-other.example.invalid",port=48320,group_ids=[17]))["node_id"]
nid=other
state(1,"enable");s=network_snapshot([]);ack(s,[]);publish(2,"publish",409)
state(2,"stop");state(3,"retire")
print("PASS C3 ordinary native subscription, group eligibility, credential isolation and receipt replay",flush=True)

# C4: normal network ShadowTLS uses an explicit local TLS backend, not
# the old local echo destination. Real wire/runtime CI is a separate test.
machine=call("/api/v2/xse-ci-admin/server/machine/save",f["admin_token"],{"name":"C4 network TLS fixture"})["data"]["id"]
scope=admin("/scope/create",{"name":"C4 wrapped scope","kind":"machine","native_machine_id":machine})
sid,token=scope["scope_id"],scope["token"]
draft={"scope_id":sid,"name":"C4 network wrapped","host":"c4.example.invalid","port":48321,"version":6,"mode":"default",
       "group_ids":[16],"rate":1,"network_mode":True}
nid=admin("/create",draft)["node_id"]
policy={"handshake_port":44443,"sni":"tls.example.invalid"}
change={"scope_id":sid,"node_id":nid,"revision":1,"shadowtls_enabled":True,"network_transport":True,**policy}
admin("/transport/draft",dict(change,target_port=44444),422)
admin("/transport/draft",dict(change,handshake_port=48321),409)
admin("/transport/draft",change)
state(2,"enable")
check(call(NODE+"/inventory",token,{"network_contract":1})["nodes"]==[],"C4 legacy plain network client cannot admit wrapped node")
check(call(NODE+"/inventory",token,{"network_contract":1,"network_shadowtls":dict(policy,sni="wrong.example.invalid")})["nodes"]==[],"C4 mismatched operator TLS policy cannot admit")
inv=call(NODE+"/inventory",token,{"network_contract":1,"network_shadowtls":policy})
check(inv["nodes"]==[nid] and inv["transport_contract"]==2,"C4 matching normal-network wrapped inventory")
node("/snapshot",{"nonce":secrets.token_hex(16),"billing":True,"network_contract":1},409)
def wrapped_snapshot():
    return node("/snapshot",{"nonce":secrets.token_hex(16),"billing":True,"network_contract":1,"network_shadowtls":policy})
s=wrapped_snapshot()
check(s["transport_contract"]==2 and s["shadowtls"]["network"] and s["shadowtls"]["sni"]==policy["sni"] and "target_port" not in s["shadowtls"] and s["network_subscription_ready"],
      "C4 actual snapshot supplies fixed TLS backend, never local echo route")
ack(s,[14,15]);publish(3,"publish")
s=wrapped_snapshot();ack(s,[14,15]);a,b=key(s,14),key(s,15);outer=s["shadowtls"]["password"]
x,y=normal_sub("meta"),normal_sub("meta",True)
check(a in x and b not in x and b in y and a not in y and outer in x and outer in y and outer not in [a,b] and "shadow-tls" in x and policy["sni"] in x,
      "C4 original subscription carries wrapped profiles and distinct inner credentials")
check(s["derivation_key"] not in x+y,"C4 derivation key never published")
# A previously published wrapper must not silently turn into a plain profile
# when an operator changes transport through audited Machine maintenance.
op=admin("/maintenance/begin",{"scope_id":sid,"action":"transport","source_node_id":nid,"source_revision":4,
    "shadowtls_enabled":False,"network_transport":True})
check(a not in normal_sub("meta"),"C4 maintenance immediately fences wrapped publication")
ch=call(NODE+"/maintenance/check",token,{})
call(NODE+"/maintenance/ack",token,{"challenge":ch["challenge"],"nodes":[
    {"node_id":n,"pending_reports":0,"blocked_grants":0,"capture_sequence":1,"digest":"d"*64} for n in ch["node_ids"]]})
done=admin("/maintenance/finish",{"scope_id":sid,"id":op["id"]})
check(done["state"]=="completed" and done["revision"]==5 and not done["shadowtls"]["enabled"],"C4 audited transport change")
s=network_snapshot([14,15]);ack(s,[14,15])
check(a not in normal_sub("meta"),"C4 fresh readiness cannot silently republish changed transport")
publish(5,"publish");s=network_snapshot([14,15]);ack(s,[14,15])
plain=normal_sub("meta")
check(a in plain and outer not in plain,"C4 explicit publication delivers new plain transport")
state(6,"stop");check(a not in normal_sub("meta"),"C4 stop removes profile")
state(7,"retire")
print("PASS C4 normal-network ShadowTLS contract and subscription gates",flush=True)
