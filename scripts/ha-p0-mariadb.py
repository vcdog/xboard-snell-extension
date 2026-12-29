from pathlib import Path
import os,subprocess as sp,secrets,time,sys,tempfile
base=Path(__file__).resolve().parent
root=Path(sys.argv[1]).resolve()
tests=base.parent/'panel/tests'
if not (root/'vendor/autoload.php').is_file() or (root/'.env').exists():
    raise SystemExit('Use a disposable patched upstream checkout with no .env')
controller=(root/'app/SnellExtension/NativeControlController.php').read_bytes()
if controller!=(tests.parent/'files/app/SnellExtension/NativeControlController.php').read_bytes():
    raise SystemExit('Patched controller does not match this checkout')
def docker(*a,**kw):return sp.run(['docker',*a],check=True,**kw)
scratch=tempfile.TemporaryDirectory()
build=Path(scratch.name)
(build/'Dockerfile').write_text("""FROM node:20-alpine@sha256:fb4cd12c85ee03686f6af5362a0b0d56d50c58a04632e6c0fb8363f609372293
RUN apk add --no-cache php84 php84-pdo_mysql php84-pdo_sqlite php84-pcntl php84-mbstring php84-openssl php84-tokenizer php84-dom php84-xml php84-ctype php84-session php84-fileinfo php84-curl php84-phar php84-iconv php84-bcmath
ENTRYPOINT ["/usr/bin/php84"]
""")
tag='local/xse-ha-php:isolated'
docker('build','--progress=plain','-t',tag,str(build))
for case in ('ha_settlement_test.php','native_billing_db_test.php'):
    cid='ha-db-'+secrets.token_hex(6)
    os.environ['XSE_CI_MYSQL_PASSWORD']=os.environ['MARIADB_PASSWORD']=secrets.token_hex(24)
    os.environ['MARIADB_ROOT_PASSWORD']=os.environ['XSE_CI_TRIGGER_DDL_PASSWORD']='ci-root-not-production'
    id=docker('run','-d','--rm','--name',cid,'--network','none','--memory=384m','--tmpfs','/var/lib/mysql:rw,size=256m','-e','MARIADB_ROOT_PASSWORD','-e','MARIADB_DATABASE=xse_billing_ci','-e','MARIADB_USER=xse_ci','-e','MARIADB_PASSWORD','mariadb:11.4@sha256:a106fece95d9c406df814614fb6c7922df0687a04b38810c794223e12758eca0','--innodb-buffer-pool-size=32M','--innodb-log-file-size=16M',capture_output=True,text=True).stdout.strip()
    try:
     for i in range(45):
      if sp.run(['docker','exec',id,'healthcheck.sh','--connect','--innodb_initialized'],capture_output=True).returncode==0:break
      time.sleep(1)
     else:raise RuntimeError('isolated database readiness')
     docker('run','--rm','--network','container:'+id,'--read-only','--tmpfs','/tmp:rw,size=32m','-v',str(root)+':/panel:ro','-v',str(tests)+':/tests:ro','-e','XSE_CI_MYSQL_PASSWORD','-e','XSE_CI_TRIGGER_DDL_PASSWORD','-e','XSE_CI_DB_EXPECTED=mariadb-11.4.14',tag,'/tests/'+case,'/panel','mysql')
    finally:
     docker('stop',id,stdout=sp.DEVNULL)
