#!/usr/bin/env python3
"""Collect exact R5 CI evidence and verify raw Actions ZIPs. Never publish or deploy."""
import argparse
import importlib.util
import json
import os
import pathlib
import re
import subprocess
import sys
import time
import zipfile

spec=importlib.util.spec_from_file_location("m6_gate",pathlib.Path(__file__).with_name("m6-release-gate.py"))
gate=importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)
REPO="vcdog/xboard-snell-extension"
BRANCH="feature/snell-m69-r5-consolidation"
WORKFLOWS={
    "ci.yml":1,
    "snell-m5-dev2.yml":6,
    "r4-machine-ui.yml":1,
    "snell-m53-http-dev2.yml":1,
    "snell-r5-managed.yml":2,
    "snell-r5-candidate.yml":2,
}
ARCHES=("linux-amd64","linux-arm64")
PROVENANCE="candidate-provenance.json"
need=gate.need

def sha(value):
    need(isinstance(value,str) and re.fullmatch(r"[0-9a-f]{40}",value),"invalid revision")
    return value

def read_lock(root):
    lock=json.loads((root/"dev2/versions.lock.json").read_text())["r5_consolidation"]
    for k in ("node","core","upstream"):
        sha(lock[k])
    need(lock["branch"]==BRANCH and lock["production_ready"] is False,"wrong lock classification")
    for filename in ("snell-m53-http-dev2.yml","snell-r5-managed.yml","snell-r5-candidate.yml"):
        text=(root/".github/workflows"/filename).read_text()
        for k in ("node","core"):
            need(re.search(r"(?m)^\s*ref: "+lock[k]+r"\s*$",text) is not None,"workflow pin mismatch: "+filename+" "+k)
        if filename!="snell-r5-candidate.yml":
            need(re.search(r"(?m)^\s*ref: "+lock["upstream"]+r"\s*$",text) is not None,"upstream pin mismatch: "+filename)
    return lock

def gh(path,output=None):
    need(path.startswith("repos/"+REPO+"/actions/"),"unexpected API path")
    args=["gh","api","--method","GET","-H","Accept: application/vnd.github+json",path]
    if output is None:
        return json.loads(subprocess.check_output(args,timeout=60))
    with output.open("xb") as handle:
        subprocess.run(args,stdout=handle,check=True,timeout=180)

def select_runs(rows,panel):
    found={}
    for row in rows:
        path=row.get("path","")
        if not path.startswith(".github/workflows/"):
            continue
        name=path.rsplit("/",1)[-1]
        if name not in WORKFLOWS or row.get("head_sha")!=panel or row.get("head_branch")!=BRANCH:
            continue
        need(row.get("repository",{}).get("full_name")==REPO,"wrong workflow repository")
        rid=row["id"]
        need(type(rid) is int and rid>0,"invalid workflow run id")
        # Prefer newest run for the exact commit, not an older green attempt.
        if name not in found or rid>found[name]["id"]:
            found[name]=row
    return found

def verify_jobs(row,jobs,name,panel):
    need(row["status"]=="completed" and row["conclusion"]=="success","workflow not successful: "+name)
    need(len(jobs)==WORKFLOWS[name],"unexpected job count: "+name)
    ids=set()
    for job in jobs:
        need(job["status"]=="completed" and job["conclusion"]=="success","job not successful: "+name)
        need(type(job["id"]) is int and job["id"]>0 and job["id"] not in ids,"invalid or duplicate job")
        need(job.get("head_sha",panel)==panel,"job SHA mismatch")
        ids.add(job["id"])
    if name=="snell-r5-candidate.yml":
        need({j["name"] for j in jobs}=={"node-package","ARM64 native executable and systemd lifecycle"},"missing actual ARM64 job")
    return {"run_id":row["id"],"head_sha":panel,"status":"success","job_ids":sorted(ids)}

def collect_runs(panel,wait):
    deadline=time.monotonic()+wait
    while True:
        rows=gh(f"repos/{REPO}/actions/runs?head_sha={panel}&per_page=100")["workflow_runs"]
        found=select_runs(rows,panel)
        for name,row in found.items():
            if row["status"]=="completed":
                need(row["conclusion"]=="success","failed required workflow: "+name)
        if set(found)==set(WORKFLOWS) and all(row["status"]=="completed" for row in found.values()):
            break
        need(time.monotonic()<deadline,"missing or unfinished exact-commit workflows")
        print("Waiting for exact-commit CI:",", ".join(n for n in WORKFLOWS if n not in found or found[n]["status"]!="completed"),flush=True)
        time.sleep(20)
    out={}
    for name,row in found.items():
        data=gh(f"repos/{REPO}/actions/runs/{row['id']}/jobs?filter=latest&per_page=100")
        need(data["total_count"]==len(data["jobs"]),"paginated jobs not supported")
        out[name]=verify_jobs(row,data["jobs"],name,panel)
    return out

