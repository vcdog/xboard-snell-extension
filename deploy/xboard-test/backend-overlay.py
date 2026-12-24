#!/usr/bin/env python3
"""Fingerprint-checked backend delta on an isolated RC1 image filesystem.

No database, service, migration or live deployment commands. The UI journal
remains independent, preserving its existing seven-file rollback contract.
"""
import argparse
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

BASE=Path(__file__).resolve().parent
helper=BASE/'transaction.py'
if not helper.is_file():helper=BASE.parents[1]/'ui/rc2/transaction.py'
spec=importlib.util.spec_from_file_location('backend_transaction',helper)
tx=importlib.util.module_from_spec(spec);spec.loader.exec_module(tx)
STATE='.xse-rc2-node-actions'
PROFILE='rc2-node-actions-v1'
PIN='a178e38aee27ba7d95ee69fb25383dff8aa75222'

def allowed(rel):
    return rel in ('app/Http/Controllers/V2/Server/MachineController.php',
                   'app/Models/Server.php','app/Http/Routes/V2/AdminRoute.php',
                   'database/migrations/2026_12_14_000030_add_xse_machine_token.php',
                   'database/migrations/2026_12_22_000031_create_xse_native_node_detach.php',
                   'database/migrations/2026_12_24_000032_create_xse_native_lifecycle_events.php') or re.fullmatch(r'app/SnellExtension/[A-Za-z][A-Za-z0-9]*\.php',rel)
def sha(data):return hashlib.sha256(data).hexdigest()
def require(ok,message):
    if not ok:raise ValueError(message)
def manifest(path):
    value=json.loads(Path(path).read_text())
    require(value.get('schema')==1 and value.get('profile')==PROFILE and value.get('base_panel_commit')==PIN,'unsupported backend profile')
    entries=value.get('files')
    require(isinstance(entries,dict) and entries,'empty backend profile')
    for rel,entry in entries.items():
        require(allowed(rel),'unexpected backend target')
        require(isinstance(entry,dict) and entry.get('kind') in ('copy','replace'),'invalid backend operation')
        before=entry.get('before_sha256')
        require(before is None or re.fullmatch('[0-9a-f]{64}',before),'invalid backend input fingerprint')
        if entry['kind']=='replace':
            require(before is not None and isinstance(entry.get('edits'),list) and entry['edits'],'replacement input missing')
            for edit in entry['edits']:
                require(set(edit)=={'anchor','replacement'} and all(isinstance(v,str) and v for v in edit.values()),'invalid replacement')
        else:require(set(entry)=={'kind','before_sha256'},'unexpected copy options')
    return value
def state_dir(root):return tx.safe_path(root,STATE)
def read_state(root):
    p=state_dir(root)
    require(p.is_dir() and not p.is_symlink(),'backend journal missing')
    require(not (p/'journal.json').is_symlink(),'backend journal symlink')
    value=json.loads((p/'journal.json').read_text())
    require(value.get('schema')==1 and value.get('profile')==PROFILE and value.get('base_panel_commit')==PIN,'invalid backend journal')
    require(value.get('state') in ('applying','applied','failed-rolled-back'),'invalid backend journal state')
    require(re.fullmatch('[0-9a-f]{64}',value.get('recipe_sha256','')) and re.fullmatch('[0-9a-f]{40}',value.get('source_revision','')),'invalid backend journal identity')
    require(isinstance(value.get('files'),dict) and value['files'],'empty backend journal')
    for rel,record in value['files'].items():
        tx.safe_path(root,rel)
        require(allowed(rel),'invalid journal target')
        require(set(record)=={'before','after'} and tx.valid_meta(record['after']) and (record['before'] is None or tx.valid_meta(record['before'])),'invalid backend journal metadata')
    return value
def write_state(root,journal):
    p=state_dir(root)/'journal.json'
    meta=tx.snapshot(p) or {'mode':0o600,'uid':os.getuid(),'gid':os.getgid()}
    tx.atomic_write(p,(json.dumps(journal,sort_keys=True,indent=2)+'\n').encode(),meta)
def plan(root,source,config,revision):
    require(re.fullmatch('[0-9a-f]{40}',revision),'full source revision required')
    require(not state_dir(root).exists(),'backend overlay already exists; inspect status or rollback first')
    outputs={};records={}
    for rel,entry in config['files'].items():
        dst=tx.safe_path(root,rel);before=tx.snapshot(dst)
        expected=entry['before_sha256']
        require((None if before is None else before['sha256'])==expected,'backend fingerprint mismatch: '+rel)
        if entry['kind']=='copy':
            src=tx.safe_path(source,rel)
            require(src.is_file(),'backend source missing: '+rel)
            data=src.read_bytes()
        else:
            text=dst.read_text()
            for edit in entry['edits']:
                require(text.count(edit['anchor'])==1,'backend anchor is not unique: '+rel)
                text=text.replace(edit['anchor'],edit['replacement'],1)
            data=text.encode()
        require(data.startswith(b'<?php') and (expected is None or sha(data)!=expected),'backend delta is empty or invalid PHP: '+rel)
        outputs[rel]=data
        after={'sha256':sha(data),'mode':before['mode'] if before else 0o644,'uid':before['uid'] if before else os.getuid(),'gid':before['gid'] if before else os.getgid()}
        records[rel]={'before':before,'after':after}
    recipe={'manifest':config,'outputs':{rel:sha(data) for rel,data in outputs.items()},'tool_sha256':sha(Path(__file__).read_bytes()),'transaction_sha256':sha(helper.read_bytes())}
    journal={'schema':1,'profile':PROFILE,'base_panel_commit':PIN,'source_revision':revision,'recipe_sha256':sha(json.dumps(recipe,sort_keys=True,separators=(',',':')).encode()),'state':'applying','files':records}
    return outputs,journal
