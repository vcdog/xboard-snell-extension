#!/usr/bin/env python3
"""Generate an opt-in, UI-only overlay on the exact RC1 panel."""
import argparse
import hashlib
from pathlib import Path
BASE=Path(__file__).resolve().parent
BUNDLE='public/assets/admin/assets/index-CEIYH7i8.js'
PRODUCT='public/snell-extension/product.js'
STYLE='public/snell-extension/product.css'
VIEW='resources/views/snell-extension/product.blade.php'
CONFIG='config/snell-extension.php'
ADMIN='resources/views/admin.blade.php'
LOCK={BUNDLE:'5330d58c30fd553a57624eef6992bd2bbaa9f828',PRODUCT:'893b284dc0caa729427dccb17c51850941ee9241',STYLE:'f424823f2806e57914d92fc129957842c712043c',VIEW:'f78456b3ff57d818c66dd82566b3db921498e29e',CONFIG:'e67b5f67954e2cf7a893e3b50a604292a76d7c4f'}
def blob(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()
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
    menu='{id:"route-management",title:"nav:routeManagement",label:"",href:"/server/route",icon:Q.jsx(mf,{size:18})}'
    text=replace(text,menu,menu+',{id:"snell-extension",title:"",rawTitle:"Snell 扩展",label:"",href:"/server/snell",icon:Q.jsx(_f,{size:18})}','native menu')
    route='{path:"machine",lazy:async()=>({Component:(await xp(async()=>{const{default:e}=await Promise.resolve().then(()=>B3t);return{default:e}},void 0,import.meta.url)).default})}'
    text=replace(text,route,route+',{path:"snell",Component:XseRc2Page}','authenticated server route')
    detail='Q.jsx(I3t,{machineId:e.id,t:i}),Q.jsx(R3t,{machineId:e.id,open:t,t:i}),Q.jsx(M3t,{machineId:e.id,machineName:e.name,open:t,t:i,onNavigate:d})'
    text=replace(text,detail,detail+',Q.jsx(XseRc2MachineCard,{machineId:e.id,open:t,onNavigate:r})','A3t detail')
    return text+'\n'+local('native-components.js')+'\n'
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
    return text.split(marker,1)[0]+local('controller.js')+'\n})();\n'
def product_view(text,assets):
    # RC2 has one sidebar entry; omit the legacy launcher entirely, not just CSS-hide it.
    text=replace(text,'<button type="button" id="xse-product-open" class="xse-launch" hidden>Snell 扩展部署</button>\n','','legacy launcher removal')
    text=replace(text,'/snell-extension/product.css','/'+assets+'/product.css','css')
    text=replace(text,'/snell-extension/product.js','/'+assets+'/product.js','js')
    text=replace(text,'<strong>Snell 服务器管理</strong>','<strong>Snell 扩展</strong>','title')
    text=replace(text,'复用 Xboard Machine 身份，独立部署 xbctl-snell，不修改原生 xboard-node','节点管理 / Snell 扩展 · 复用原生服务器、用户、权限组及账本','subtitle')
    text=replace(text,'id="xse-product-close">关闭','id="xse-product-close">返回服务器管理','return')
    tabs=[('servers','服务器管理'),('nodes','节点管理'),('monitor','运行监控'),('billing','流量与对账'),('maintenance','配置维护')]
    nav='<div id="xse-product-tabs" class="xse2-tabs" role="tablist" aria-label="Snell 扩展功能">'+''.join(
        f'<button type="button" role="tab" id="xse2-tab-{k}" data-xse-tab="{k}" aria-controls="{("xse-product-advanced" if k=="nodes" else "xse2-panel-"+k)}" aria-selected="{str(i==0).lower()}" tabindex="{0 if i==0 else -1}">{v}</button>' for i,(k,v) in enumerate(tabs))+'</div>'
    text=replace(text,'<div id="xse-product-content" hidden>','<div id="xse-product-content" hidden>\n'+nav+'\n<p id="xse-product-context-note" hidden></p>\n<div data-xse-panel="servers" id="xse2-panel-servers" role="tabpanel" aria-labelledby="xse2-tab-servers">','tabs')
    text=replace(text,'<details id="xse-product-advanced">','</div>\n        <details id="xse-product-advanced" data-xse-panel="nodes" role="tabpanel" aria-labelledby="xse2-tab-nodes" open hidden>','node panel')
    text=replace(text,'<summary>Snell 节点管理、权限组、倍率及订阅发布</summary>','<summary hidden>Snell 节点管理</summary>','disclosure')
    text=replace(text,'</details>\n    </div>','</details>\n'+local('modules.html')+'\n    </div>','five modules')
    for k in ['monitor','billing','maintenance']:
        text=replace(text,f'data-xse-panel="{k}" hidden',f'data-xse-panel="{k}" id="xse2-panel-{k}" role="tabpanel" aria-labelledby="xse2-tab-{k}" hidden','aria')
    return text
def build(root):
    original={rel:source(root,rel) for rel in LOCK}
    new=native_bundle(original[BUNDLE])
    name='assets/index-xse-rc2-'+hashlib.sha256(new.encode()).hexdigest()[:16]+'.js'
    js=product_js(original[PRODUCT]);css=original[STYLE]+'\n'+local('shell.css')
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
    config=replace(original[CONFIG],"return ['billing_mode'","return ['rc2_ui' => env('XSE_RC2_UI', false), 'billing_mode'",'config')
    result={'public/assets/admin/'+name:new,'public/'+assets+'/product.js':js,'public/'+assets+'/product.css':css,'resources/views/snell-extension/rc2.blade.php':product_view(original[VIEW],assets),ADMIN:admin,CONFIG:config}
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
