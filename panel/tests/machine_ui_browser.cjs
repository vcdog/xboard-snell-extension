'use strict';
// Chromium exercises the actual owned Blade/JS/CSS, with intercepted synthetic
// API responses only. No requests, logins or changes to a live Xboard panel.
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'../files');
const ORIGIN='https://cloud-test.ijeko.com';
const ADMIN='/api/v2/xse-ci-admin';
const TOKEN='Bearer synthetic-browser-admin';
const INSTALL='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
const NATIVE='N'.repeat(32),SNELL='a'.repeat(64),ROTATED='b'.repeat(64);
function source(rel){return fs.readFileSync(path.join(root,rel),'utf8');}
function blade(rel){
    return source('resources/views/snell-extension/'+rel+'.blade.php')
      .replace(/\{\{ \$secure_path \}\}/g,'xse-ci-admin')
      .replace(/\{\{ request\(\)->getSchemeAndHttpHost\(\) \}\}/g,ORIGIN)
      .replace(/\{\{--[\s\S]*?--\}\}/g,'');
}
function documentHTML(preview){
    return '<!doctype html><html><head><meta charset="utf-8"></head><body>'+
      '<main id="root"><button>添加服务器</button><p>Native fixture shell</p></main>'+
      blade('product')+(preview?blade('machine'):'')+'</body></html>';
}
const machines=new Map([[7,{id:7,name:'Existing',notes:'native notes',is_active:true,servers_count:1,last_seen_at:1796376000}]]);
const states=new Map([[7,{machine_id:7,machine_active:true,native_last_seen_at:1796376000,snell_enabled:true,
    admission_available:true,scope_id:17,snell_last_seen_at:1796376000,snell_runtime_status:'online',installer_url:INSTALL,
    bootstrap_rotation_available:false,nodes:[{id:102,name:'Snell fixture',type:'snell',host:'snell.invalid',port:5443,activated:true}]}]]);
