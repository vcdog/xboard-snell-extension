#!/usr/bin/env python3
"""Stage the exact RC1 UI on checked-out upstream sources and verify the overlay."""
import importlib.util
import pathlib
import os
import json
import re
import runpy
import shutil
import subprocess
import sys
import tempfile

from build import ADMIN,BASE,BUNDLE,CONFIG,LOCK,MACHINE,PRODUCT,STYLE,VIEW,REGISTRY,blob,build
REPO=BASE.parents[1]
def main():
    upstream,dist,root=map(pathlib.Path,sys.argv[1:4])
    for rel in [PRODUCT,STYLE,VIEW,CONFIG]:
        dst=root/rel;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(REPO/'panel/files'/rel,dst)
    for rel in (ADMIN,MACHINE):
        dst=root/rel;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(upstream/rel,dst)
    # Reproduce the RC1 admin shell using the actual pinned servers adapter.
    adapter=REPO/'panel/adapters/xboard/e68fec50ef48d86f7666c5ff5e758f2a6e9fa313/servers.py'
    def patch(rel,edits):
        if rel not in (ADMIN,MACHINE):return
        dst=root/rel
        text=dst.read_text(encoding='utf-8')
        for old,new in edits:
            assert text.count(old)==1
            text=text.replace(old,new,1)
        dst.write_text(text,encoding='utf-8')
    runpy.run_path(str(adapter))['apply'](patch)
    shutil.copytree(dist,root/'public/assets/admin',ignore=shutil.ignore_patterns('.git'),dirs_exist_ok=True)
    (root/'artisan').write_text('<?php // source fixture only\n')
    original={rel:(root/rel).read_bytes() for rel in [*LOCK,ADMIN]}
    manifest=(root/'public/assets/admin/manifest.json').read_bytes()
    subprocess.run([sys.executable,str(BASE/'build.py'),str(root),'--check'],check=True)
    assert all((root/rel).read_bytes()==data for rel,data in original.items())
    # Refuse changed bytes even if semantic anchors remain.
    p=root/BUNDLE;p.write_bytes(original[BUNDLE]+b'\n')
    try:
        build(root)
    except ValueError as exc:
        assert 'fingerprint mismatch' in str(exc)
    else:
        raise AssertionError('modified native bundle was accepted')
    finally:p.write_bytes(original[BUNDLE])
    # Verify migrated navigation against the exact previous RC2 substitutions.
    raw=original[BUNDLE].decode('utf-8')
    subprocess.run(['node',str(BASE.parent/'patches/005-node-form/verify_anchors.cjs'),str(root/BUNDLE)],check=True)
    subprocess.run(['node',str(BASE.parent/'patches/006-node-list/verify_anchors.cjs'),str(root/BUNDLE)],check=True)
    subprocess.run(['node',str(BASE.parent/'patches/007-node-actions/verify_anchors.cjs'),str(root/BUNDLE)],check=True)
    menu='{id:"route-management",title:"nav:routeManagement",label:"",href:"/server/route",icon:Q.jsx(mf,{size:18})}'
    route='{path:"machine",lazy:async()=>({Component:(await xp(async()=>{const{default:e}=await Promise.resolve().then(()=>B3t);return{default:e}},void 0,import.meta.url)).default})}'
    expected=raw.replace(menu,menu+',{id:"snell-extension",title:"",rawTitle:"Snell 扩展",label:"",href:"/server/snell",icon:Q.jsx(_f,{size:18})}',1).replace(route,route+',{path:"snell",Component:XseRc2Page}',1)
    assert REGISTRY.plan()==['001','002','012','003','013','004','005','006','007','008','009','010','011','014','015','016']
    assert REGISTRY.plan(['016'])==['001','012','003','013','016']
    assert REGISTRY.plan(['014'])==['001','012','003','013','014']
    assert REGISTRY.plan(['015'])==['001','012','003','013','014','015']
    assert raw.count('name:"server_ws_enable"')==1
    assert raw.count('subscribe.show_protocol_to_server.description')==1
    assert REGISTRY.plan(['004'])==['001','002','012','003','013','004']
    assert REGISTRY.plan(['005'])==['001','012','003','005']
    assert REGISTRY.plan(['006'])==['001','002','012','003','013','004','005','006']
    assert REGISTRY.plan(['007'])==['001','012','003','005','002','013','004','006','007']
    inputs=REGISTRY.read_inputs(root)
    assert REGISTRY.transform(inputs,['001'])[BUNDLE]==expected
    assert REGISTRY.plan(['013'])==['001','012','003','013']
    assert REGISTRY.plan(['002'])==['001','002']
    assert 'inventory.machine_id' in REGISTRY.transform(inputs,['002'])[MACHINE]
    assert REGISTRY.plan(['008'])==['001','012','008']
    assert REGISTRY.plan(['009'])==['001','012','009']
    assert REGISTRY.plan(['010'])==['001','012','003','013','010']
    assert REGISTRY.plan(['011'])==['001','012','003','013','011']
    assert REGISTRY.transform(inputs,['011'])[STYLE]==inputs[STYLE]
    theme=REGISTRY.fragment('011','shell.css')
    assert 'hsl(var(--background,' in theme and '@media(max-width:640px)' in theme
    assert REGISTRY.transform(inputs,['008'])[PRODUCT]==inputs[PRODUCT]
    assert '无效只读接口' in REGISTRY.transform(inputs,['009'])[PRODUCT]
    for pid,key in [('008','monitor'),('009','billing'),('010','maintenance')]:
        assert REGISTRY.fragment(pid,'panel.html').count(f'data-xse-panel="{key}"')==1
    assert 'id="xse-product-open"' not in REGISTRY.transform(inputs,['012'])[VIEW]
    assert 'Q.jsx(XseRc2MachineCard,' not in REGISTRY.transform(inputs,['012'])[BUNDLE]
    assert REGISTRY.transform(inputs)['public/assets/admin/assets/index-CEIYH7i8.js'].count('Q.jsx(XseRc2MachineCard,')==1
    assert REGISTRY.transform(inputs)[BUNDLE].count('Q.jsx(XseNativeKernel,')==2
    for pid in REGISTRY.plan():
        report=REGISTRY.verify_selection(inputs,[pid])
        assert pid in report['patches'] and report['mode']=='read-only-validation'
    cmd=[sys.executable,str(BASE/'build.py'),str(root)]
    report=json.loads(subprocess.check_output([sys.executable,str(BASE.parent/'patches/registry.py'),'--check',str(root),'--patch','009']))
    assert report['patches']==['001','012','009']
    rejected=subprocess.run(cmd+['--check','--patch','009'],capture_output=True,text=True)
    assert rejected.returncode!=0 and 'requires exactly' in rejected.stderr
    # Compare all generated paths and SHA256s against the last accepted implementation.
    baseline=os.environ.get('XSE_RC2_BASELINE_BUILD')
    if baseline:
        command=[sys.executable,str(BASE/'build.py'),str(root),'--check']
        before=subprocess.check_output([sys.executable,baseline,str(root),'--check'])
        after=subprocess.check_output(command)
        # UI-06/11 changes native UI assets and generated Blade, not the count controller.
        def stable(output):
            return {line.split(' ',1)[0]:line.split(' ',1)[1] for line in output.decode().splitlines()
                    if line.startswith((MACHINE+' ',CONFIG+' '))}
        assert stable(before)==stable(after) and len(stable(after))==2
        print('PASS UI-06/07/11 preserves UI-05 controller and config')
    result=build(root)
    bundle_rel=next(p for p in result if '/index-xse-rc2-' in p)
    script_rel=next(p for p in result if '/rc2-' in p and p.endswith('/product.js'))
    css_rel=next(p for p in result if '/rc2-' in p and p.endswith('/product.css'))
    assert result[css_rel]==REGISTRY.transform(inputs)[STYLE]+'\n'+theme
    assert result[css_rel].count(theme)==1
    assert result[bundle_rel].count('id:"snell-extension"')==1
    assert 'rawTitle:"Snell 扩展"' in result[bundle_rel]
    assert re.search(r'id:"route-management"[^}]*\}\)[^}]*\},\{id:"snell-extension"', result[bundle_rel]), 'extension must follow route management'
    rc2_view=result['resources/views/snell-extension/rc2.blade.php']
    assert 'id="xse-product-open"' not in rc2_view
    assert 'id="xse-product-open"' in original[VIEW].decode('utf-8')
    assert 'launcher.' not in result[script_rel]
    assert rc2_view.count('data-xse-tab=')==5
    assert rc2_view.count('id="xse-rc2-native-server-host"')==1
    assert 'hidden aria-hidden="true" inert data-xse-legacy-server-dom' in rc2_view
    assert 'function F3t({snellOnly:xseOnly=false}={})' in result[bundle_rel]
    assert 'snell_enabled:true' in result[bundle_rel]
    assert result[bundle_rel].count('path:"snell",Component:XseRc2Page')==1
    assert result[bundle_rel].count('Q.jsx(XseRc2MachineCard,')==1
    assert result[bundle_rel].count('Q.jsx(XseRc2WatchSettings,')==1
    assert result[bundle_rel].count('Q.jsx(XseSubscriptionLabels,')==1
    assert result[bundle_rel].count('function XseSubscriptionLabels()')==1
    assert result[script_rel].count("xseMachineRequest('/subscription-labels'")==1
    assert result[bundle_rel].count('name:"server_ws_enable"')==1
    assert 'function n3t(' in result[bundle_rel] and 'function F3t(' in result[bundle_rel]
    assert 'function XseRc2NodeSubmit(' in result[bundle_rel] and 'type:"snell"' in result[bundle_rel]
    assert 'function X5t({snellOnly:xseOnly=false}={})' in result[bundle_rel]
    assert 'window.xseRc2ServerNodeInventory()' in result[bundle_rel]
    assert rc2_view.count('id="xse-rc2-native-node-host"')==1
    assert 'hidden aria-hidden="true" inert data-xse-legacy-node-dom' in rc2_view
    assert 'function XseRc2NodeActionContract()' in result[bundle_rel]
    assert 'window.xseRc2NodeActionRequest' in result[script_rel]
    subprocess.run(['node','--input-type=module','--check'],input=result[bundle_rel],text=True,check=True)
    subprocess.run(['node','--check'],input=result[script_rel],text=True,check=True)
    subprocess.run([sys.executable,str(BASE/'build.py'),str(root),'--apply'],check=True)
    assert all((root/rel).read_bytes()==original[rel] for rel in LOCK if rel not in (CONFIG,MACHINE))
    assert (root/'public/assets/admin/manifest.json').read_bytes()==manifest
    assert "env('XSE_RC2_UI', false)" in (root/CONFIG).read_text()
    assert "@include('snell-extension.product')" in (root/ADMIN).read_text()
    assert "@include('snell-extension.rc2')" in (root/ADMIN).read_text()
    subprocess.run(['php','-l',str(root/CONFIG)],check=True)
    subprocess.run(['php','-l',str(root/MACHINE)],check=True)
    subprocess.run(['php',str(BASE.parent/'patches/002-server-count/test_count.php'),str(root/MACHINE)],check=True)
    info=json.loads(subprocess.check_output(cmd+['--status']))
    assert info['state']=='applied' and info['patches']==REGISTRY.plan()
    repeated=subprocess.run(cmd+['--apply'],capture_output=True,text=True)
    assert repeated.returncode!=0 and 'already exists' in repeated.stderr
    assert all((root/rel).read_text(encoding='utf-8')==content for rel,content in result.items())
    subprocess.run(cmd+['--rollback'],check=True)
    assert all((root/rel).read_bytes()==data for rel,data in original.items())
    assert all(not (root/rel).exists() for rel in result if rel not in [ADMIN,CONFIG,MACHINE])
    assert (root/'public/assets/admin/manifest.json').read_bytes()==manifest
    assert json.loads(subprocess.check_output(cmd+['--status']))['state']=='unmanaged'
    selected=[flag for pid in REGISTRY.plan() for flag in ('--patch',pid)]
    subprocess.run(cmd+['--apply']+selected,check=True)
    assert all((root/rel).read_text(encoding='utf-8')==content for rel,content in result.items())
    print('PASS locked upstream, selected validation, parity, managed apply/status/repeat/rollback/reapply and RC1 fallback')
if __name__=='__main__':main()
