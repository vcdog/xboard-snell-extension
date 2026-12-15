#!/usr/bin/env python3
"""Native Machine identity + managed Snell admission; disposable Laravel CI only."""
import json
import os
import secrets
import socket
import base64
import struct
import time
import subprocess
import sys
import urllib.error
import urllib.request
from pathlib import Path

if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("XSE_PRODUCT_HTTP_CI") != "1":
    raise SystemExit("isolated product CI only")
path = Path(sys.argv[1]).resolve()
if path.parent != Path(os.environ["RUNNER_TEMP"]).resolve() or path.stat().st_mode & 0o077:
    raise SystemExit("unsafe fixture")
fixture = json.loads(path.read_text())
BASE = "http://127.0.0.1:18088/api/v2"
ADMIN = "/xse-ci-admin"
NODE = "/server/snell/native"

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
def call(route, token, data=None, expected=200, watch=None):
    req = urllib.request.Request(BASE+route, headers={"Authorization":"Bearer "+token,
        "Accept":"application/json", "Content-Type":"application/json"},
        data=None if data is None else json.dumps(data).encode())
    try:
        res = opener.open(req, timeout=5)
    except urllib.error.HTTPError as e:
        res = e
    with res:
        body = res.read(524289)
        if watch is not None:
            assert res.headers.get_all("X-Snell-Watch")==[watch], "unexpected Watch discovery policy"
        if route.endswith("/machine/credential") and res.status == 200:
            assert "no-store" in res.headers.get("Cache-Control","") and "private" in res.headers.get("Cache-Control","")
        if res.status != expected:
            raise AssertionError(f"{route.split('?')[0]}: HTTP {res.status}, expected {expected}")
    if len(body)>524288:
        raise AssertionError("oversized response")
    return json.loads(body)

def admin(route, data=None, expected=200):
    return call(ADMIN+route,fixture["admin_token"],data,expected)
def check(ok,label):
    if not ok:
        raise AssertionError(label)
    print("PASS "+label,flush=True)

call(ADMIN+"/snell/product/context?kind=machine",fixture["ordinary_token"],expected=403)
machine = admin("/server/machine/save",{"name":"isolated native Machine CI"})["data"]["id"]
context=admin("/snell/product/context?kind=machine&limit=100")
check(any(row["id"]==machine and row["is_active"] for row in context["items"]) and
      all("token" not in row for row in context["items"]),"product UI native machine catalog excludes credentials")
check(any(row["id"]==16 for row in admin("/snell/product/context?kind=group")["items"]),"product UI native group catalog")
admin("/snell/product/scope/create",{"name":"invalid machine scope","kind":"machine"},422)
scope_data = {"name":"managed machine fixture","kind":"machine","native_machine_id":machine}
scope = admin("/snell/product/scope/create",scope_data)
sid, token = scope["scope_id"], scope["token"]
credential="/snell/product/machine/credential"
identity={"machine_id":machine,"scope_id":sid}
call(ADMIN+credential,fixture["ordinary_token"],identity,403)
admin(credential,dict(identity,scope_id=sid+1),409)
check(admin(credential,identity)==dict(identity,token=token,snell_enabled=True),
      "bound admin reveal returns the existing Snell credential without rotating")
admin("/snell/native/enable",{"scope_id":sid,"enabled":True},409)
scope_row=next(row for row in admin("/snell/product/context?kind=scope")["items"] if row["id"]==sid)
check(scope_row["enabled"] is True and scope_row["native_machine_id"]==machine,
      "Machine scope is enabled for bootstrap before child nodes exist")
empty_inventory=call(NODE+"/inventory",token,{})
scope_row=next(row for row in admin("/snell/product/context?kind=scope")["items"] if row["id"]==sid)
check(empty_inventory["nodes"]==[] and scope_row["last_seen"]>0,
      "Machine heartbeat works before first Snell node is configured")
check(any(row["id"]==sid and row["native_machine_id"]==machine for row in admin("/snell/product/context?kind=scope")["items"]),
      "managed scope catalog available without token hash")
check(scope["native_machine_id"]==machine,"native Machine reused, distinct scope credential")
admin("/snell/native/scope/create",scope_data,409)
admin("/snell/native/scope/create",dict(scope_data,kind="node"),422)
admin("/snell/native/scope/create",dict(scope_data,native_machine_id=2147483647),409)
def draft(port,host):
    return {"scope_id":sid,"name":"machine node","host":host,"port":port,
        "version":6,"mode":"default","group_ids":[16],"rate":1}
def create(port,host,expected=200):
    return admin("/snell/product/create",draft(port,host),expected)
def state(n,rev,action,expected=200):
    return admin("/snell/product/state",{"scope_id":sid,"node_id":n,"revision":rev,"action":action},expected)
def node(route,data=None,expected=200):
    return call(NODE+route,token,{} if data is None else data,expected)
def snapshot(n,expected=200):
    return node("/snapshot",{"node_id":n,"nonce":secrets.token_hex(16),"billing":True},expected)

a=create(48101,"machine-a.example.invalid")["node_id"]
create(48101,"machine-alias.example.invalid",409)
admin("/snell/native/node/create",draft(48102,"machine-bypass.example.invalid"),409)
state(a,1,"enable")
b=create(48102,"machine-b.example.invalid")["node_id"]
admin("/snell/product/edit",{"scope_id":sid,"node_id":b,"revision":1,"name":"machine second edited",
    "group_ids":[16],"version":5,"mode":"default","rate":1})
state(b,2,"enable")
inv=node("/inventory")
check(inv["nodes"]==[a,b] and inv["scope_id"]==sid and inv["kind"]=="machine" and inv["native_machine_id"]==machine,
      "two independently managed nodes, verified native Machine identity and unique ports")
g=snapshot(a)["users"]
check(len(g)==1 and g[0]["id"]==14,"native group and synthetic billing allowlist retained")
check(snapshot(b)["version"]==5,"independent node configuration")
runtime={"node_id":a,"online_users":2,"connections":3}
node("/runtime/report",dict(runtime,connections=1),422)
node("/runtime/report",dict(runtime,node_id=2147483647),404)
check(node("/runtime/report",runtime)["node_id"]==a,"authenticated actual-runtime sample accepted")
rows=admin("/snell/product/index?limit=100")["nodes"]
observed=next(n["runtime"] for n in rows if n["node_id"]==a)
check(observed["online_users"]==2 and observed["connections"]==3 and next(n["runtime"] for n in rows if n["node_id"]==b) is None,"runtime separates observed counts from unknown")
node("/runtime/report",dict(runtime,online_users=0,connections=0))
observed=next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==a)
check(observed["online_users"]==0 and observed["connections"]==0,"zero actual sessions distinct from unavailable observation")
check(observed["metrics"] is None and observed["cache_ttl"]==45,"legacy telemetry does not invent native metrics")
m={"active_users":1,"active_connections":3,"total_users":4,"kernel_status":True}
v2=dict(runtime,metrics_version=2,metrics=m)
before_runtime=next(s for s in admin("/snell/product/context?kind=scope")["items"] if s["id"]==sid)["last_seen"]
node("/runtime/report",dict(v2,metrics=dict(m,active_users=3)),422)
node("/runtime/report",dict(v2,metrics=dict(m,active_connections=4)),422)
node("/runtime/report",dict(runtime,metrics_version=2),422)
node("/runtime/report",dict(v2,metrics=dict(m,kernel_status=False)),422)
reply=node("/runtime/report",v2)
check(reply["metrics_version"]==2 and 10<=reply["report_interval"]<=600 and reply["cache_ttl"]==max(300,reply["report_interval"]*3),"R4 native cadence and cache policy")
observed=next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==a)
check(observed["metrics"]==m and observed["online_users"]==2 and observed["connections"]==3,"R4 native metrics preserve IP users versus actual sessions and authorization")
load={"cpu_basis_points":1250,"mem_used":1024,"mem_total":2048,"disk_used":4096,"disk_total":8192,
      "component_cpu_basis_points":None,"component_rss_bytes":512,"child_processes":2}
