#!/usr/bin/env python3
"""Generate an opt-in, UI-only overlay on the exact RC1 panel."""
import argparse
import hashlib
import json
import sys
from pathlib import Path
BASE=Path(__file__).resolve().parent
sys.path.insert(0,str(BASE.parent/'patches'))
from registry import Registry, blob, locked_file
import transaction
REGISTRY=Registry()
REQUIRED={'001','002','003','004','005','006','007','008','009','010','011','012','013','014','015','016'}
BUNDLE='public/assets/admin/assets/index-CEIYH7i8.js'
PRODUCT='public/snell-extension/product.js'
STYLE='public/snell-extension/product.css'
VIEW='resources/views/snell-extension/product.blade.php'
CONFIG='config/snell-extension.php'
MACHINE='app/Http/Controllers/V2/Admin/Server/MachineController.php'
ADMIN='resources/views/admin.blade.php'
LOCK=REGISTRY.lock
def replace(text,old,new,label):
    count=text.count(old)
    if count!=1:raise ValueError(f'{label}: expected one anchor, found {count}')
    return text.replace(old,new,1)
def source(root,rel):
    p=locked_file(root,rel)
    data=p.read_bytes()
    if rel in LOCK and blob(data)!=LOCK[rel]:raise ValueError(f'RC1 fingerprint mismatch: {rel}')
    return data.decode('utf-8')
def native_bundle(text):
    return text+'\n'+REGISTRY.fragment('008','quality.js')+'\n'+REGISTRY.fragment('014','settings.js')+'\n'+REGISTRY.fragment('015','settings.js')+'\n'+REGISTRY.fragment('016','kernels.js')+'\n'+REGISTRY.fragment('012','page.js')+REGISTRY.fragment('013','native-card.js')+'\n'+REGISTRY.fragment('013','associated.js')+'\n'+REGISTRY.fragment('003','native-form.js')+'\n'+REGISTRY.fragment('004','native-list.js')+'\n'+REGISTRY.fragment('005','contract.js')+REGISTRY.fragment('005','node-form.js')+'\n'+REGISTRY.fragment('006','native-list.js')+'\n'+REGISTRY.fragment('007','contract.js')+REGISTRY.fragment('007','actions.js')+'\n'
def module_panels():
    return ''.join(REGISTRY.fragment(pid,'panel.html') for pid in ('008','009','010'))
def controller():
    # Shared closure; explicit slots preserve the accepted RC2 execution order.
    return (REGISTRY.fragment('012','controller-head.js')
        +REGISTRY.fragment('012','read-only-helpers.js')
        +REGISTRY.fragment('008','quality.js')
        +"    let monitorExpiry;\n"
        +'    function renderReadOnly(nodes){\n'
        +REGISTRY.fragment('008','render.js')
        +REGISTRY.fragment('009','render.js')
        +REGISTRY.fragment('010','render.js')
        +'    }\n'
        +REGISTRY.fragment('012','context.js')+REGISTRY.fragment('009','controller.js')
        +REGISTRY.fragment('013','machine-entries.js')+REGISTRY.fragment('010','controller.js')
        +REGISTRY.fragment('012','route.js')+REGISTRY.fragment('013','card.js')
        +REGISTRY.fragment('014','bridge.js')
        +REGISTRY.fragment('015','bridge.js')
        +REGISTRY.fragment('016','bridge.js')
        +REGISTRY.fragment('003','bridge.js')+REGISTRY.fragment('004','bridge.js')+REGISTRY.fragment('005','bridge.js')+REGISTRY.fragment('006','bridge.js')+REGISTRY.fragment('007','bridge.js')+REGISTRY.fragment('012','tail.js'))
def product_js(text):
    text=replace(text,"    const $=id=>document.getElementById('xse-product-'+id);\n    const dialog=$('dialog'),launcher=$('open');if(!dialog||!launcher)return;", """    const dialog=document.getElementById('xse-product-dialog');if(!dialog)return;
    // React can detach our host before its passive effect cleanup. Keep
    // lookups inside the retained dialog rather than the live document.
    const $=id=>dialog.querySelector('#xse-product-'+id);""",'detached DOM lifecycle')
    text=replace(text,"$('advanced').open=false;resources=","$('advanced').open=true;resources=",'advanced reset')
    text=replace(text,'resources={group,machine,scope:scopes};choices();render(nodes);renderMachineScopes();','resources={group,machine,scope:scopes};choices();render(nodes);renderMachineScopes();renderReadOnly(nodes);','refresh')
    start="    launcher.addEventListener('click',()=>{"
    end="    document.addEventListener('visibilitychange'"
    if text.count(start)!=1 or text.count(end)!=1:raise ValueError('launcher anchors changed')
    lo=text.index(start);hi=text.index(end,lo)
    text=text[:lo]+"    $('close').addEventListener('click',()=>{location.hash='#/server/machine';});\n"+text[hi:]
    marker='    // Keep the extension entry beside the native "Add server" action.'
    if text.count(marker)!=1 or not text.rstrip().endswith('})();'):raise ValueError('launcher placement changed')
    return text.split(marker,1)[0]+controller()+'\n})();\n'
def product_view(text,assets):
    # Static layout anchors were transformed by 012; asset paths remain dynamic.
    text=replace(text,'/snell-extension/product.css','/'+assets+'/product.css','css')
    text=replace(text,'/snell-extension/product.js','/'+assets+'/product.js','js')
    text=replace(text,'</details>\n    </div>','</details>\n'+module_panels()+'\n    </div>','five modules')
    for k in ['monitor','billing','maintenance']:
        text=replace(text,f'data-xse-panel="{k}" hidden',f'data-xse-panel="{k}" id="xse2-panel-{k}" role="tabpanel" aria-labelledby="xse2-tab-{k}" hidden','aria')
    return text
