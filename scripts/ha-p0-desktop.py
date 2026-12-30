"""Isolated Desktop P0 acceptance. Only the synthetic local panel bundle is allowed.

Run from a sibling layout as described in docs/ha-p0/ROUND6.md. Pair codes
denote panel then node, n=candidate, o=legacy. No remote service inputs.
"""
import hashlib
import tempfile
from pathlib import Path as P
import subprocess as sp,os,json,time,secrets,base64,re,sys
r=P(__file__).resolve().parents[1]
b=r.parent/'xse-uat'
d=r.parent/'Xboard-Node'
lab=b/'ha-vm'
tmp=tempfile.TemporaryDirectory()
v=P(tmp.name)
if not __debug__ or len(sys.argv)!=2 or sys.argv[1] not in ('quota','nn','no','on','oo','rolling','replay','reserve'):
    raise SystemExit("expected quota, nn, no, on, oo, rolling, replay or reserve")
mode=sys.argv[1]
pair=mode if len(mode)==2 else 'nn'
if os.environ.get('DOCKER_HOST') or os.environ.get('DOCKER_CONTEXT'):
    raise SystemExit("use the default local desktop-linux context")
if hashlib.sha256((lab/'panel.tar').read_bytes()).hexdigest()!='bc9b15c28e6dea4d3f2c771ea4bd592724652ffb8091d08ca6a56eb97d8685a9':
    raise SystemExit("unrecognized synthetic panel archive")
def run(*a,**kw):
 return sp.check_output(a,stderr=sp.STDOUT,**kw).decode('utf8','replace').strip()
def docker(*args):return run('docker',*args)
def write(name,text):
 f=v/name;f.write_bytes(text.encode());return f
def replace(s,x,y):
 assert s.count(x)==1,x
 return s.replace(x,y)
assert docker('context','show')=='desktop-linux'
if not docker('context','inspect','desktop-linux','-f','{{.Endpoints.docker.Host}}').startswith('npipe://'):
    raise SystemExit('requires a local Windows Docker Desktop engine')
node=b/'quality-go'/('ha-round6-node' if pair[1]=='n' else 'p0-old-node')
ctrl='panel/files/app/SnellExtension/NativeControlController.php'
controller=v/('controller-'+pair+'.php')
controller.write_bytes(sp.check_output(['git','show',('HEAD' if pair[0]=='n' else 'd63f920')+':'+ctrl],cwd=r))
legacy=v/'legacy6.php'
legacy.write_bytes(sp.check_output(['git','show','d63f920:'+ctrl],cwd=r))
if mode=="quota":
    src=d/'internal/kernel/singbox/snell_m53_quota_laravel_test.go'
    s=replace(src.read_text(encoding='utf8'),'os.Getenv("GITHUB_ACTIONS")!="true"','os.Getenv("XSE_LOCAL_QUOTA")!="isolated"||path!="/tmp/lab/quota.json"')
else:
    src=d/'cmd/xboard-node-snell/machine_laravel_linux_test.go'
    s=src.read_text(encoding='utf8')
    for op in ['!=',' != ']:
     s=replace(s,'os.Getenv("GITHUB_ACTIONS")'+op+'"true"','os.Getenv("XSE_LOCAL_QUOTA")!="isolated"||fpath!="/tmp/lab/quota.json"')
if mode not in ("quota", "replay"):
    # Measure actual responses from the panel, including transaction time.
    hook = '  proxy.ServeHTTP(w,r)'
    s = replace(s, hook, r'''  started:=time.Now()
  proxy.ServeHTTP(w,r)
  if path=="/api/v2/server/snell/native/settle"||path=="/api/v2/server/snell/native/snapshot"{
   t.Logf("LAB_US %s %d",path,time.Since(started).Microseconds())
  }''')
if mode=="reserve":
    import tarfile
    hook=' cmd:=exec.CommandContext(ctx,binary,"machine-run","--config",path)'
    s=replace(s,hook,''' pressure,err:=exec.Command("php","/tmp/reserve_wire.php",fmt.Sprint(int64(sid))).CombinedOutput()
 if err!=nil||!strings.Contains(string(pressure),"PRESSURE_READY"){t.Fatal("capacity fixture failed")}
'''+hook)
    node=v/'candidate-node'
    with tarfile.open(v/'reserve.tar','w') as tar:
        base=r/'panel/files'
        for f in base.rglob('*.php'):
            tar.add(f,arcname=f.relative_to(base).as_posix())
if mode=="rolling":
    s=s.replace(' var expectedScopeID int64',' var rollCount int;var expectedScopeID int64',1)
    needle='  mu.Lock();requests[path]++;mu.Unlock()'
    assert s.count(needle)==1
    s=s.replace(needle,needle+'\n'+(r/'scripts/ha-p0-rolling.go.txt').read_text(encoding='utf8'))
    s=replace(s,' t.Logf("PASS real Laravel Machine scope',' mu.Lock();if rollCount<4{t.Error("missing rolling sequence")};mu.Unlock()\n t.Logf("PASS real Laravel Machine scope')