node("/machine/runtime",{"machine_id":machine+1,"runtime":load},403)
node("/machine/runtime",{"machine_id":machine,"runtime":dict(load,mem_used=2049)},422)
check(node("/machine/runtime",{"machine_id":machine,"runtime":load})["machine_id"]==machine,"R4 independent supervisor load accepted")
ls=admin("/snell/product/machine/status?machine_id="+str(machine))["snell_load"]
check(ls["cpu_basis_points"]==1250 and ls["component_cpu_basis_points"] is None and ls["component_rss_bytes"]==512,"R4 host and component CPU/RSS remain distinct")
history_route="/snell/product/machine/history?machine_id="+str(machine)+"&range_hours="
call(ADMIN+history_route+"6",fixture["ordinary_token"],expected=403)
admin(history_route+"48",expected=422)
hist=admin(history_route+"6")
check(hist["machine_id"]==machine and hist["resolution_seconds"]==60 and hist["retention_hours"]==24 and
    len(hist["samples"])==1 and hist["samples"][0]["component_cpu_basis_points"] is None and
    hist["samples"][0]["component_rss_bytes"]==512,"R4.7 durable independent Machine history")
node("/machine/runtime",{"machine_id":machine,"runtime":dict(load,component_cpu_basis_points=0)})
h=admin(history_route+"1")["samples"]
check(1<=len(h)<=2 and h[-1]["component_cpu_basis_points"]==0,"R4.7 measured zero distinct from unknown CPU in history")
native_component={"cpu_basis_points":250,"rss_bytes":1048576,"processes":1}
node("/machine/runtime",{"machine_id":machine,"runtime":load,"native_component":dict(native_component,processes=0)},422)
node("/machine/runtime",{"machine_id":machine,"runtime":load,"native_component":native_component})
ls=admin("/snell/product/machine/status?machine_id="+str(machine))["snell_load"]
check(ls["native_component"]==native_component and ls["component_rss_bytes"]==512,"R4.7 native unit and Snell process metrics remain independent")
h=admin(history_route+"1")["samples"]
check(h[-1]["native_cpu_basis_points"]==250 and h[-1]["native_rss_bytes"]==1048576,"R4.7 native unit history retains CPU and RSS")
node("/machine/runtime",{"machine_id":machine,"runtime":load})
check(admin("/snell/product/machine/status?machine_id="+str(machine))["snell_load"]["native_component"] is None,
      "R4.7 unavailable or older native component sample does not retain stale latest metrics")
# Actual loopback Workerman WS, TLS termination is tested by the Go client
# fixture. Standard-library masked frames avoid installing another package.
def ws_open(query):
    sock=socket.create_connection(("127.0.0.1",18089),timeout=3)
    file=sock.makefile("rb")
    key=base64.b64encode(secrets.token_bytes(16)).decode()
    sock.sendall(("GET /api/v2/server/snell/native/watch?"+query+" HTTP/1.1\r\nHost: 127.0.0.1:18089\r\n"
        "Upgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Key: "+key+"\r\nAuthorization: Bearer "+token+"\r\n\r\n").encode())
    status=file.readline();assert b"101" in status,status
    while True:
        line=file.readline()
        if line in (b"",b"\r\n"):break
    return sock,file
def ws_read(file):
    raw=file.read(2)
    if len(raw)!=2:return None
    op=raw[0]&15;n=raw[1]&127
    if n==126:n=struct.unpack("!H",file.read(2))[0]
    if n==127:n=struct.unpack("!Q",file.read(8))[0]
    body=file.read(n)
    return json.loads(body) if op==1 else None
def ws_send(sock,obj):
    payload=json.dumps(obj,separators=(",",":")).encode()
    mask=secrets.token_bytes(4);n=len(payload)
    header=bytes([0x81,0x80|n]) if n<126 else bytes([0x81,0xfe])+struct.pack("!H",n)
    sock.sendall(header+mask+bytes(v^mask[i%4] for i,v in enumerate(payload)))
def communication():
    return admin("/snell/product/machine/status?machine_id="+str(machine))["communication"]
initial=communication()
check(initial["watch_enabled"] and initial["connected_nodes"]==0 and initial["eligible_nodes"]==2
      and initial["last_watch_at"] is None and initial["https_last_seen_at"]==before_runtime,
      "HTTPS telemetry alone does not establish a WebSocket")
sock,reader=ws_open("node_id="+str(a)+"&runtime=2")
try:
    check(ws_read(reader)["event"]=="ready","R4 actual Workerman v2 status handshake")
    online=communication()
    check(online["connected_nodes"]==1 and online["last_watch_at"] and online["eligible_nodes"]==2,
          "authenticated socket counted once before first telemetry")
    duplicate,second=ws_open("node_id="+str(a))
    try:
        check(ws_read(second)["event"]=="ready" and communication()["connected_nodes"]==1,
              "concurrent sockets count distinct nodes")
    finally:second.close();duplicate.close()
    ws_send(sock,{"event":"node.status","data":dict(v2,online_users=1,connections=2,metrics=dict(m,active_connections=2))})
    deadline=time.monotonic()+5
    while True:
        s=next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==a)
        if s and s.get("transport")=="websocket":break
        if time.monotonic()>deadline:raise AssertionError("Workerman runtime cache did not update")
        time.sleep(.1)
    check(s["online_users"]==1 and s["connections"]==2,"R4 WebSocket reaches same guarded runtime cache")
    ws_send(sock,{"event":"node.status","data":dict(v2,node_id=b)})
    while ws_read(reader) is not None:pass
    check(next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==b) is None,"R4 WS foreign node cannot write metrics")
finally:reader.close();sock.close()
deadline=time.monotonic()+3
while communication()["connected_nodes"]!=0:
    if time.monotonic()>deadline:raise AssertionError("socket did not close")
    time.sleep(.05)
check(communication()["last_watch_at"] is not None,"closed socket retains last activity only")
node("/runtime/report",v2)

check(next(s for s in admin("/snell/product/context?kind=scope")["items"] if s["id"]==sid)["last_seen"]==before_runtime,"telemetry does not renew Scope heartbeat")
subprocess.run(["php","panel/tests/native_http_fixture.php","verify-runtime","upstream-panel",str(path)],
    env=dict(os.environ,XSE_RUNTIME_TEST_NODE_ID=str(a)),check=True)

