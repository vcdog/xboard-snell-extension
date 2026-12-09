#!/usr/bin/env python3
"""Read-only M5.3 staging preflight. Does not install, migrate or restart."""
import argparse
import json
import pathlib
import re
import subprocess
import sys

BASELINE = "e68fec50ef48d86f7666c5ff5e758f2a6e9fa313"
REDIS_VERSION = "8.10.3"
DB_VERSIONS = {
    "10.7.3-MariaDB-1:10.7.3+maria~focal",
    "11.4.14-MariaDB-ubu2404",
}
BASELINE_IMAGE = "ghcr.io/cedar2025/xboard:e68fec5"
PHP = r'''<?php
require '/www/vendor/autoload.php';
$app=require '/www/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$pdo=\Illuminate\Support\Facades\DB::connection()->getPdo();
$row=$pdo->query("SELECT VERSION() AS db_version, DATABASE() AS db_name, CURRENT_USER() AS auth_user, CURRENT_ROLE() AS active_role")->fetch(PDO::FETCH_ASSOC);
$prefixes=[];
foreach($pdo->query("SHOW GRANTS")->fetchAll(PDO::FETCH_COLUMN) as $g){
    if(!preg_match('/^GRANT\s+(.+?)\s+ON\s+(.+?)\s+TO\s+/i',$g,$m)){
        $prefixes[]=['privileges'=>'UNRECOGNIZED','object'=>'UNRECOGNIZED','grant_option'=>true];continue;
    }
    $prefixes[]=['privileges'=>strtoupper($m[1]),'object'=>str_replace(chr(96),'',$m[2]),
        'grant_option'=>stripos($g,'WITH GRANT OPTION')!==false];
}
$row['grants']=$prefixes;
$row['redis_host']=config('database.redis.default.host');
$row['redis_port']=(int)config('database.redis.default.port');
echo json_encode($row,JSON_THROW_ON_ERROR).PHP_EOL;
'''

def run(args, cwd=None, data=None):
    result=subprocess.run(args,cwd=cwd,input=data,text=True,capture_output=True,timeout=30)
    if result.returncode:
        raise RuntimeError("read-only command failed: "+args[0])
    return result.stdout.strip()

def verify_identity(project,schema,username):
    for value in (project,schema,username):
        if not re.fullmatch(r"[a-zA-Z0-9_]{1,64}",value) or not value.lower().endswith(("_test","_uat")):
            raise ValueError("explicit test/UAT project, schema and account names required")

def verify_db(row,schema,username):
    if row.get("db_version") not in DB_VERSIONS or row.get("db_name")!=schema:
        raise ValueError("database version or schema differs from UAT baseline")
    if row.get("auth_user","").split("@",1)[0]!=username or row.get("active_role") not in (None,"","NONE"):
        raise ValueError("authenticated database account or role differs")
    found=False
    for grant in row.get("grants",[]):
        obj,priv=grant.get("object"),grant.get("privileges")
        if grant.get("grant_option") is not False:
            raise ValueError("unexpected grant option or unrecognized role")
        if obj=="*.*" and priv=="USAGE":
            continue
        if obj==schema+".*" and priv=="ALL PRIVILEGES":
            found=True;continue
        raise ValueError("unexpected database privileges or scope")
    if not found:
        raise ValueError("expected isolated schema privileges not found")
    if row.get("redis_host")!="/data/redis.sock" or row.get("redis_port")!=0:
        raise ValueError("unexpected Laravel Redis configuration")

def verify_source(image,git_revision):
    if image!=BASELINE_IMAGE:
        raise ValueError("unexpected Xboard base image")
    if git_revision is not None and git_revision!=BASELINE:
        raise ValueError("unexpected Xboard source commit")
    return "git:"+BASELINE if git_revision is not None else "image:"+BASELINE_IMAGE

def verify_mounts(inspected,root,project):
    root=root.resolve()
    config=inspected.get("Config",{}) or {}
    labels=config.get("Labels",{}) or {}
    if labels.get("com.docker.compose.project")!=project or labels.get("com.docker.compose.service")!="xboard":
        raise ValueError("wrong compose identity")
    if config.get("Image")!=BASELINE_IMAGE:
        raise ValueError("Xboard base image differs from pinned e68fec5 baseline")
    mounts=inspected.get("Mounts",[])
    by_dest={m["Destination"]:m for m in mounts}
    if pathlib.Path(by_dest.get("/www/.env",{}).get("Source","")).resolve()!=root/".env":
        raise ValueError("unexpected environment-file mount")
    data=by_dest.get("/data",{})
    if data.get("Type")!="volume" or not data.get("Name","").startswith(project+"_"):
        raise ValueError("Redis volume is not project-owned")
    for m in mounts:
        if m.get("Type")=="bind" and not pathlib.Path(m["Source"]).resolve().is_relative_to(root):
            raise ValueError("bind mount outside selected UAT directory")
        if m.get("Destination","").startswith("/www/app/"):
            raise ValueError("custom app mount requires manual merge review")
    return data["Name"]

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--directory",required=True,type=pathlib.Path)
    p.add_argument("--project",required=True)
    p.add_argument("--schema",required=True)
    p.add_argument("--username",required=True)
    a=p.parse_args()
    verify_identity(a.project,a.schema,a.username)
    root=a.directory.resolve(strict=True)
    compose=["docker","compose","-p",a.project]
    if "xboard" not in run(compose+["config","--services"],root).splitlines():
        raise ValueError("xboard service missing")
    ids=run(compose+["ps","-q","xboard"],root).splitlines()
    if len(ids)!=1 or not re.fullmatch(r"[a-f0-9]{12,64}",ids[0]):
        raise ValueError("expected one running UAT container")
    inspected=json.loads(run(["docker","inspect",ids[0]]))[0]
    if not inspected.get("State",{}).get("Running"):
        raise ValueError("UAT container is not running")
    volume=verify_mounts(inspected,root,a.project)
    source=subprocess.run(["docker","exec",ids[0],"git","-C","/www","rev-parse","HEAD"],
        text=True,capture_output=True,timeout=15)
    git_revision=source.stdout.strip() if source.returncode==0 else None
    source_identity=verify_source(inspected.get("Config",{}).get("Image"),git_revision)
    info=run(compose+["exec","-T","xboard","redis-cli","-s","/data/redis.sock","INFO","server"],root)
    fields=dict(l.split(":",1) for l in info.splitlines() if ":" in l)
    if fields.get("redis_version")!=REDIS_VERSION or fields.get("tcp_port")!="0":
        raise ValueError("unexpected running Redis version or transport")
    db_row=json.loads(run(compose+["exec","-T","xboard","php"],root,PHP))
    verify_db(db_row,a.schema,a.username)
    print("PASS UAT compose identity:",a.project)
    print("PASS Xboard source:",source_identity)
    print("PASS image ID:",inspected["Image"])
    print("PASS Redis",REDIS_VERSION,"Unix socket; volume:",volume)
    print("PASS MariaDB",db_row["db_version"],"schema:",a.schema,"account:",a.username)
    print("PASS read-only preflight; no runtime or production-readiness claim")

if __name__=="__main__":
    try:
        main()
    except Exception as e:
        print("REFUSED:",str(e) if isinstance(e,(RuntimeError,ValueError)) else type(e).__name__,file=sys.stderr)
        sys.exit(1)