def build_plan(selected=None):
    order=REGISTRY.plan(selected)
    if set(order)!=REQUIRED:
        raise ValueError('RC2 runnable profile requires exactly the full set of wired patches; use registry --check --patch for partial validation')
    return order
def recipe_sha256(order):
    recipe={'input_lock':REGISTRY.lock,'patches':{pid:REGISTRY.patches[pid] for pid in order},
            'operations':{pid:REGISTRY.operations[pid] for pid in order},
            'fragments':{pid:REGISTRY.fragments[pid] for pid in order},
            'tools':{p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in (Path(__file__),Path(transaction.__file__),Path(sys.modules['registry'].__file__))}}
    return hashlib.sha256(json.dumps(recipe,sort_keys=True,ensure_ascii=False).encode('utf-8')).hexdigest()
def build(root, selected=None):
    order=build_plan(selected)
    original=REGISTRY.read_inputs(root)
    patched=REGISTRY.transform(original,order)
    new=native_bundle(patched[BUNDLE])
    name='assets/index-xse-rc2-'+hashlib.sha256(new.encode()).hexdigest()[:16]+'.js'
    js=product_js(patched[PRODUCT]);css=patched[STYLE]+'\n'+REGISTRY.fragment('011','shell.css')
    assets='snell-extension/rc2-'+hashlib.sha256((js+css+original[VIEW]+module_panels()).encode()).hexdigest()[:16]
    admin=source(root,ADMIN)
    gate="""sort($locales);
    $xseRc2Ui = config('app.debug') === false
        && filter_var(config('snell-extension.rc2_ui', false), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('snell-extension.native_preview', false), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('snell-extension.native_product_admin', false), FILTER_VALIDATE_BOOLEAN)
        && filter_var(config('snell-extension.native_machine_integration', false), FILTER_VALIDATE_BOOLEAN)
        && isset($scripts['assets/index-CEIYH7i8.js'])
        && file_exists(public_path('assets/admin/REPLACEMENT'));
""".replace('REPLACEMENT',name)
    admin=replace(admin,'sort($locales);',gate,'Blade gate')
    admin=replace(admin,'src="/assets/admin/{{ $js }}"','src="/assets/admin/{{ $xseRc2Ui && $js === \'assets/index-CEIYH7i8.js\' ? \''+name+'\' : $js }}"','entry select')
    admin=replace(admin,"    @include('snell-extension.product')","    @if($xseRc2Ui)\n      @include('snell-extension.rc2')\n    @else\n    @include('snell-extension.product')",'new view')
    admin=replace(admin,"      @include('snell-extension.node')\n    @endif\n  @endif","      @include('snell-extension.node')\n    @endif\n    @endif\n  @endif",'fallback')
    config=replace(patched[CONFIG],"return ['billing_mode'","return ['rc2_ui' => env('XSE_RC2_UI', false), 'billing_mode'",'config')
    result={'public/assets/admin/'+name:new,'public/'+assets+'/product.js':js,'public/'+assets+'/product.css':css,'resources/views/snell-extension/rc2.blade.php':product_view(patched[VIEW],assets),ADMIN:admin,CONFIG:config,MACHINE:patched[MACHINE]}
    for rel in result:
        path=transaction.safe_path(root,rel)
        if rel not in [ADMIN,CONFIG,MACHINE] and path.exists():raise ValueError(f'output already exists: {rel}')
    return result
def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('root',type=Path)
    g=p.add_mutually_exclusive_group(required=True)
    for flag in ('--check','--apply','--status','--rollback'):
        g.add_argument(flag,action='store_true')
    p.add_argument('--patch',action='append',metavar='ID')
    a=p.parse_args()
    if a.patch and (a.status or a.rollback):p.error('--patch is only valid for --check/--apply')
    root=a.root.resolve()
    if not (root/'artisan').is_file():raise ValueError('not Xboard root')
    with transaction.workspace_lock(root):
        if (a.status or a.rollback) and transaction.state_dir(root).exists():
            for rel in LOCK:
                if rel not in (CONFIG,MACHINE):source(root,rel)
        if a.status:
            info=transaction.status(root)
            print(json.dumps(info,ensure_ascii=False,indent=2,sort_keys=True))
            return 1 if info['state'] in ('drifted','recovery-required') else 0
        if a.rollback:
            if not transaction.rollback(root):
                raise ValueError('no managed overlay; use the original RC1 image for legacy rollback')
            print('RC2 overlay: rollback verified')
            return 0
        if transaction.state_dir(root).exists():
            raise ValueError('managed overlay already exists; use --status or --rollback')
        order=build_plan(a.patch)
        result=build(root,order)
        for rel,content in result.items():print(rel,hashlib.sha256(content.encode()).hexdigest())
        if a.apply:
            transaction.apply(root,result,order,recipe_sha256(order))
        print('RC2 overlay:', 'applied' if a.apply else 'preflight passed', '; original bundle and RC1 product assets unchanged')
        return 0
if __name__=='__main__':
    try:sys.exit(main())
    except (ValueError,OSError,RuntimeError) as exc:
        print(f'RC2 overlay error: {exc}',file=sys.stderr);sys.exit(1)