const calls=[];
let nextId=8,wrongNativeOrigin=false,rejectAuth=false,preview=true;
function freshState(id,on,active){
    return {machine_id:id,machine_active:active,native_last_seen_at:0,snell_enabled:on,
        admission_available:on&&active,scope_id:on?id+10:null,snell_last_seen_at:0,
        snell_runtime_status:on?'never_seen':'not_configured',installer_url:on?INSTALL:null,
        bootstrap_rotation_available:on&&active,nodes:[]};
}
function nativeResult(data){return {status:'success',data};}
async function main(){
    const browser=await chromium.launch({headless:true});
    try{
        const page=await browser.newPage();
        const errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        page.on('dialog',d=>d.accept());
        await page.addInitScript(({token})=>{
            localStorage.setItem('XBOARD_ACCESS_TOKEN',JSON.stringify({value:token,expire:Date.now()+3600000}));
        },{token:TOKEN});
        await page.route('**/*',async route=>{
            const req=route.request(),url=new URL(req.url());
            if(url.origin!==ORIGIN){await route.abort();return;}
            if(url.pathname==='/admin'){
                await route.fulfill({contentType:'text/html; charset=utf-8',body:documentHTML(preview)});return;
            }
            if(url.pathname.startsWith('/snell-extension/')){
                const file=url.pathname.split('/').pop();
                if(!['machine.js','machine.css','product.js','product.css'].includes(file)){await route.abort();return;}
                await route.fulfill({contentType:file.endsWith('.js')?'application/javascript':'text/css',body:source('public/snell-extension/'+file)});return;
            }
            if(!url.pathname.startsWith(ADMIN+'/')){await route.abort();return;}
            const api=url.pathname.slice(ADMIN.length),body=req.method()==='POST'?req.postDataJSON():null;
            calls.push({api,body});
            const send=(data,status=200)=>route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
            if(req.headers().authorization!==TOKEN||rejectAuth){await send({},403);return;}
            if(api==='/server/machine/fetch'){await send(nativeResult([...machines.values()]));return;}
            if(api==='/server/machine/save'){
                const id=body.id??nextId++,prior=states.get(id);
                const m={id,name:body.name,notes:body.notes,is_active:body.is_active,servers_count:machines.get(id)?.servers_count??0,last_seen_at:0};
                machines.set(id,m);
                const state=prior?{...prior,machine_active:body.is_active,snell_enabled:body.snell_enabled,
                    admission_available:body.is_active&&body.snell_enabled,installer_url:body.snell_enabled?INSTALL:null,
                    bootstrap_rotation_available:prior.bootstrap_rotation_available&&body.is_active&&body.snell_enabled}:
                    freshState(id,body.snell_enabled,body.is_active);
                states.set(id,state);
                await send(nativeResult({id,token:NATIVE,snell:{...state,...(!prior&&body.snell_enabled?{token:SNELL}:{})}}));return;
            }
            if(api==='/snell/product/machine/status'){
                const id=Number(url.searchParams.get('machine_id'));
                await send(states.get(id)??{},states.has(id)?200:404);return;
            }
            if(api==='/server/machine/nodes'){
                const id=Number(url.searchParams.get('machine_id'));
                await send(nativeResult(id===7?[{id:101,name:'VLESS fixture',type:'vless',host:'native.invalid',port:'443',enabled:true,show:true}]:[]));return;
            }
            if(api==='/server/machine/installCommand'){
                const id=Number(url.searchParams.get('id')),panel=wrongNativeOrigin?'https://cloud.ijeko.com':ORIGIN;
                await send(nativeResult({command:"curl -fsSL https://raw.githubusercontent.com/cedar2025/xboard-node/dev/install.sh | sudo bash -s -- --mode machine --panel '"+panel+"' --token '"+NATIVE+"' --machine-id "+id}));return;
            }
            if(api==='/snell/product/machine/bootstrap-token'){
                const s=states.get(body.machine_id);
                await send(s?.bootstrap_rotation_available?{...s,token:ROTATED}:{},s?.bootstrap_rotation_available?200:409);return;
            }
            await send({},404);
        });
        const waitText=async (id,value)=>page.waitForFunction(({id,value})=>document.getElementById(id)?.textContent.includes(value),{id,value});
        const field=name=>page.locator('#xsem-form [name="'+name+'"]');
        const idle=()=>page.waitForFunction(()=>!document.getElementById('xse-machine-preview')?.hasAttribute('aria-busy'));
        const row=name=>page.locator('#xsem-list tr').filter({hasText:name});
        await page.goto(ORIGIN+'/admin#/server/machine');
        await page.locator('#xse-machine-preview').waitFor({state:'visible'});
        await waitText('xsem-list','Existing');await idle();
        assert.equal(await page.locator('#xse-product-open').isVisible(),false);
        await row('Existing').getByRole('button',{name:'详情'}).click();
        await waitText('xsem-nodes','VLESS fixture');await waitText('xsem-nodes','Snell fixture');await idle();
        assert.equal(await page.locator('#xsem-bootstrap').isDisabled(),true);
        await page.locator('#xsem-native-command').click();
        await page.locator('#xsem-native-secret').waitFor({state:'visible'});await idle();
        assert.match(await page.locator('#xsem-native-value').inputValue(),/--machine-id 7$/);
        wrongNativeOrigin=true;
        await page.locator('#xsem-native-command').click();
        await waitText('xsem-notice','不匹配');await idle();
        assert.equal(await page.locator('#xsem-native-value').inputValue(),'');
        wrongNativeOrigin=false;
        await page.locator('#xsem-add').click();
        await page.locator('#xsem-editor').waitFor({state:'visible'});await idle();
        assert.equal(await field('is_active').isChecked(),true);
        assert.equal(await field('snell_enabled').isChecked(),false);
        await field('name').fill('Mixed new');await field('notes').fill('two runtimes');await field('snell_enabled').check();
        await page.locator('#xsem-save').click();await waitText('xsem-notice','服务器已保存');await idle();
        assert.deepEqual(calls.find(c=>c.api==='/server/machine/save').body,{name:'Mixed new',notes:'two runtimes',is_active:true,snell_enabled:true});
        assert.match(await page.locator('#xsem-snell-value').inputValue(),/--scope-id 18 --machine-id 8$/);
        assert.equal(await page.locator('#xsem-native-value').inputValue(),'');
        await page.locator('#xsem-native-command').click();await page.locator('#xsem-native-secret').waitFor({state:'visible'});await idle();
        assert.match(await page.locator('#xsem-native-value').inputValue(),/--machine-id 8$/);
        await page.locator('#xsem-bootstrap').click();await waitText('xsem-notice','已轮换');await idle();
        assert.ok((await page.locator('#xsem-snell-value').inputValue()).includes(ROTATED));
        await page.locator('#xsem-clear').click();
        assert.equal(await page.locator('#xsem-snell-value').inputValue(),'');
        assert.equal(await page.locator('#xsem-native-value').inputValue(),'');
        await row('Mixed new').getByRole('button',{name:'编辑'}).click();await page.locator('#xsem-editor').waitFor({state:'visible'});await idle();
        assert.equal(await field('snell_enabled').isChecked(),true);
        await field('snell_enabled').uncheck();await page.locator('#xsem-save').click();await waitText('xsem-notice','服务器已保存');await idle();
        assert.equal(states.get(8).scope_id,18);assert.equal(states.get(8).snell_enabled,false);
        assert.equal(await page.locator('#xsem-bootstrap').isDisabled(),true);
        await page.locator('#xsem-native-command').click();await page.locator('#xsem-native-secret').waitFor({state:'visible'});await idle();
        await page.locator('#xsem-native').click();
        await page.locator('#xse-machine-preview').waitFor({state:'hidden'});
        await page.locator('#xse-product-open').waitFor({state:'visible'});
        assert.equal(await page.locator('#xsem-native-value').inputValue(),'');
        assert.equal(await page.locator('#xsem-snell-value').inputValue(),'');
        assert.match(page.url(),/#\/server\/machine\?xse-native=1$/);
        await page.evaluate(()=>{location.hash='#/server/machine';});
        await waitText('xsem-list','Existing');await idle();
        rejectAuth=true;
        await row('Existing').getByRole('button',{name:'详情'}).click();
        await waitText('xsem-notice','权限不足');await idle();
        assert.equal(await page.locator('#xsem-list tr').count(),0);
        assert.equal(await page.locator('#xsem-secrets').isVisible(),false);
        rejectAuth=false;preview=false;
        await page.reload();await page.locator('#xse-product-open').waitFor({state:'visible'});
        assert.equal(await page.locator('#xse-machine-preview').count(),0);
        assert.deepEqual(errors,[]);
        console.log('PASS browser native route, default-off switch, atomic save contract, mixed nodes, credential isolation, fallback and auth failure');
    }finally{await browser.close();}
}
main().catch(error=>{console.error(error);process.exitCode=1;});
