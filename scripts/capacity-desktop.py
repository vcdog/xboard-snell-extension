"""Local isolated Docker Desktop only. Supply a trusted P0 Laravel fixture tar (vendor included)."""
from pathlib import Path
import base64, hashlib, io, secrets, subprocess as sp, sys, tarfile, tempfile, time

root=Path(__file__).resolve().parents[1]
fixture=Path(sys.argv[1]).resolve()
def docker(*args):
    return sp.check_output(['docker',*args],text=True,encoding='utf8').strip()
if not __debug__ or docker('context','show')!='desktop-linux' or not docker(
    'context','inspect','desktop-linux','-f','{{.Endpoints.docker.Host}}').startswith('npipe://'):
    raise SystemExit('Local Windows Docker Desktop only')
if hashlib.sha256(fixture.read_bytes()).hexdigest()!='bc9b15c28e6dea4d3f2c771ea4bd592724652ffb8091d08ca6a56eb97d8685a9':
    raise SystemExit('Expected pinned local P0 synthetic fixture')
def overlay(path):
    with tarfile.open(fixture) as src:
        assert not any(m.name.lstrip('./')=='.env' for m in src)
        kernel=next(m for m in src if m.name.lstrip('./')=='app/Console/Kernel.php')
        code=src.extractfile(kernel).read().decode()
    events=next((root/'panel/adapters').rglob('events.py')).read_text(encoding='utf8')
    start="if (filter_var(config('snell-extension.capacity_v2'"
    end="if (filter_var(config('snell-extension.native_archive'"
    assert code.count(end)==1
    code=code.replace(end,events[events.index(start):events.index(end)]+end)
    with tarfile.open(path,'w') as dst:
        meta=tarfile.TarInfo('app/Console/Kernel.php')
        meta.size=len(code.encode())
        dst.addfile(meta,io.BytesIO(code.encode()))
        base=root/'panel/files'
        for p in base.rglob('*.php'):
            dst.add(p,arcname=p.relative_to(base).as_posix())
        dst.add(root/'panel/tests/capacity_uat.php',arcname='capacity_uat.php')

password=secrets.token_hex(24)
env=dict(APP_ENV='testing',INSTALLED='true',APP_KEY='base64:'+base64.b64encode(secrets.token_bytes(32)).decode(),
    DB_CONNECTION='mysql',DB_HOST='127.0.0.1',DB_DATABASE='xse_capacity_ci',DB_USERNAME='xse_ci',
    DB_PASSWORD=password,CACHE_DRIVER='redis',CACHE_STORE='redis',REDIS_HOST='127.0.0.1',
    XSE_NATIVE_PREVIEW='true',XSE_CAPACITY_V2='true',XSE_LOCAL_CAPACITY='isolated')
opts=[arg for k,v in env.items() for arg in ('-e',k+'='+v)]
with tempfile.TemporaryDirectory(dir=fixture.parent) as temp:
    path=Path(temp)/'overlay.tar'
    overlay(path)
    db=docker('run','--rm','-d','--network','none','--memory=900m','-e','MARIADB_RANDOM_ROOT_PASSWORD=1',
        '-e','MARIADB_DATABASE=xse_capacity_ci','-e','MARIADB_USER=xse_ci','-e','MARIADB_PASSWORD='+password,
        'mariadb:11.4','--innodb-buffer-pool-size=384M')
    panel=None
    try:
        assert docker('inspect','-f','{{.HostConfig.NetworkMode}}',db)=='none'
        panel=docker('run','--rm','-d','--network','container:'+db,'--memory=850m',*opts,
            '-v',str(fixture)+':/tmp/panel.tar:ro','-v',str(path)+':/tmp/overlay.tar:ro',
            '-w','/upstream-panel','local/xse-panel:ha','sleep','3600')
        def sh(cmd):
            sp.run(['docker','exec',panel,'sh','-ec',cmd],check=True)
        sh('tar xf /tmp/panel.tar; tar xf /tmp/overlay.tar; redis-server --bind 127.0.0.1 --daemonize yes')
        for _ in range(60):
            if sp.run(['docker','exec',db,'healthcheck.sh','--connect','--innodb_initialized'],capture_output=True).returncode==0:break
            time.sleep(1)
        sh('php artisan migrate --force >/tmp/migrate || { tail -20 /tmp/migrate; exit 1; }; php artisan schedule:list | grep snell:capacity; php artisan snell:capacity; php capacity_uat.php | tee /tmp/result; grep -qx "PASS capacity UAT" /tmp/result')
    finally:
        if panel: docker('rm','-f',panel)
        docker('rm','-f',db)
