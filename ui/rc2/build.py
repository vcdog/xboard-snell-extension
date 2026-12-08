#!/usr/bin/env python3
"""Generate an opt-in, UI-only overlay on the exact RC1 panel."""
import argparse
import hashlib
import sys
from pathlib import Path
BASE=Path(__file__).resolve().parent
sys.path.insert(0,str(BASE.parent/'patches'))
from registry import Registry, blob
REGISTRY=Registry()
BUNDLE='public/assets/admin/assets/index-CEIYH7i8.js'
PRODUCT='public/snell-extension/product.js'
STYLE='public/snell-extension/product.css'
VIEW='resources/views/snell-extension/product.blade.php'
CONFIG='config/snell-extension.php'
ADMIN='resources/views/admin.blade.php'
LOCK=REGISTRY.lock
def replace(text,old,new,label):
    count=text.count(old)
    if count!=1:raise ValueError(f'{label}: expected one anchor, found {count}')
    return text.replace(old,new,1)
def source(root,rel):
    p=root/rel
    if not p.is_file() or p.is_symlink():raise ValueError(f'missing/symlink source: {rel}')
    data=p.read_bytes()
    if rel in LOCK and blob(data)!=LOCK[rel]:raise ValueError(f'RC1 fingerprint mismatch: {rel}')
    return data.decode('utf-8')
def local(name):return (BASE/name).read_text(encoding='utf-8')
def native_bundle(text):
    return text+'\n'+REGISTRY.fragment('012','page.js')+REGISTRY.fragment('013','native-card.js')+'\n'
def controller():
    # Preserve the prior closure order until P02.3 moves the remaining modules.
    return (REGISTRY.fragment('012','controller-head.js')+local('controller.js')
        +REGISTRY.fragment('012','context.js')+local('controller-billing.js')
        +REGISTRY.fragment('013','machine-entries.js')+local('controller-maintenance.js')
        +REGISTRY.fragment('012','route.js')+REGISTRY.fragment('013','card.js')
        +REGISTRY.fragment('012','tail.js'))
def product_js(text):
    text=replace(text,"    const $=id=>document.getElementById('xse-product-'+id);\n    const dialog=$('dialog'),launcher=$('open');if(!dialog||!launcher)return;", """    const dialog=document.getElementById('xse-product-dialog');if(!dialog)return;
    // React can detach our host before its passive effect cleanup. Keep
    // lookups inside the retained dialog rather than the live document.
    const $=id=>dialog.querySelector('#xse-product-'+id);""",'detached DOM lifecycle')
    text=replace(text,'async function request(path,data){','async function request(path,data,kind="product"){','request signature')
    text=replace(text,'const response=await fetch(xseProductBase(dialog.dataset.apiBase)+path,{',r"""const base=xseProductBase(dialog.dataset.apiBase);
        if(kind!=='product'&&(kind!=='native'||data!==undefined||!/^\/(monthly|reconciliation\/pending)\?/.test(path)))throw Error('无效只读接口');
        const response=await fetch((kind==='native'?base.replace(/\/product$/,'/native'):base)+path,{""",'readonly allowlist')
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
    text=replace(text,'</details>\n    </div>','</details>\n'+local('modules.html')+'\n    </div>','five modules')
    for k in ['monitor','billing','maintenance']:
        text=replace(text,f'data-xse-panel="{k}" hidden',f'data-xse-panel="{k}" id="xse2-panel-{k}" role="tabpanel" aria-labelledby="xse2-tab-{k}" hidden','aria')
    return text
def build(root):
    original=REGISTRY.read_inputs(root)
    patched=REGISTRY.transform(original)
    new=native_bundle(patched[BUNDLE])
    name='assets/index-xse-rc2-'+hashlib.sha256(new.encode()).hexdigest()[:16]+'.js'
    js=product_js(patched[PRODUCT]);css=patched[STYLE]+'\n'+local('shell.css')
    assets='snell-extension/rc2-'+hashlib.sha256((js+css+original[VIEW]+local('modules.html')).encode()).hexdigest()[:16]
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
    result={'public/assets/admin/'+name:new,'public/'+assets+'/product.js':js,'public/'+assets+'/product.css':css,'resources/views/snell-extension/rc2.blade.php':product_view(patched[VIEW],assets),ADMIN:admin,CONFIG:config}
    for rel in result:
        if rel not in [ADMIN,CONFIG] and (root/rel).exists():raise ValueError(f'output already exists: {rel}')
    return result
def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('root',type=Path);g=p.add_mutually_exclusive_group(required=True);g.add_argument('--check',action='store_true');g.add_argument('--apply',action='store_true');a=p.parse_args()
    root=a.root.resolve()
    if not (root/'artisan').is_file():raise ValueError('not Xboard root')
    result=build(root)
    for rel,content in result.items():print(rel,hashlib.sha256(content.encode()).hexdigest())
    if a.apply:
        for rel,content in result.items():
            dest=root/rel;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_text(content,encoding='utf-8')
    print('RC2 overlay:', 'applied' if a.apply else 'preflight passed', '; original bundle and RC1 product assets unchanged')
if __name__=='__main__':main()