# Change policy while a real Workerman socket is active. The same scoped
# HTTPS client must still receive its normal billing snapshot in both modes.
watch_path="/snell/product/watch"
call(ADMIN+watch_path,fixture["ordinary_token"],{"enabled":False},403)
admin(watch_path,{"enabled":"false"},422)
admin(watch_path,{"enabled":False,"server_ws_enable":True},422)
def discovery(expected):
    data=call(NODE+"/snapshot",token,{"node_id":a,"nonce":secrets.token_hex(16),"billing":True},watch=expected)
    check(data["node_id"]==a and data["scope_id"]==sid and "watch" not in data,
          "Watch discovery preserves authenticated snapshot schema")
check(admin(watch_path)["worker_ready"],"Watch worker advertised its heartbeat")
discovery("1")
sock,reader=ws_open("node_id="+str(a))
try:
    check(ws_read(reader)["event"]=="ready","Watch active before disable")
    check(not admin(watch_path,{"enabled":False})["enabled"],"admin disabled Snell Watch")
    deadline=time.monotonic()+4
    while ws_read(reader) is not None:
        if time.monotonic()>deadline:raise AssertionError("disabled socket remained open")
    check(not communication()["watch_enabled"],"machine reflects disabled Watch")
    discovery("0")
finally:
    reader.close();sock.close()
    check(admin(watch_path,{"enabled":True})["enabled"],"re-enable without restarting worker")
discovery("1")
sock,reader=ws_open("node_id="+str(a))
try:
    check(ws_read(reader)["event"]=="ready","re-enabled Watch accepts same scoped node")
finally:reader.close();sock.close()
sort_path="/snell/product/sort"
native_rows=admin("/server/manage/getNodes")["data"]
ext_rows=admin("/snell/product/index?limit=100")["nodes"]
before={row["node_id"]:(row["revision"],row["state"],row["published"],row["traffic_upload"],row["traffic_download"]) for row in ext_rows}
order=[{"id":row["id"],"type":row["type"],"sort":row.get("sort"),"revision":None} for row in native_rows]
order += [{"id":row["node_id"],"type":"snell","sort":row.get("sort"),"revision":row["revision"]} for row in ext_rows if row["state"]!="retired"]
order.sort(key=lambda row:row["id"],reverse=True)
call(ADMIN+sort_path,fixture["ordinary_token"],{"nodes":order},403)
admin(sort_path,{"nodes":order[:-1]},409)
wrong=[dict(row) for row in order]
wrong[0]["type"]="wrong"
admin(sort_path,{"nodes":wrong},409)
check(admin(sort_path,{"nodes":order})["updated"]==len(order),"R4 mixed catalog sort is atomic")
admin(sort_path,{"nodes":order},409)
after_rows=admin("/snell/product/index?limit=100")["nodes"]
check(all(row["sort"]==next(i+1 for i,entry in enumerate(order) if entry["id"]==row["node_id"])
          for row in after_rows if row["state"]!="retired") and
      before=={row["node_id"]:(row["revision"],row["state"],row["published"],row["traffic_upload"],row["traffic_download"]) for row in after_rows},
      "R4 sorting preserves revision, visibility, lifecycle and traffic counters")
admin("/server/manage/update",{"id":a,"show":1},422)
admin("/server/manage/batchUpdate",{"ids":[a],"show":1},422)
check(all(n["native_machine_id"]==machine for n in admin("/snell/product/index")["nodes"] if n["node_id"] in (a,b)),
      "admin inventory identifies native Machine")
node_row=next(n for n in admin("/snell/product/index")["nodes"] if n["node_id"]==a)
check(node_row["snell_runtime_status"]==admin("/snell/product/machine/status?machine_id="+str(machine))["snell_runtime_status"]
      and node_row["native_machine_active"] and "machine_token_enc" not in node_row,"deployment uses the Snell heartbeat")
check(node_row["public_port"]==str(node_row["port"]) and node_row["traffic_upload"].isdigit() and node_row["traffic_download"].isdigit() and node_row["machine_admission_enabled"] is True and "sort" in node_row and "token" not in node_row,
      "R4 unified node catalog exposes native counter and endpoint metadata without credentials")
check(admin("/server/machine/nodes?machine_id="+str(machine))["data"]==[],
      "ordinary machine dispatcher has no extension bindings")
report={"node_id":a,"report_id":secrets.token_hex(16),"rows":[{"user_id":14,"upload":1,"download":1}],
    "grants":{"14":g[0]["grant_id"]},"isolate":True}
check(node("/settle",report)["charged"],"managed machine receipt recorded")
summary=node("/billing/summary",{"node_ids":[b,a]})
check(summary["scope_id"]==sid and summary["nodes"]==[
    {"node_id":a,"upload":1,"download":1},{"node_id":b,"upload":0,"download":0}] and
    summary["period_end"]>summary["period_start"] and bool(summary["timezone"]),
    "scope-bound monthly native statistics distinguish nodes")
check(node("/billing/summary",{"node_ids":[b,a],"month":summary["month"]})==summary,
    "explicit month equals default month")
for invalid_month in ("2026-13","1999-01","2026-1","2026-00","2026-12-01",""):
    node("/billing/summary",{"node_ids":[a],"month":invalid_month},422)
node("/billing/summary",{"node_ids":[a,2147483647]},404)
node("/billing/summary",{"node_ids":[a,a]},422)
call(NODE+"/billing/summary",secrets.token_hex(32),{"node_ids":[a]},403)
receipt=node("/settle",report)
pending={"node_id":a,"report_id":report["report_id"],"digest":receipt["digest"]}
audit=node("/billing/reconcile",{"node_ids":[b,a],"month":summary["month"],"pending_reports":[pending]})
check(audit["status"]=="balanced" and audit["nodes"][0]["expected_upload"]==1 and
      audit["nodes"][0]["expected_download"]==1 and audit["nodes"][1]["expected_upload"]==0 and
      audit["pending_reports"][0]["status"]=="committed_charged" and audit["scope_id"]==sid,
      "R2.4 real scoped audit matches native counters and lost ACK receipt")
missing=dict(pending,report_id=secrets.token_hex(16))
check(node("/billing/reconcile",{"node_ids":[a],"pending_reports":[missing]})["status"]=="incomplete",
      "R2.4 real missing receipt is incomplete")
conflict=dict(pending,digest="0"*64)
check(node("/billing/reconcile",{"node_ids":[a],"pending_reports":[conflict]})["pending_reports"][0]["status"]=="identity_conflict",
      "R2.4 real receipt identity conflict")
node("/billing/reconcile",{"node_ids":[a],"pending_reports":[pending,pending]},422)
node("/billing/reconcile",{"node_ids":[b],"pending_reports":[pending]},422)
node("/billing/reconcile",{"node_ids":[2147483647]},404)
call(NODE+"/billing/reconcile",secrets.token_hex(32),{"node_ids":[a]},403)
check(node("/billing/summary",{"node_ids":[a]})["nodes"][0]["upload"]==1,
      "R2.4 real audit never changes native counters")
