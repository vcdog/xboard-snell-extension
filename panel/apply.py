#!/usr/bin/env python3
"""Version-adapted, fingerprint and anchor checked Xboard source installer."""
import argparse, hashlib, json, os, pathlib, shutil, subprocess, sys
BASE=pathlib.Path(__file__).resolve().parent
import compatibility


def digest(b): return hashlib.sha256(b).hexdigest()

def replace(s, old, new, label):
    n=s.count(old)
    if n!=1: raise ValueError(f'{label}: expected exactly one anchor, found {n}; manual merge required')
    return s.replace(old,new,1)

def patches(root, entry):
    result={}
    def patch(path, edits):
        orig=(root/path).read_text(encoding='utf-8')
        s=orig
        for old,new in edits: s=replace(s,old,new,path)
        result[path]=s.encode()
    compatibility.run_modules(entry, patch)
    for file in (BASE/'files').rglob('*'):
        if not file.is_file(): continue
        path=file.relative_to(BASE/'files').as_posix()
        if compatibility.safe_destination(root,path).exists(): raise ValueError(f'additive file already exists: {path}')
        result[path]=file.read_bytes()
    return result

def restore_plan(root, backup):
    """Read only: validate the original deployment's complete source manifest."""
    manifest=json.loads(compatibility.safe_file(backup,'manifest.json').read_text(encoding='utf-8'))
    if manifest.get('root')!=str(root): raise ValueError('backup belongs to a different root')
    files=manifest.get('files')
    if not isinstance(files,dict) or not files:
        raise ValueError('empty or invalid source restore manifest')
    identity=manifest.get('compatibility')
    if not isinstance(identity,dict) or identity.get('upstream_commit')!=manifest.get('baseline') or identity.get('status')!='source_preflight_passed':
        raise ValueError('missing or inconsistent source backup identity')
    original_count=sum(isinstance(m,dict) and m.get('original') is True for m in files.values())
    if type(identity.get('patched_files')) is not int or type(identity.get('additive_files')) is not int or original_count!=identity['patched_files'] or len(files)-original_count!=identity['additive_files']:
        raise ValueError('incomplete source restore manifest; counts differ from installation preflight')
    for rel,m in files.items():
        if not isinstance(m,dict) or type(m.get('original')) is not bool:
            raise ValueError(f'invalid backup metadata: {rel}')
        dst=compatibility.safe_file(root,rel)
        if digest(dst.read_bytes())!=m.get('patched_sha256'):
            raise ValueError(f'{rel} changed since patch; refusing overwrite')
        if m['original']:
            original=compatibility.safe_file(backup/'original',rel)
            if digest(original.read_bytes())!=m.get('original_sha256'):
                raise ValueError(f'backup corrupt: {rel}')
        elif m.get('original_sha256')!=digest(b''):
            raise ValueError(f'invalid additive-file backup metadata: {rel}')
    return manifest

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('root',type=pathlib.Path);p.add_argument('--backup',type=pathlib.Path,required=True)
    p.add_argument('--allow-non-git',action='store_true')
    p.add_argument('--upstream-commit',help='explicit registered full upstream SHA')
    p.add_argument('--require-admin-assets',action='store_true',help='verify actual frontend bytes; mandatory for image builds')
    p.add_argument('--report',type=pathlib.Path,help='write a compatibility result JSON outside the source root')
    g=p.add_mutually_exclusive_group(required=True);g.add_argument('--check',action='store_true');g.add_argument('--apply',action='store_true');g.add_argument('--restore',action='store_true');g.add_argument('--check-restore',action='store_true',help='verify installed source and backup without changing files or database');a=p.parse_args()
    root=a.root.resolve(); backup=a.backup.resolve()
    if root==backup or root in backup.parents: raise ValueError('backup must be outside Xboard source root')
    if not (root/'artisan').is_file(): raise ValueError('not an Xboard Laravel application root')
    if a.report:
        a.report=a.report.resolve()
        if a.report==root or root in a.report.parents or a.report==backup or backup in a.report.parents:
            raise ValueError('report must be outside source and backup roots')
        if not (a.check or a.check_restore): raise ValueError('--report is supported only with --check or --check-restore')
    if a.restore or a.check_restore:
        report={'status':'blocked','source_restore_ready':False,'runtime_drained':None,
                'database_migration_verified':None,'production_ready':False}
        try:
            manifest=restore_plan(root,backup)
        except Exception as exc:
            report['reason']=str(exc)
            if a.report:a.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
            raise
        if a.check_restore:
            files=manifest['files']
            report.update(status='source_restore_preflight_passed',source_restore_ready=True,
                          baseline=manifest.get('baseline'),original_files=sum(m['original'] for m in files.values()),
                          additive_files=sum(not m['original'] for m in files.values()))
            if a.report:a.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
            print('Source restore preflight OK; no files or database changed. Runtime drain and database migration remain unverified.')
            return
        for rel,m in manifest['files'].items():
            dst=compatibility.safe_file(root,rel)
            if m['original']: shutil.copy2(backup/'original'/rel,dst)
            else: dst.unlink()
        print('Source restored. Database tables untouched. Stop agents / disable nodes before removing source.'); return
    report={'status':'blocked','production_ready':False}
    try:
        entry, identity=compatibility.select(root,a.upstream_commit,a.allow_non_git,a.require_admin_assets)
        report.update(identity)
        result=patches(root, entry)
        # Lint every resulting PHP file in a temporary directory; never overwrite on failed preflight.
        import tempfile
        with tempfile.TemporaryDirectory() as td:
            for rel,b in result.items():
                if rel.endswith('.php'):
                    f=pathlib.Path(td)/'lint.php';f.write_bytes(b)
                    subprocess.run(['php','-l',str(f)],check=True,stdout=subprocess.DEVNULL)
        report.update(status='source_preflight_passed',patched_files=len(entry['patch_files']),
            additive_files=len(result)-len(entry['patch_files']),
            migration_files=sorted(rel for rel in result if rel.startswith('database/migrations/')))
    except Exception as exc:
        report['status']='blocked';report['production_ready']=False
        report['reason']=str(exc)
        if a.report:a.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
        raise
    if a.report:a.report.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
    print('Preflight OK:',len(result),'files; no database changes. Admin assets:',identity['admin_assets'])
    for rel in sorted(result): print(' ',rel)
    if a.check: return
    if backup.exists(): raise ValueError('backup path already exists; use a fresh directory')
    backup.mkdir(parents=True,mode=0o700); os.chmod(backup,0o700)
    manifest={'root':str(root),'baseline':identity['upstream_commit'],'compatibility':report,'files':{}}
    for rel,b in result.items():
        dst=compatibility.safe_destination(root,rel); exists=dst.exists(); orig=dst.read_bytes() if exists else b''
        if exists:
            out=backup/'original'/rel;out.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dst,out)
        manifest['files'][rel]={'original':exists,'original_sha256':digest(orig),'patched_sha256':digest(b)}
    (backup/'manifest.json').write_text(json.dumps(manifest,indent=2))
    written=[]
    try:
        for rel,b in result.items():
            dst=compatibility.safe_destination(root,rel);dst.parent.mkdir(parents=True,exist_ok=True);tmp=dst.with_name(dst.name+'.xse.tmp')
            # Exclusive creation avoids following an existing temporary symlink.
            with tmp.open('xb') as handle:handle.write(b)
            if dst.exists(): shutil.copystat(dst,tmp)
            os.replace(tmp,dst);written.append(rel)
    except Exception:
        for rel in reversed(written):
            if manifest['files'][rel]['original']: shutil.copy2(backup/'original'/rel,root/rel)
            else: (root/rel).unlink()
        raise
    print('Applied. Review diff, run the dedicated migration, clear Laravel cache and restart application/queue workers in staging.')

if __name__=='__main__':
    try: main()
    except Exception as e: print('ERROR:',e,file=sys.stderr);sys.exit(1)