overlay=write('rolling6-'+pair+'.json',json.dumps({'Replace':{str(src):str(write('rolling6-'+pair+'_test.go',s))}}))
binary=v/('rolling6-'+pair+'.test')
env=dict(os.environ,GOOS='linux',GOARCH='amd64',CGO_ENABLED='0',GOMAXPROCS='2',GOPROXY='off',GOWORK='off',GOSUMDB='sum.golang.org')
if mode=='reserve':
    env.update(GOMAXPROCS='1',GOGC='25',GOMEMLIMIT='340MiB')
    sp.run(['go','build','-ldflags=-s -w','-tags=xboard_snell_preview','-mod=readonly','-modfile='+str(b/'quality-go/go.mod'),'-o',str(node),'./cmd/xboard-node-snell'],cwd=d,env=env,check=True)
sp.run(['go','test','-c',*(['-ldflags=-s -w'] if mode=='reserve' else []),'-tags=xboard_snell_preview','-overlay='+str(overlay),'-mod=readonly','-modfile='+str(b/'quality-go/go.mod'),'-o',str(binary),'./internal/kernel/singbox' if mode=='quota' else './cmd/xboard-node-snell'],cwd=d,env=env,check=True)
s=(r/'panel/tests/native_http_fixture.php').read_text(encoding='utf8')
s=replace(s,"getenv('GITHUB_ACTIONS')!=='true'","getenv('XSE_LOCAL_QUOTA')!=='isolated'||getenv('RUNNER_TEMP')!=='/tmp/lab'")
s=replace(s,r'10\.7\.3',r'11\.4\.14').replace('Expected MariaDB 10.7.3','Expected MariaDB 11.4.14')
fixture=write('rolling6-'+pair+'.php',s)
wf=(r/'.github/workflows/snell-m53-http-dev2.yml').read_text(encoding='utf8')
settings=dict(re.findall(r"^      ([A-Z0-9_]+): '?([^'\n]+)'?$",wf,re.M))
settings={k:val for k,val in settings.items() if k.startswith(('DB_','XSE_','REDIS_','APP_','CACHE_','QUEUE_','INSTALLED'))}
settings.update(APP_KEY='base64:'+base64.b64encode(secrets.token_bytes(32)).decode(),XSE_LOCAL_QUOTA='isolated',RUNNER_TEMP='/tmp/lab',XSE_HTTP_FIXTURE='/tmp/lab/quota.json')
if mode=='reserve':
    settings.update(XSE_CAPACITY_V2='true',XSE_RECEIPT_RESERVE='true')