# R4.6 display-only reset, preserving the paid receipt and native billing.
usage_path="/snell/product/usage/reset"
usage_payload={"scope_id":sid,"node_id":a,"revision":2,"expected_sequence":0}
call(ADMIN+usage_path,fixture["ordinary_token"],usage_payload,403)
usage=admin(usage_path,usage_payload)
check(usage["display_only"] is True and usage["usage_reset_sequence"]==1 and
      usage["usage_baseline_upload"]=="1" and usage["usage_baseline_download"]=="1",
      "R4 Snell statistics reset records the exact raw baseline")
admin(usage_path,usage_payload,409)
usage_row=next(n for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==a)
check(usage_row["traffic_upload"]=="1" and usage_row["traffic_download"]=="1" and
      usage_row["usage_reset_sequence"]==1 and usage_row["revision"]==2 and
      node("/settle",report)["status"]=="duplicate" and node("/billing/summary",{"node_ids":[b,a]})==summary,
      "R4 statistics reset preserves raw counters, revision, receipt and monthly ledger")
# R4: capability admission and settlement authentication are distinct.
cap="/snell/product/machine/capability"
detail="/snell/product/machine/status?machine_id="
status=admin(detail+str(machine))
check(status["credential_available"] and "machine_token_enc" not in status and token not in json.dumps(status),
      "component status advertises availability without exposing its secret")
check(status["snell_enabled"] and status["scope_id"]==sid and
      "token" not in status and "token_hash" not in status and
      [n["id"] for n in status["nodes"]]==[a,b],
      "R4 native Machine detail returns separate Snell state without credentials")
call(ADMIN+detail+str(machine),fixture["ordinary_token"],expected=403)
catalog_path="/snell/product/machine/catalog"
call(ADMIN+catalog_path,fixture["ordinary_token"],expected=403)
catalog=admin(catalog_path+"?after="+str(machine-1)+"&limit=1")
entry=catalog["items"][0]
check(entry["machine_id"]==machine and entry["scope_id"]==sid and entry["snell_nodes_count"]==2 and
      "token" not in entry and "token_hash" not in entry and "installer_url" not in entry,
      "R4 Machine catalog counts active and draft extension nodes without credential fields")
admin(catalog_path+"?limit=101",expected=422)
call(ADMIN+cap,fixture["ordinary_token"],{"machine_id":machine,"snell_enabled":False},403)
node("/runtime/report",v2)
def device_sample(ips,expected=200):
    return node("/devices",{"node_id":a,"rows":[{"user_id":14,"grant_id":g[0]["grant_id"],"ips":ips}]},expected)
device_view=device_sample(["192.0.2.88"])
check("192.0.2.88" in device_view["devices"][0]["ips"],"managed Snell devices reuse native DeviceState")
disabled=admin(cap,{"machine_id":machine,"snell_enabled":False})
admin(credential,identity,409)
check(not disabled["snell_enabled"] and not disabled["admission_available"] and disabled["scope_id"]==sid,
      "R4 disable preserves scope identity")
check(node("/inventory")["nodes"]==[],"R4 disabled extension removes admission inventory")
entry=admin(catalog_path+"?after="+str(machine-1)+"&limit=1")["items"][0]
check(not entry["snell_enabled"] and entry["snell_nodes_count"]==2,
      "R4 catalog preserves associated nodes after disabling admission")
check(next(s for s in admin("/snell/product/context?kind=scope")["items"] if s["id"]==sid)["machine_admission_enabled"] is False,
      "R4 compatibility UI sees disabled admission separately from credential")
snapshot(a,409)
node("/runtime/report",v2,409)
device_sample(["192.0.2.89"],409)
check(device_sample([])["devices"]==[],"paused scope can clear only its own known device fields, not read or add")
state(a,2,"enable",409)
check(node("/settle",report)["status"]=="duplicate","R4 disabled extension keeps receipt replay")
check(admin("/server/machine/nodes?machine_id="+str(machine))["data"]==[],
      "R4 extension state does not change ordinary Machine dispatcher bindings")
admin("/snell/product/machine/bootstrap-token",{"machine_id":machine},409)
enabled=admin(cap,{"machine_id":machine,"snell_enabled":True})
check(enabled["scope_id"]==sid and "token" not in enabled and node("/inventory")["nodes"]==[a,b],
      "R4 re-enable reuses existing scope and credential")
check(next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==a) is None,
      "R4 re-enable cannot resurrect pre-disable telemetry")
check(admin(detail+str(machine))["snell_load"] is None,"R4 generation fences old host observations too")
check(admin(history_route+"24")["samples"],"R4.7 maintenance preserves historical samples without resurrecting latest load")
node("/runtime/report",v2)
node("/runtime/report",dict(v2,node_id=b))
check(next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==b) is not None,"native Machine transition test starts with actual cached observation")
device_sample(["192.0.2.88"])
admin("/server/machine/save",{"id":machine,"name":"isolated native Machine CI","is_active":False})
check(node("/inventory")["nodes"]==[],"disabled native Machine removes admission inventory")
# A disabled native Machine blocks snapshots with a conflict; its scope
# credential remains valid for replaying already-issued settlement receipts.
snapshot(a,409)
snapshot(b,409)
device_sample(["192.0.2.89"],409)
check(device_sample([])["devices"]==[],"native Machine disable also fences device additions")
check(node("/settle",report)["status"]=="duplicate","disabled native Machine retains receipt replay")
state(a,2,"stop")
check(device_sample([])["devices"]==[],"stopped managed node retains grant-checked device cleanup")
state(a,3,"enable",409)
admin("/server/machine/save",{"id":machine,"name":"isolated native Machine CI","is_active":True})
check(next(n["runtime"] for n in admin("/snell/product/index?limit=100")["nodes"] if n["node_id"]==b) is None,
      "R4 native Machine resume hides stale telemetry")
state(a,3,"enable")
check(node("/inventory")["nodes"]==[a,b],"reactivated native Machine restores eligible inventory")
state(a,4,"stop")
state(a,5,"retire")
state(b,3,"stop")
state(b,4,"retire")
c=create(48103,"machine-replacement.example.invalid")["node_id"]
state(c,1,"enable")
check(node("/inventory")["nodes"]==[c],"retired Machine slots can be safely replaced while history is retained")
admin("/server/machine/drop",{"id":machine},409)
check(node("/inventory")["nodes"]==[c],"R4 used Machine deletion rejected without altering live admission")
admin("/server/machine/save",{"id":machine,"name":"isolated native Machine CI","is_active":False})
check(node("/inventory")["nodes"]==[],"disabled native Machine revokes admission without scope deletion")
# Retired source is not admitted; settlement evidence remains replayable.
snapshot(a, 404)
check(node("/settle",report)["status"]=="duplicate","protected native Machine retains receipt replay")
check(node("/billing/summary",{"node_ids":[a],"month":summary["month"]})["nodes"]==
      [{"node_id":a,"upload":1,"download":1}],"protected Machine retains read-only monthly statistics without duplicate debit")