def lint(outputs):
    for rel,data in outputs.items():
        result=subprocess.run(['php','-l'],input=data,capture_output=True,timeout=30)
        require(result.returncode==0,'backend PHP lint failed: '+rel)
def check_inputs(root,journal):
    for rel,record in journal['files'].items():
        require(tx.snapshot(tx.safe_path(root,rel))==record['before'],'backend changed since preflight: '+rel)
def backup(root,journal):
    directory=state_dir(root);directory.mkdir(mode=0o700)
    for rel,record in journal['files'].items():
        if record['before'] is None:continue
        dst=tx.safe_path(directory/'original',rel);dst.parent.mkdir(parents=True,exist_ok=True)
        tx.atomic_write(dst,tx.safe_path(root,rel).read_bytes(),{'mode':0o600,'uid':os.getuid(),'gid':os.getgid()})
    write_state(root,journal)
def original(root,rel,record):
    p=tx.safe_path(state_dir(root)/'original',rel)
    require(p.is_file() and sha(p.read_bytes())==record['before']['sha256'],'backend backup corrupt: '+rel)
    return p.read_bytes()
def restore(root,journal,paths):
    for rel in reversed(paths):
        record=journal['files'][rel];dst=tx.safe_path(root,rel)
        require(tx.snapshot(dst)==record['after'],'backend output drift: '+rel)
        if record['before'] is None:dst.unlink()
        else:tx.atomic_write(dst,original(root,rel,record),record['before'])
def apply(root,outputs,journal):
    check_inputs(root,journal);backup(root,journal);written=[]
    try:
        for rel in sorted(outputs):
            tx.atomic_write(tx.safe_path(root,rel),outputs[rel],journal['files'][rel]['after']);written.append(rel)
        journal['state']='applied';write_state(root,journal)
    except Exception:
        restore(root,journal,written)
        journal['state']='failed-rolled-back';write_state(root,journal)
        raise
def status(root):
    if not state_dir(root).exists():return {'state':'unmanaged'}
    j=read_state(root)
    expected='before' if j['state']=='failed-rolled-back' else 'after'
    ok=all(tx.snapshot(tx.safe_path(root,rel))==record[expected] for rel,record in j['files'].items())
    return {'state':j['state'] if ok else 'drifted','profile':j['profile'],'source_revision':j['source_revision'],'recipe_sha256':j['recipe_sha256'],'file_count':len(j['files'])}
def rollback(root):
    j=read_state(root)
    require(j['state'] in ('applied','failed-rolled-back'),'incomplete backend apply requires explicit recovery review')
    if j['state']=='applied':
        # Validate every current file and backup before the first restore.
        for rel,rec in j['files'].items():
            require(tx.snapshot(tx.safe_path(root,rel))==rec['after'],'backend output drift: '+rel)
            if rec['before'] is not None:original(root,rel,rec)
        restore(root,j,list(sorted(j['files'])))
    require(all(tx.snapshot(tx.safe_path(root,rel))==rec['before'] for rel,rec in j['files'].items()),'backend rollback verification failed')
    directory=state_dir(root);require(directory.name==STATE and directory.parent==root,'invalid backend state directory')
    shutil.rmtree(directory)
def main():
    parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('root',type=Path)
    parser.add_argument('--source',type=Path,default=BASE.parents[1]/'panel/files')
    parser.add_argument('--manifest',type=Path,default=BASE/'node-actions-overlay.lock.json')
    parser.add_argument('--revision',default=os.environ.get('XSE_UI_REVISION',''))
    mode=parser.add_mutually_exclusive_group(required=True)
    for name in ['check','apply','status','rollback']:mode.add_argument('--'+name,action='store_true')
    args=parser.parse_args();root=args.root.resolve(strict=True)
    require((root/'artisan').is_file(),'not an isolated Xboard root')
    with tx.workspace_lock(root):
        if args.status:
            result=status(root);print(json.dumps(result,sort_keys=True));return int(result['state']=='drifted')
        if args.rollback:rollback(root);print('PASS backend rollback; database untouched');return 0
        config=manifest(args.manifest);outputs,journal=plan(root,args.source,config,args.revision);lint(outputs)
        if args.apply:apply(root,outputs,journal)
        print(json.dumps({'state':'applied' if args.apply else 'preflight_passed','profile':PROFILE,'file_count':len(outputs),'recipe_sha256':journal['recipe_sha256'],'source_revision':args.revision},sort_keys=True))
        return 0
if __name__=='__main__':
    try:sys.exit(main())
    except Exception as exc:
        print('REFUSED:',str(exc) if isinstance(exc,ValueError) else type(exc).__name__,file=sys.stderr);sys.exit(1)