assert settings['DB_HOST']=='127.0.0.1' and settings['DB_DATABASE']=='xse_http_ci'
db=docker('run','--rm','-d','--network','none','--memory=420m','--tmpfs','/var/lib/mysql:rw,size=256m','-e','MARIADB_RANDOM_ROOT_PASSWORD=1','-e','MARIADB_DATABASE=xse_http_ci','-e','MARIADB_USER=xse_ci','-e','MARIADB_PASSWORD='+settings['DB_PASSWORD'],'mariadb:11.4','--innodb-buffer-pool-size=32M')
panel=None
try:
 assert docker('inspect','-f','{{.HostConfig.NetworkMode}}',db)=='none'
 opts=[x for k,val in settings.items() for x in ['-e',k+'='+val]]
 panel=docker('run','--rm','-d','--network','container:'+db,'--memory=1100m',*opts,'-v',str(lab/'panel.tar')+':/tmp/panel.tar:ro','-v',str(node)+':/node:ro','-v',str(legacy)+':/legacy:ro','-v',str(controller)+':/controller:ro','-v',str(fixture)+':/fixture.php:ro','-v',str(binary)+':/quota:ro','-w','/upstream-panel','local/xse-panel:ha','sleep','1800')
 def sh(cmd):return docker('exec',panel,'sh','-ec',cmd)
 print('private containers ready',flush=True)
 assert not (b/'ha-panel/.env').exists()
 sh('tar xf /tmp/panel.tar && cp '+('/legacy' if mode=='rolling' else '/controller')+' app/SnellExtension/NativeControlController.php')
 if mode=='reserve':
     docker('cp',str(v/'reserve.tar'),panel+':/tmp/reserve.tar')
     docker('cp',str(r/'panel/tests/reserve_wire.php'),panel+':/tmp/reserve_wire.php')
     sh('tar xf /tmp/reserve.tar')
 for _ in range(50):
  if sp.run(['docker','exec',db,'healthcheck.sh','--connect','--innodb_initialized'],capture_output=True).returncode==0:break
  time.sleep(1)
 print(sh('mkdir -m700 /tmp/lab; redis-server --bind 127.0.0.1 --daemonize yes; php /fixture.php preflight'))
 sh('php artisan migrate --force')
 print(sh('export XSE_CI_REDIS_EXPECTED=$(redis-cli info server | sed -n "s/^redis_version://p" | tr -d "\\r"); php /fixture.php seed /upstream-panel /tmp/lab/seed.json')[-350:])
 if mode=="quota":
     prefix='export XSE_NATIVE_BILLING_USERS=6,7 XSE_NATIVE_QUOTA_USERS=6,7 XSE_NATIVE_QUOTA_RESERVATION=true XSE_NATIVE_QUOTA_WINDOW_RAW=40 XSE_NATIVE_RESET_BARRIER=true XSE_QUOTA_HTTP_CI=1 APP_URL=http://127.0.0.1:18082; '
     print(sh(prefix+'php /fixture.php seed-quota /upstream-panel /tmp/lab/quota.json'))
     docker('exec','-d',panel,'sh','-ec',prefix+'exec php -S 127.0.0.1:18082 -t public public/index.php >/tmp/http.log 2>&1')
     time.sleep(2)
     result=sh(prefix+"/quota -test.v -test.timeout=200s -test.run '^TestSnellPreviewM53LaravelQuotaUAT$'")
     assert '--- PASS: TestSnellPreviewM53LaravelQuotaUAT' in result
     print('PASS strict Go client and real panel')
     sql="select id,u,d from v2_user where id in (6,7);select id,u,d from v2_server where id in (14,15);select old_upload,old_download from v2_traffic_reset_logs where user_id=6;select node_id,user_id,raw_limit,raw_used,weighted_limit,weighted_used,closed_at is null from xse_native_quota_reservations;select node_id,json_length(proofs),json_extract(proofs,'$[*].raw_used') from xse_native_quota_handoffs;"
     print(docker('exec',db,'sh','-ec','MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u xse_ci -N xse_http_ci -e "$1"','sh',sql))
     out=sh(prefix+'php /fixture.php verify-quota /upstream-panel /tmp/lab/quota.json')
     print(out)
     assert 'In fixture.php' not in out and 'PASS withheld reset restart' in out
 else:
     block=wf[wf.index("XSE_NATIVE_PRODUCT_ADMIN:"):].split('        run:')[0]
     prefix='export XSE_BILLING_MODE=native_compatible XSE_NATIVE_PERIOD_FENCE=false XSE_NATIVE_BILLING_USERS=14 XSE_M6_TEST_BINARY=/node '+' '.join(k+'='+value for k,value in re.findall(r"([A-Z_0-9]+): '([^']+)'",block))+' APP_URL=http://127.0.0.1:18088; '
     print(sh(prefix+'php /fixture.php seed-product /upstream-panel /tmp/lab/quota.json'))
     docker('exec','-d',panel,'sh','-ec',prefix+'export PHP_CLI_SERVER_WORKERS=4; exec php -d opcache.enable_cli=0 -S 127.0.0.1:18088 -t public public/index.php >/tmp/http.log 2>&1')
     time.sleep(2)
     print('starting',pair,flush=True)
     test='TestM6RealLaravelMachineRecoveryReplay' if mode=='replay' else 'TestM6RealLaravelMachineSupervisor16Nodes'
     result=sh(prefix+"/quota -test.v -test.timeout=400s -test.run '^"+test+"$'")
     assert '--- PASS: '+test in result
     print("PASS",mode,test)
     if mode!='replay':
         for op in ("settle","snapshot"):
             samples=sorted(int(x) for x in re.findall(r"LAB_US /api/v2/server/snell/native/"+op+r" (\d+)",result))
             assert len(samples)>=(128 if op=="settle" else 16)
             print(op,"N p50 p95 max us",len(samples),samples[(len(samples)-1)//2],samples[(95*len(samples)-1)//100],samples[-1])
         sql="select count(*),count(distinct scope_id,node_id,report_id),sum(sha2(payload,256)=digest),sum(charged) from xse_native_receipts;select id,u,d from v2_user where id in (14,15) order by id"
         if mode=='reserve':
             sql="select count(*),count(distinct r.scope_id,r.node_id,r.report_id),sum(sha2(q.payload,256)=r.digest),sum(r.charged) from xse_native_receipts r join xse_native_receipt_reserve q on q.receipt_id=r.id;select id,u,d from v2_user where id in (14,15) order by id"
         rows=docker('exec',db,'sh','-ec','MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u xse_ci -N xse_http_ci -e "$1"','sh',sql).splitlines()
         counts=list(map(int,rows[0].split()))
         assert counts[0]>=128 and len(set(counts))==1
         assert rows[1].split()==['14','512','512'] and rows[2].split()==['15','0','0']
         print("PASS unique, matched, charged",counts,"512/512 control 0/0")
         if mode=='reserve':
             recovery=sh(prefix+'php /tmp/reserve_wire.php recover')
             assert 'PASS drained' in recovery
             print(recovery)
except sp.CalledProcessError as e:
 print("fixture failed",e.returncode)
 for line in (e.output or b'').decode('utf8','replace').splitlines():
  found=re.search(r'([a-z_0-9]+[.]go:[0-9]+:|--- FAIL: [a-zA-Z0-9_]+)',line)
  if found:print(found.group())
 sys.exit(1)
finally:
 for id in (panel,db):
  if id:sp.run(['docker','stop','-t','5',id],capture_output=True)