state(c,2,"stop")
state(c,3,"retire")
admin("/server/machine/drop",{"id":machine},409)
check(node("/settle",report)["status"]=="duplicate","Individual retirement cannot bypass whole-machine drain")
# R4 atomic native save opt-in; absent field remains the native API contract.
plain=admin("/server/machine/save",{"name":"R4 ordinary Machine"})["data"]
check("snell" not in plain and not admin(detail+str(plain["id"]))["snell_enabled"],
      "R4 default is off and native create contract is preserved")
bad=admin("/server/machine/save",{"name":"R4 must roll back","is_active":False,"snell_enabled":True},409)
check(not any(m["name"]=="R4 must roll back" for m in admin("/server/machine/fetch")["data"]),
      "R4 failed scope creation rolls back native Machine creation")
fresh=admin("/server/machine/save",{"name":"R4 mixed Machine","snell_enabled":True})["data"]
fid,fsid,ftoken=fresh["id"],fresh["snell"]["scope_id"],fresh["snell"]["token"]
check(fresh["snell"]["machine_id"]==fid and ftoken!=fresh["token"],
      "R4 native create returns separate bootstrap credential")
check("token" not in admin(detail+str(fid)),"R4 detail never re-displays bootstrap token")
check(admin(detail+str(fid))["bootstrap_rotation_available"] is True,
      "R4 UI can identify safe unused credential rotation")
admin("/snell/product/machine/bootstrap-token",{"machine_id":fid,"missing_scope_id":fsid},409)
check(admin(credential,{"machine_id":fid,"scope_id":fsid})["token"]==ftoken,"a stale recovery request cannot replace an available credential")
rot=admin("/snell/product/machine/bootstrap-token",{"machine_id":fid})
check(admin(credential,{"machine_id":fid,"scope_id":fsid})["token"]==rot["token"],"credential follows bootstrap rotation")
check(rot["scope_id"]==fsid and rot["token"]!=ftoken,"R4 bootstrap rotation preserves scope")
call(NODE+"/inventory",ftoken,{},403)
check(call(NODE+"/inventory",rot["token"],{})["nodes"]==[],"R4 rotated credential works")
admin("/snell/product/machine/bootstrap-token",{"machine_id":fid},409)
check(admin(detail+str(fid))["bootstrap_rotation_available"] is False,
      "R4 UI cannot offer direct used credential rotation")
changed=admin("/server/machine/save",{"id":fid,"name":"R4 mixed renamed","snell_enabled":False})["data"]
check(changed["snell"]["scope_id"]==fsid and not changed["snell"]["snell_enabled"],
      "R4 native edit atomically updates capability")
again=admin("/server/machine/save",{"id":fid,"name":"R4 mixed renamed","snell_enabled":True})["data"]
check(again["snell"]["scope_id"]==fsid and "token" not in again["snell"],
      "R4 idempotent native edit reuses scope and never returns token")
check(admin("/server/machine/getToken?id="+str(fid))["data"]["token"]==fresh["token"],
      "R4 native token unchanged by Snell token rotation")
admin("/server/machine/drop",{"id":fid},409)
check(call(NODE+"/inventory",rot["token"],{})["nodes"]==[],"Online empty Machine with open admission stays protected")
admin("/server/machine/save",{"id":fid,"name":"R4 mixed renamed","snell_enabled":False})
check(admin("/server/machine/drop",{"id":fid})["data"] is True and
      not any(m["id"]==fid for m in admin("/server/machine/fetch")["data"]),"Native drop accepts empty Machine after closing admission")
call(NODE+"/inventory",rot["token"],{},403)
admin("/server/machine/drop",{"id":plain["id"],"xse_safe_delete":True})
unused=admin("/server/machine/save",{"name":"R4 unused delete","snell_enabled":True})["data"]
uid=unused["id"];ut=unused["snell"]["token"]
check(admin("/server/machine/drop",{"id":uid,"xse_safe_delete":True})["data"] is True,"R4 unused empty Machine safely deleted")
call(NODE+"/inventory",ut,{},403)
check(not any(m["id"]==uid for m in admin("/server/machine/fetch")["data"]),"R4 deleted unused Machine absent and token revoked")
# R4.6 native attach/detach compare-and-set against real native API and Snell reservation.
def native_fixture(name,port):
    admin("/server/manage/save",{"name":name,"type":"vless","host":"native-link.example.invalid","port":str(port),"server_port":port,
        "rate":1,"show":False,"enabled":False,"group_ids":[16],"protocol_settings":{"tls":0,"network":"tcp"}})
    return next(n["id"] for n in admin("/server/manage/getNodes")["data"] if n["name"]==name)
linkmachine=admin("/server/machine/save",{"name":"R4 association fixture","snell_enabled":True})["data"]
lid=linkmachine["id"];ls=linkmachine["snell"]["scope_id"]
reserved=admin("/snell/product/create",{"scope_id":ls,"name":"R4 reserved port","host":"reserved.example.invalid","port":48221,"version":6,"mode":"default","group_ids":[16],"rate":1})["node_id"]
conflicting=native_fixture("R4 conflicting native port",48221)
ordinary=native_fixture("R4 attach native",48222)
linkpath="/snell/product/machine/link-native"
link={"machine_id":lid,"node_id":ordinary,"action":"attach","expected_enabled":False}
call(ADMIN+linkpath,fixture["ordinary_token"],link,403)
admin(linkpath,dict(link,node_id=reserved),404)
admin(linkpath,dict(link,node_id=conflicting),409)
# Original React endpoints cannot bypass the same reservation.
admin("/server/manage/update",{"id":conflicting,"machine_id":lid},409)
admin("/server/manage/batchUpdate",{"ids":[conflicting],"machine_id":lid},409)
admin("/server/manage/save",{"name":"R4 conflicting native create","type":"vless","host":"native-conflict.example.invalid",
    "port":"48221","server_port":48221,"rate":1,"show":False,"enabled":False,"machine_id":lid,
    "group_ids":[16],"protocol_settings":{"tls":0,"network":"tcp"}},409)
admin(linkpath,dict(link,expected_enabled=True),409)
check(admin(linkpath,link)["machine_id"]==lid,"R4 native association uses locked Machine and scope")
admin(linkpath,link,409)
admin("/server/manage/copy",{"id":ordinary},409)
admin("/server/manage/save",{"id":ordinary,"name":"R4 attach native","type":"vless","host":"native-link.example.invalid",
    "port":"48221","server_port":48221,"rate":1,"show":False,"enabled":False,
    "machine_id":lid,"group_ids":[16],"protocol_settings":{"tls":0,"network":"tcp"}},409)
check(next(n for n in admin("/server/manage/getNodes")["data"] if n["id"]==ordinary)["server_port"] in (48222,"48222"),
      "R4 native fallback rejects conflicting endpoint without mutation")
