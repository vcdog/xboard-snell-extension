'use strict';
// Real pinned upstream bundle and real generated extension assets, synthetic
// API responses only. No access to a live panel or real credentials.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const root=path.resolve(process.argv[2]);
const origin='https://cloud-test.ijeko.com',admin='/api/v2/xse-ci-admin';
const token='Bearer synthetic-ui-admin',now=Math.floor(Date.now()/1000);
const machines=[{id:14,name:'SG-server-01',notes:'Native fixture',is_active:true,last_seen_at:now,servers_count:3,load_status:{cpu:1,mem:{used:100,total:1000},disk:{used:200,total:1000},net:{in_speed:0,out_speed:0},updated_at:now}}];
const scopes=[{id:3,name:'SG Snell',kind:'machine',native_machine_id:14,enabled:true,machine_admission_enabled:true,last_seen:now}];
const nodes=[{node_id:53,name:'sg-snell-02',native_machine_id:14,scope_id:3,host:'example.invalid',port:43311,version:6,mode:'default',rate:'1.00',group_ids:[3],state:'enabled',network_mode:true,network_ready:true,published:true,publication_enabled:true,revision:1,last_snapshot_at:now,traffic_upload:'100',traffic_download:'200',runtime:{online_users:1,connections:2,observed_at:now,metrics:{kernel_status:true}}}];
const state={machine_id:14,machine_active:true,native_last_seen_at:now,snell_enabled:true,admission_available:true,scope_id:3,snell_last_seen_at:now,snell_runtime_status:'online',maintenance:null,nodes:[{id:53,name:nodes[0].name}]};
const staticDir=path.join(root,'public/assets/admin/assets');
const patched=fs.readdirSync(staticDir).find(x=>x.startsWith('index-xse-rc2-')&&x.endsWith('.js'));
assert.ok(patched);
const manifest=JSON.parse(fs.readFileSync(path.join(root,'public/assets/admin/manifest.json'),'utf8'));
const locales=fs.readdirSync(path.join(root,'public/assets/admin/locales')).filter(x=>x.endsWith('.js'));
let enabled=true;
function html(){
    const view=fs.readFileSync(path.join(root,'resources/views/snell-extension',enabled?'rc2.blade.php':'product.blade.php'),'utf8')
        .replace(/\{\{--[\s\S]*?--\}\}/g,'')
        .replace(/\{\{ \$secure_path \}\}/g,'xse-ci-admin')
        .replace(/\{\{ config\('snell-extension\.product_admin_origin'\) \?: config\('app\.url'\) \}\}/g,origin)
        .replace(/\{\{ config\('snell-extension\.candidate_release_tag'\) \}\}/g,'m6.9-uat-r5-rc1')
        .replace(/\{\{ config\('snell-extension\.candidate_node_revision'\) \}\}/g,'a'.repeat(40))
        .replace(/\{\{ config\('snell-extension\.candidate_core_revision'\) \}\}/g,'b'.repeat(40));
    assert.ok(!view.includes('{{'));
    const entry=manifest['index.html'];
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'+
        '<script>window.settings={base_url:"/",title:"Xboard RC2 synthetic",version:"e68fec5",secure_path:"xse-ci-admin"}</script>'+
        (entry.css||[]).map(f=>'<link rel="stylesheet" href="/assets/admin/'+f+'">').join('')+
        locales.map(f=>'<script src="/assets/admin/locales/'+f+'"></script>').join('')+
        '<script type="module" src="/assets/admin/'+(enabled?'assets/'+patched:entry.file)+'"></script></head><body><div id="root"></div>'+view+'</body></html>';
}
const calls=[];
async function main(){
    const browser=await chromium.launch({headless:true});
    const page=await browser.newPage({viewport:{width:1440,height:1000}});
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    try{
        await page.addInitScript(({token})=>{
            localStorage.setItem('XBOARD_ACCESS_TOKEN',JSON.stringify({value:token,expire:Date.now()+3600000}));
            localStorage.setItem('i18nextLng','zh-CN');
            localStorage.setItem('vite-ui-theme','light');
        },{token});
        await page.route('**/*',async route=>{
            const req=route.request(),u=new URL(req.url());
            if(u.origin!==origin)return route.abort();
            if(u.pathname==='/admin')return route.fulfill({contentType:'text/html; charset=utf-8',body:html()});
            if(u.pathname.startsWith('/assets/admin/')||u.pathname.startsWith('/snell-extension/')){
                const file=path.resolve(root,'public','.'+u.pathname);
                if(!file.startsWith(path.join(root,'public')+path.sep)||!fs.existsSync(file)||!fs.statSync(file).isFile())return route.abort();
                const types={'.js':'application/javascript','.css':'text/css','.ttf':'font/ttf','.json':'application/json'};
                return route.fulfill({contentType:types[path.extname(file)]||'application/octet-stream',body:fs.readFileSync(file)});
            }
            if(!u.pathname.startsWith('/api/v2/'))return route.abort();
            const p=u.pathname;calls.push({p,method:req.method(),query:u.search});
            if(req.headers().authorization!==token)return route.fulfill({status:401,json:{message:'unauthorized'}});
            if(req.method()!=='GET')return route.fulfill({status:403,json:{message:'writes denied in fixture'}});
            const ok=data=>route.fulfill({json:{status:'success',data}});
            const json=data=>route.fulfill({json:data});
            if(p===admin+'/snell/product/context'){
                const kind=u.searchParams.get('kind');
                return json({items:kind==='group'?[{id:3,name:'UAT'}]:kind==='machine'?machines:scopes,next_after:null});
            }
            if(p===admin+'/snell/product/index')return json({nodes,next_after:null});
            if(p===admin+'/snell/product/machine/status')return json(state);
            if(p===admin+'/snell/native/monthly')return json({upload:123,download:456});
            if(p===admin+'/snell/native/reconciliation/pending')return json([]);
            if(p===admin+'/server/machine/fetch')return ok(machines);
            if(p===admin+'/server/machine/installCommand')return ok({command:'synthetic native install'});
            if(p==='/api/v2/user/info')return ok({id:1,email:'test@example.invalid',is_admin:true});
            return ok([]);
        });
        await page.goto(origin+'/admin#/server/machine');
        const menu=page.locator('a[href="#/server/snell"]');
        await menu.waitFor({state:'visible',timeout:30000});
        assert.equal(await menu.count(),1);
        const siblings=await menu.evaluate(a=>[...a.closest('ul').querySelectorAll('a')].map(x=>x.getAttribute('href')));
        assert.equal(siblings[siblings.indexOf('#/server/route')+1],'#/server/snell');
        assert.equal((await menu.innerText()).trim(),'Snell 扩展');
        assert.equal(await page.locator('#xse-product-open').count(),0,'RC2 must not render the legacy launcher');
        const machineRow=page.getByRole('row').filter({hasText:'SG-server-01'});
        await machineRow.getByText('3',{exact:true}).first().waitFor({timeout:30000});
        assert.equal(await page.getByRole('button',{name:'Snell 扩展部署',exact:true}).count(),0);
        await menu.click();
        await page.locator('#xse-product-content').waitFor({state:'visible'});
        assert.equal(await page.locator('#xse-product-dialog').evaluate(d=>d.matches(':modal')),false);
        assert.equal(await menu.getAttribute('aria-current'),'page');
        assert.equal(await page.locator('[data-xse-tab]').count(),5);
        await page.locator('[data-xse-tab="nodes"]').click();
        await page.locator('#xse-product-rows').getByText('53 · sg-snell-02').waitFor();
        await page.locator('[data-xse-tab="monitor"]').click();
        await page.locator('#xse-product-monitor-rows').getByText('已上报运行').waitFor();
        await page.locator('[data-xse-tab="billing"]').click();
        await page.locator('#xse-product-monthly [name="id"]').fill('53');
        await page.locator('#xse-product-monthly [name="month"]').fill('2026-12');
        await page.locator('#xse-product-monthly button[type=submit]').click();
        await page.locator('#xse-product-monthly-result').getByText(/上传 123 字节/).waitFor();
        await page.locator('#xse-product-pending [name="scope_id"]').selectOption('3');
        await page.locator('#xse-product-pending button[type=submit]').click();
        await page.locator('#xse-product-pending-rows').getByText('此查询未返回待审核记录').waitFor();
        await page.locator('[data-xse-tab="maintenance"]').click();
        await page.locator('#xse-product-maintenance [name="machine_id"]').selectOption('14');
        await page.locator('#xse-product-maintenance button[type=submit]').click();
        await page.locator('#xse-product-maintenance-result').getByText('无待处理维护').waitFor();
        await page.locator('a[href="#/server/machine"]').click();
        await page.locator('#xse-product-dialog').waitFor({state:'hidden'});
        assert.equal(await page.locator('body > #xse-product-dialog').count(),1,'retained extension shell must survive route unmount');
        await page.goto(origin+'/admin#/server/machine?machine_id=14');
        await page.locator('.xse2-card').getByText('承载 Snell 节点').waitFor({timeout:30000});
        await page.locator('.xse2-card').getByRole('button',{name:'Snell 节点管理'}).click();
        await page.waitForURL(/\/server\/snell\?tab=nodes&machine=14/);
        await page.locator('#xse-product-content').waitFor({state:'visible'});
        assert.match(page.url(),/\/server\/snell\?tab=nodes&machine=14/);
        assert.equal(await page.locator('#xse-product-node [name="scope_id"]').inputValue(),'3');
        assert.equal(await page.locator('#xse-product-scope [name="native_machine_id"]').inputValue(),'14');
        const themeStyle=()=>page.locator('#xse-product-dialog').evaluate(dialog=>{
            const probe=document.createElement('span');
            probe.style.backgroundColor='hsl(var(--background,0 0% 100%))';
            probe.style.color='hsl(var(--foreground,222 84% 5%))';
            dialog.append(probe);
            try{
                const s=getComputedStyle(dialog),p=getComputedStyle(probe);
                const panel=dialog.querySelector('[data-xse-panel="nodes"]');
                const tabs=dialog.querySelector('[role="tablist"]');
                const hidden=dialog.querySelector('[data-xse-panel="maintenance"]');
                return {position:s.position,background:s.backgroundColor,expectedBackground:p.backgroundColor,
                    foreground:s.color,expectedForeground:p.color,padding:getComputedStyle(panel).paddingTop,
                    tabsOverflow:getComputedStyle(tabs).overflowX,hiddenDisplay:getComputedStyle(hidden).display};
            }finally{probe.remove();}
        });
        const desktop=await themeStyle();
        assert.equal(desktop.position,'static');
        assert.equal(desktop.background,desktop.expectedBackground);
        assert.equal(desktop.foreground,desktop.expectedForeground);
        assert.equal(desktop.padding,'16px');
        assert.equal(desktop.tabsOverflow,'auto');
        assert.equal(desktop.hiddenDisplay,'none');
        if(process.env.XSE_UI_SCREENSHOT_DIR){
            fs.mkdirSync(process.env.XSE_UI_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'rc2-light-desktop.png')});
        }
        await page.evaluate(()=>document.documentElement.classList.add('dark'));
        await page.setViewportSize({width:390,height:844});
        const mobile=await themeStyle();
        assert.equal(mobile.position,'static');
        assert.equal(mobile.background,mobile.expectedBackground);
        assert.equal(mobile.foreground,mobile.expectedForeground);
        assert.equal(mobile.padding,'12px');
        assert.equal(mobile.tabsOverflow,'auto');
        assert.equal(mobile.hiddenDisplay,'none');
        assert.notEqual(mobile.background,desktop.background,'native dark theme must change the extension background');
        assert.equal(await page.locator('[data-xse-tab="nodes"]').getAttribute('aria-selected'),'true');
        assert.equal(await page.locator('#xse-product-install-command').inputValue(),'');
        if(process.env.XSE_UI_SCREENSHOT_DIR){
            fs.mkdirSync(process.env.XSE_UI_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'rc2-dark-mobile.png')});
        }
        enabled=false;await page.setViewportSize({width:1440,height:1000});
        await page.goto(origin+'/admin?rc1=1#/server/machine');
        await page.locator('#xse-product-open').waitFor({state:'visible',timeout:30000});
        assert.equal(await page.locator('a[href="#/server/snell"]').count(),0);
        assert.equal(calls.filter(c=>c.method!=='GET').length,0);
        assert.deepEqual(errors,[]);
        console.log('PASS actual React sidebar, route, tabs, read-only API, Machine context, dark/mobile and original RC1 rollback fixture');
    }catch(e){
        console.error('Synthetic failure state',JSON.stringify({url:page.url(),errors,calls:calls.slice(-20),ui:await page.evaluate(()=>({notice:document.querySelector('#xse-product-notice')?.textContent,open:document.querySelector('#xse-product-dialog')?.open,contentHidden:document.querySelector('#xse-product-content')?.hidden,body:document.body.innerText.slice(0,1600)})).catch(()=>null)}));
        throw e;
    }finally{await browser.close();}
}
main().catch(e=>{console.error(e);process.exitCode=1;});