def artifact_rows(rows,panel,run_id):
    out={}
    for arch in ARCHES:
        name=f"xboard-node-snell-r5-{arch}-unpublished"
        candidates=[x for x in rows if x["name"]==name]
        need(len(candidates)==1,"missing or duplicate artifact: "+arch)
        row=candidates[0]
        need(row["expired"] is False,"expired artifact")
        need(type(row["id"]) is int and row["id"]>0 and type(row["size_in_bytes"]) is int and 0<row["size_in_bytes"]<=gate.MAX_ARCHIVE,"invalid artifact metadata")
        need(re.fullmatch(r"sha256:[0-9a-f]{64}",row.get("digest") or "") is not None,"missing archive digest")
        source=row["workflow_run"]
        need(source["id"]==run_id and source["head_sha"]==panel and source["head_branch"]==BRANCH,"artifact run provenance mismatch")
        out[arch]=row
    return out

def verify_package(path,arch,panel,node,core,run_id,digest):
    gate.verify_archive(path,digest,arch,extra_payload={PROVENANCE})
    with zipfile.ZipFile(path) as archive:
        need(archive.getinfo(PROVENANCE).file_size<=4096,"oversized candidate provenance")
        d=json.loads(archive.read(PROVENANCE))
    for k,v in {"architecture":arch,"panel_workflow":panel,"node":node,"core":core,"run_id":run_id}.items():
        need(d.get(k)==v,"candidate provenance mismatch: "+k)
    for k in ("production_ready","live_uat_verified","published","test_only_tls_client_overlay_included"):
        need(d.get(k) is False,"unsafe candidate classification: "+k)
    return d

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--panel",required=True,type=sha)
    parser.add_argument("--output",required=True,type=pathlib.Path)
    parser.add_argument("--wait",type=int,default=2400)
    args=parser.parse_args()
    need(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("GITHUB_REPOSITORY")==REPO and os.environ.get("GITHUB_SHA")==args.panel and os.environ.get("GITHUB_REF_NAME")==BRANCH,"run only in exact consolidation CI")
    need(0<=args.wait<=3000,"invalid wait")
    root=pathlib.Path(__file__).resolve().parents[1]
    need(subprocess.check_output(["git","rev-parse","HEAD"],cwd=root,text=True).strip()==args.panel,"checkout mismatch")
    lock=read_lock(root)
    runs=collect_runs(args.panel,args.wait)
    package_run=runs["snell-r5-candidate.yml"]["run_id"]
    data=gh(f"repos/{REPO}/actions/runs/{package_run}/artifacts?per_page=100")
    need(data["total_count"]==len(data["artifacts"]),"paginated artifacts not supported")
    artifacts=artifact_rows(data["artifacts"],args.panel,package_run)
    args.output.mkdir(mode=0o700,parents=False,exist_ok=False)
    verified={}
    for arch,row in artifacts.items():
        path=args.output/f"xboard-node-snell-{arch}.zip"
        digest=row["digest"].split(":",1)[1]
        gh(f"repos/{REPO}/actions/artifacts/{row['id']}/zip",path)
        verify_package(path,arch,args.panel,lock["node"],lock["core"],package_run,digest)
        verified[arch]={"id":row["id"],"run_id":package_run,"sha256":digest,"name":path.name,"download_verified":True,"payload_manifest_verified":True,"elf_arch_verified":True}
    result={"schema":1,"stage":"r5_exact_ci_accepted_uat_candidate","repository":REPO,"branch":BRANCH,"panel":args.panel,"node":lock["node"],"core":lock["core"],"upstream":lock["upstream"],"workflows":runs,"artifacts":verified,"ci_acceptance_verified":True,"arm64_ci_runtime_verified":True,"live_uat_verified":False,"production_ready":False,"release_published":False}
    (args.output/"r5-acceptance.json").write_text(json.dumps(result,indent=2,sort_keys=True)+"\n")
    print("PASS exact six-workflow CI, both archive digests, manifests, ELF headers and component provenance; isolated UAT only")

if __name__=="__main__":
    try:
        main()
    except (ValueError,KeyError,TypeError,OSError,subprocess.SubprocessError,zipfile.BadZipFile) as error:
        print("REFUSED:",error,file=sys.stderr)
        sys.exit(1)