admin("/server/machine/drop",{"id":lid},409)
check(admin(linkpath,dict(link,action="detach"))["machine_id"] is None,"R4 native detach compare-and-set")
admin(linkpath,dict(link,action="detach"),409)
admin("/server/manage/drop",{"id":ordinary})
admin("/server/manage/drop",{"id":conflicting})
# R4.6 copy and relocate: new identity and endpoint, no billing writes.
src=admin("/server/machine/save",{"name":"R4 copy source","snell_enabled":True})["data"]
dst=admin("/server/machine/save",{"name":"R4 copy target","snell_enabled":True})["data"]
ss,ts=src["snell"]["scope_id"],dst["snell"]["scope_id"]
original=admin("/snell/product/create",{"scope_id":ss,"name":"R4 original draft","host":"copy-source.example.invalid","port":48201,"version":6,"mode":"unshaped","group_ids":[16],"rate":"1.25"})["node_id"]
copy_path="/snell/product/copy"
copy_data={"source_scope_id":ss,"source_node_id":original,"source_revision":1,"scope_id":ts,"name":"R4 copied draft","host":"copy-target.example.invalid","port":48202}
call(ADMIN+copy_path,fixture["ordinary_token"],copy_data,403)
admin(copy_path,dict(copy_data,source_revision=2),409)
admin(copy_path,dict(copy_data,scope_id=ss,host="copy-source.example.invalid",port=48201),409)
copied=admin(copy_path,dict(copy_data,rate=99,group_ids=[17],version=5,ingress_preview=True))
check(copied["node_id"]!=original and copied["state"]=="draft" and not copied["source_retired"],"R4 copy creates independent hidden draft")
def lookup(n):
    return next(row for row in admin("/snell/product/index?limit=100")["nodes"] if row["node_id"]==n)
cp=lookup(copied["node_id"])
check(cp["scope_id"]==ts and cp["rate"]=="1.25" and cp["group_ids"]==[16] and cp["version"]==6 and cp["mode"]=="unshaped" and
      cp["traffic_upload"]=="0" and cp["traffic_download"]=="0" and not cp["published"] and not cp["ingress_preview"] and lookup(original)["revision"]==1,
      "R4 copy inherits locked policy, not caller overrides or traffic")
move=dict(copy_data,relocate_draft=True,name="R4 relocated draft",port=48203)
admin(copy_path,dict(move,port=48202),409)
check(lookup(original)["state"]=="draft","R4 failed relocation leaves source unchanged")
relocated=admin(copy_path,move)
check(relocated["source_retired"] and lookup(original)["state"]=="retired" and lookup(original)["revision"]==2 and
      lookup(relocated["node_id"])["scope_id"]==ts and lookup(relocated["node_id"])["state"]=="draft",
      "R4 unused draft relocation atomically creates destination and tombstones source")
admin(copy_path,move,409)
admin("/snell/product/state",{"scope_id":ts,"node_id":copied["node_id"],"revision":1,"action":"enable"})
admin(copy_path,dict(move,source_scope_id=ts,source_node_id=copied["node_id"],source_revision=2,scope_id=ss,port=48204),409)
check(lookup(copied["node_id"])["state"]=="enabled","R4 activated source cannot be relocated")
active_copy=admin(copy_path,dict(move,source_scope_id=ts,source_node_id=copied["node_id"],source_revision=2,
    scope_id=ss,port=48204,name="R4 active source copy",relocate_draft=False))
admin("/snell/product/state",{"scope_id":ss,"node_id":active_copy["node_id"],"revision":1,"action":"enable"})
left=call(NODE+"/snapshot",dst["snell"]["token"],{"node_id":copied["node_id"],"nonce":secrets.token_hex(16),"billing":True})
right=call(NODE+"/snapshot",src["snell"]["token"],{"node_id":active_copy["node_id"],"nonce":secrets.token_hex(16),"billing":True})
check(left["derivation_key"]!=right["derivation_key"] and left["node_id"]!=right["node_id"] and
      lookup(copied["node_id"])["state"]=="enabled","R4 activated source copy uses independent derivation credentials")
# R4.6 atomic bulk state and safe metadata editing, using isolated copy nodes.
batchpath="/snell/product/state/batch"
first=lookup(copied["node_id"]);second=lookup(active_copy["node_id"])
items=[{"scope_id":n["scope_id"],"node_id":n["node_id"],"revision":n["revision"]} for n in (first,second)]
call(ADMIN+batchpath,fixture["ordinary_token"],{"action":"stop","nodes":items},403)
bad=[dict(x) for x in items];bad[-1]["revision"]+=1
admin(batchpath,{"action":"stop","nodes":bad},409)
check(lookup(first["node_id"])["state"]=="enabled" and lookup(second["node_id"])["state"]=="enabled","R4 batch stale revision rolls back every node")
admin(batchpath,{"action":"retire","nodes":items},409)
check(admin(batchpath,{"action":"stop","nodes":items})["updated"]==2,"R4 cross-Machine batch stop")
check(lookup(first["node_id"])["state"]=="stopped" and lookup(second["node_id"])["state"]=="stopped","R4 stopped nodes retain distinct scopes")
stopped=lookup(first["node_id"])
meta={"scope_id":stopped["scope_id"],"node_id":stopped["node_id"],"revision":stopped["revision"],"name":"R4 renamed used node","tags":["UAT","Snell"]}
call(ADMIN+"/snell/product/metadata",fixture["ordinary_token"],meta,403)
admin("/snell/product/metadata",dict(meta,revision=meta["revision"]+1),409)
check(admin("/snell/product/metadata",dict(meta,rate=99,group_ids=[17],port=1234))["metadata_only"],"R4 used node metadata update")
edited=lookup(first["node_id"])
check(edited["tags"]==["UAT","Snell"] and edited["rate"]==stopped["rate"] and edited["port"]==stopped["port"] and edited["group_ids"]==stopped["group_ids"] and edited["traffic_upload"]==stopped["traffic_upload"],"R4 metadata cannot mutate billing or endpoint")
items=[{"scope_id":n["scope_id"],"node_id":n["node_id"],"revision":n["revision"]} for n in (edited,lookup(second["node_id"]))]
check(admin(batchpath,{"action":"enable","nodes":items})["updated"]==2,"R4 batch reactivation")
items=[dict(x,revision=x["revision"]+1) for x in items]
admin(batchpath,{"action":"stop","nodes":items})
items=[dict(x,revision=x["revision"]+1) for x in items]
check(admin(batchpath,{"action":"retire","nodes":items})["updated"]==2 and lookup(first["node_id"])["state"]=="retired","R4 batch retirement keeps tombstones")
# R4.8 native draft policy and admission cap: use actual billing and schedule.
policy_payload={"scope_id":ts,"name":"R4 timed capped node","host":"timed.example.invalid","port":48205,"version":6,"mode":"default","group_ids":[16],"rate":"1.00",
    "code":"r4-timed","tags":["timed"],"rate_time_enable":True,"rate_time_ranges":[{"start":"00:00","end":"23:59","rate":"2.00"}],"transfer_enable":"2"}
admin("/snell/product/create",dict(policy_payload,rate_time_ranges=[{"start":"00:00","end":"12:00","rate":1},{"start":"12:00","end":"23:59","rate":2}]),422)
pn=admin("/snell/product/create",policy_payload)["node_id"]
admin("/snell/product/create",dict(policy_payload,port=48206,host="duplicate-code.example.invalid"),409)
pr=lookup(pn)
check(pr["code"]=="r4-timed" and pr["tags"]==["timed"] and pr["rate_time_enable"] and pr["transfer_enable"]=="2","R4 native draft policy persists")
admin("/snell/product/state",{"scope_id":ts,"node_id":pn,"revision":1,"action":"enable"})
psnap=call(NODE+"/snapshot",dst["snell"]["token"],{"node_id":pn,"nonce":secrets.token_hex(16),"billing":True})
check(len(psnap["users"])==1,"R4 capped node admits before threshold")
preport={"node_id":pn,"report_id":secrets.token_hex(16),"rows":[{"user_id":14,"upload":1,"download":1}],"grants":{"14":psnap["users"][0]["grant_id"]},"isolate":True}
check(call(NODE+"/settle",dst["snell"]["token"],preport)["charged"],"R4 scheduled native billing accepts report")
check(lookup(pn)["limit_reached"] and pn not in call(NODE+"/inventory",dst["snell"]["token"],{})["nodes"],"R4 threshold removes admission")
check(call(NODE+"/snapshot",dst["snell"]["token"],{"node_id":pn,"nonce":secrets.token_hex(16),"billing":True})["users"]==[],"R4 capped snapshot revokes authorization")
check(call(NODE+"/settle",dst["snell"]["token"],preport)["status"]=="duplicate","R4 capped node retains receipt replay")
admin("/snell/product/edit",dict(policy_payload,node_id=pn,revision=2,transfer_enable="0"),409)
# R4.8 used-node policy is never changed until the same Machine-wide
# drain proof + full ledger audit succeeds. Cap increase restores admission.
maint="/snell/product/maintenance"
change={"scope_id":ts,"action":"policy","source_node_id":pn,"source_revision":2,"rate":"3.00",
        "rate_time_enable":False,"rate_time_ranges":[],"transfer_enable":"0"}
call(ADMIN+maint+"/begin",fixture["ordinary_token"],change,403)
admin(maint+"/begin",dict(change,source_revision=99),409)
admin(maint+"/begin",dict(change,rate="1.001"),422)
op=admin(maint+"/begin",change)
check(op["policy_before"]["rate"]=="1.00" and op["policy_after"]["rate"]=="3.00" and lookup(pn)["rate"]=="1.00",
      "R4.8 proposal does not alter current policy")
admin(maint+"/finish",{"scope_id":ts,"id":op["id"]},409)
admin(maint+"/cancel",{"scope_id":ts,"id":op["id"]})
check(lookup(pn)["rate"]=="1.00" and lookup(pn)["limit_reached"],"R4.8 cancellation preserves policy and counters")
def apply_policy(payload):
    op=admin(maint+"/begin",payload)
    ch=call(NODE+"/maintenance/check",dst["snell"]["token"],{})
    call(NODE+"/maintenance/ack",dst["snell"]["token"],{"challenge":ch["challenge"],"nodes":[
        {"node_id":n,"pending_reports":0,"blocked_grants":0,"capture_sequence":1,"digest":"c"*64} for n in ch["node_ids"]]})
    return admin(maint+"/finish",{"scope_id":ts,"id":op["id"]})
result=apply_policy(change)
check(result["policy_generation"]==1 and result["revision"]==3 and not result["limit_reached"] and lookup(pn)["traffic_upload"]=="1",
      "R4.8 audited policy change preserves lifetime bytes")
new_snapshot=call(NODE+"/snapshot",dst["snell"]["token"],{"node_id":pn,"nonce":secrets.token_hex(16),"billing":True})
check(new_snapshot["users"][0]["grant_id"]!=psnap["users"][0]["grant_id"],"R4.8 new billing generation issues new grant")
check(call(NODE+"/settle",dst["snell"]["token"],preport)["status"]=="duplicate","R4.8 old receipt replay remains idempotent")
new_report=dict(preport,report_id=secrets.token_hex(16),grants={"14":new_snapshot["users"][0]["grant_id"]})
check(call(NODE+"/settle",dst["snell"]["token"],new_report)["charged"],"R4.8 new grant charged at new policy")
# Return to the exact old rate schedule but leave cap unlimited.
restored=apply_policy(dict(change,source_revision=3,rate="1.00",rate_time_enable=True,rate_time_ranges=policy_payload["rate_time_ranges"]))
again=call(NODE+"/snapshot",dst["snell"]["token"],{"node_id":pn,"nonce":secrets.token_hex(16),"billing":True})
check(restored["policy_generation"]==2 and again["users"][0]["grant_id"] not in (psnap["users"][0]["grant_id"],new_snapshot["users"][0]["grant_id"]),
      "R4.8 returning to historical rate never resurrects historical grant")
check(call(NODE+"/settle",dst["snell"]["token"],preport)["status"]=="duplicate","R4.8 all historical receipts remain replayable")
# R4.6 used Machine maintenance barrier, using synthetic trusted runtime proof.
maint="/snell/product/maintenance"
mop=admin(maint+"/begin",{"scope_id":ts,"action":"rotate"})
rotating_identity={"machine_id":dst["id"],"scope_id":ts}
admin(credential,rotating_identity,409)
check(mop["state"]=="draining" and pn in mop["node_ids"],"R4 used scope drain starts with complete historical node set")
finish={"scope_id":ts,"id":mop["id"]}
admin(maint+"/finish",finish,409)
admin(cap,{"machine_id":dst["id"],"snell_enabled":True},409)
admin("/snell/product/state",{"scope_id":ts,"node_id":pn,"revision":4,"action":"enable"},409)
check(call(NODE+"/inventory",dst["snell"]["token"],{})["nodes"]==[],"R4 maintenance fences admission")
challenge=call(NODE+"/maintenance/check",dst["snell"]["token"],{})
check(challenge["node_ids"]==mop["node_ids"] and challenge["challenge"],"R4 authenticated drain challenge")
call(NODE+"/maintenance/ack",dst["snell"]["token"],{"challenge":challenge["challenge"],"nodes":[]},409)
proof=[{"node_id":n,"pending_reports":0,"blocked_grants":0,"capture_sequence":1,"digest":"a"*64} for n in challenge["node_ids"]]
call(NODE+"/maintenance/ack",dst["snell"]["token"],{"challenge":challenge["challenge"],"nodes":proof})
rotated=admin(maint+"/finish",finish)
check(rotated["state"]=="rotated" and rotated["token"]!=dst["snell"]["token"],"R4 used token rotates only after complete proof and audit")
call(NODE+"/inventory",dst["snell"]["token"],{},403)
admin(maint+"/finish",finish,409)
admin(maint+"/cancel",finish,409)
reissued=admin(maint+"/finish",dict(finish,reissue=True))
admin(credential,rotating_identity,409)
call(NODE+"/inventory",rotated["token"],{},403)
rotated=reissued
call(NODE+"/maintenance/check",rotated["token"],{})
admin(maint+"/finish",dict(finish,reissue=True),409)
check(admin(maint+"/finish",finish)["state"]=="completed","R4 rotation resumes only after new credential confirmation")
check(admin(credential,rotating_identity)["token"]==reissued["token"],"reveal follows confirmed maintenance reissue")
check(call(NODE+"/settle",rotated["token"],preport)["status"]=="duplicate","R4 rotated credential retains same settlement identity and replay")
# Real HTTP migration and whole-Snell retirement, synthetic authenticated proof.
mp=admin("/snell/product/create",dict(policy_payload,scope_id=ss,code="r4-move-source",name="R4 migration source",host="move-source.example.invalid",port=48207,transfer_enable="0"))["node_id"]
admin("/snell/product/state",{"scope_id":ss,"node_id":mp,"revision":1,"action":"enable"})
target=admin(copy_path,{"source_scope_id":ss,"source_node_id":mp,"source_revision":2,"scope_id":ts,"name":"R4 migration target","host":"move-target.example.invalid","port":48208})["node_id"]
mpayload={"scope_id":ss,"action":"migrate","source_node_id":mp,"source_revision":2,"target_scope_id":ts,"target_node_id":target,"target_revision":1}
m=admin(maint+"/begin",mpayload)
admin(maint+"/cancel",{"scope_id":ss,"id":m["id"]})
check(lookup(mp)["state"]=="enabled","R4 cancellation restores source without retiring nodes")
m=admin(maint+"/begin",mpayload)
def confirm_maintenance(scope_token):
    ch=call(NODE+"/maintenance/check",scope_token,{})
    assert ch["challenge"]
    return call(NODE+"/maintenance/ack",scope_token,{"challenge":ch["challenge"],"nodes":[{"node_id":n,"pending_reports":0,"blocked_grants":0,"capture_sequence":1,"digest":"b"*64} for n in ch["node_ids"]]})
confirm_maintenance(src["snell"]["token"])
done=admin(maint+"/finish",{"scope_id":ss,"id":m["id"],"activate_target":True})
check(done["target_activated"] and lookup(mp)["state"]=="retired" and lookup(target)["state"]=="enabled","R4 audited source retirement and target activation are atomic")
ret=admin(maint+"/begin",{"scope_id":ts,"action":"retire"})
admin("/server/machine/drop",{"id":dst["id"]},409)
confirm_maintenance(rotated["token"])
admin(maint+"/finish",{"scope_id":ts,"id":ret["id"]})
check(admin("/server/machine/drop",{"id":dst["id"]})["data"] is True,"Native drop after audited whole-machine retirement")
admin(maint+"/begin",{"scope_id":ts,"action":"rotate"},409)
check(lookup(target)["state"]=="retired" and call(NODE+"/inventory",rotated["token"],{})["nodes"]==[] and
      call(NODE+"/settle",rotated["token"],preport)["status"]=="duplicate","R4 component retirement retains historical receipts and admission off")
late=dict(preport,report_id=secrets.token_hex(16))
late_result=call(NODE+"/settle",rotated["token"],late)
check(late_result["status"]=="isolated" and late_result["isolated_users"]==[14] and not late_result["charged"],
      "R4.8 late historical generation cannot be silently charged even after reverting rate")
# Verify per-operation and per-scope Redis limiter isolation on a disposable Machine.
machine2=admin("/server/machine/save",{"name":"isolated rate limit Machine"})["data"]["id"]
scope2=admin("/snell/product/scope/create",{"name":"rate-limit isolation","kind":"machine","native_machine_id":machine2})
sid2,token2=scope2["scope_id"],scope2["token"]
n2=admin("/snell/product/create",{"scope_id":sid2,"name":"rate-limit node","host":"rate-limit.example.invalid","port":48120,"version":6,"mode":"default","group_ids":[16],"rate":1})["node_id"]
admin("/snell/product/state",{"scope_id":sid2,"node_id":n2,"revision":1,"action":"enable"})
def scoped2(route,data=None,expected=200):
    return call(NODE+route,token2,{} if data is None else data,expected)
for _ in range(120):
    scoped2("/inventory")
scoped2("/inventory",expected=429)
snap2=scoped2("/snapshot",{"node_id":n2,"nonce":secrets.token_hex(16),"billing":True})
check(snap2["node_id"]==n2,"inventory rate limit is isolated from snapshot rate limit")
check(node("/inventory")["nodes"]==[],"rate limits are isolated between authenticated Machine scopes")
admin("/server/machine/drop",{"id":machine2},409)
admin("/server/machine/save",{"id":machine2,"name":"isolated rate limit Machine","is_active":False})
print("PASS native API rate-limit scope and operation isolation",flush=True)
print("PASS M6.5 native Machine binding, admission, retired-slot replacement and historical billing",flush=True)

# C2: two explicit runtime profiles on one test Machine. No public publishing.
net_machine=admin("/server/machine/save",{"name":"C2 network contract fixture"})["data"]["id"]
net_scope=admin("/snell/product/scope/create",{"name":"C2 network","kind":"machine","native_machine_id":net_machine})
ns,nt=net_scope["scope_id"],net_scope["token"]
legacy_draft={"scope_id":ns,"name":"C2 legacy","host":"c2-lab.example.invalid","port":48301,"version":6,"mode":"default","group_ids":[16],"rate":1}
admin("/snell/product/create",dict(legacy_draft,network_mode=True,host="127.0.0.1"),422)
legacy=admin("/snell/product/create",legacy_draft)["node_id"]
network=admin("/snell/product/create",dict(legacy_draft,name="C2 normal",host="c2-network.example.invalid",port=48302,network_mode=True))["node_id"]
for nid in [legacy,network]:
    admin("/snell/product/state",{"scope_id":ns,"node_id":nid,"revision":1,"action":"enable"})
check(call(NODE+"/inventory",nt,{})["nodes"]==[legacy],"C2 legacy runtime cannot admit network nodes")
inv=call(NODE+"/inventory",nt,{"network_contract":1})
check(inv["nodes"]==[network] and inv["network_contract"]==1,"C2 negotiated inventory admits only configured network nodes")
call(NODE+"/inventory",nt,{"network_contract":2},422)
call(NODE+"/snapshot",nt,{"node_id":network,"nonce":secrets.token_hex(16),"billing":True},409)
call(NODE+"/snapshot",nt,{"node_id":legacy,"nonce":secrets.token_hex(16),"billing":True,"network_contract":1},409)
response=call(NODE+"/snapshot",nt,{"node_id":network,"nonce":secrets.token_hex(16),"billing":True,"network_contract":1})
check(response["network_contract"]==1 and response["node_id"]==network,"C2 scoped billing snapshot negotiates network mode")
net_grant=next(u["grant_id"] for u in response["users"] if u["id"]==14)
device_report={"node_id":network,"rows":[{"user_id":14,"grant_id":net_grant,"ips":["198.51.100.73"]}]}
device_reply=call(NODE+"/devices",nt,device_report)
check(any(d["user_id"]==14 and "198.51.100.73" in d["ips"] for d in device_reply["devices"]),
      "C2 network nodes reuse native device state")
for nid in [legacy,network]:
    admin("/snell/product/state",{"scope_id":ns,"node_id":nid,"revision":2,"action":"stop"})
check(call(NODE+"/inventory",nt,{"network_contract":1})["nodes"]==[],"C2 stopping nodes revokes network admission")
call(NODE+"/devices",nt,device_report,409)
device_report["rows"][0]["ips"]=[]
check(call(NODE+"/devices",nt,device_report)["devices"]==[],"C2 stopped network node can clear only its own device fields")
