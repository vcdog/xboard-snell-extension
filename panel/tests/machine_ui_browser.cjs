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
      .replace(/\{\{ config\('snell-extension\.product_admin_origin'\) \?: config\('app\.url'\) \}\}/g,ORIGIN)
      .replace(/\{\{ config\('snell-extension\.candidate_(?:release_tag|node_revision|core_revision)'\) \}\}/g,'')
      .replace(/\{\{--[\s\S]*?--\}\}/g,'');
}
function documentHTML(preview){
    return '<!doctype html><html><head><meta charset="utf-8"></head><body>'+
      '<main id="root"><button>添加服务器</button><p>Native fixture shell</p></main>'+
      blade('product')+(preview?blade('machine'):'')+'</body></html>';
}
const machines=new Map([[7,{id:7,name:'Existing',notes:'native notes',is_active:true,servers_count:1,last_seen_at:1796376000,load_status:{cpu:0,mem:{used:256*1024**2,total:1024**3},disk:{used:3*1024**3,total:12*1024**3},net:{in_speed:1024,out_speed:2048},updated_at:1796376000}}]]);
const states=new Map([[7,{machine_id:7,machine_active:true,native_last_seen_at:1796376000,snell_enabled:true,
    admission_available:true,scope_id:17,snell_last_seen_at:1796376000,snell_runtime_status:'online',installer_url:INSTALL,
    bootstrap_rotation_available:false,nodes:[{id:102,name:'Snell fixture',type:'snell',host:'snell.invalid',port:5443,activated:true,revision:1}]}]]);
const calls=[];
let nextId=8,wrongNativeOrigin=false,rejectAuth=false,preview=true,nativeToken=NATIVE;
const nativeNodes=new Map([[101,{id:101,name:'VLESS fixture',type:'vless',host:'native.invalid',port:'443',server_port:443,enabled:true,show:true,machine_id:7}],[103,{id:103,name:'Available native',type:'trojan',host:'new.invalid',port:'8443',server_port:8443,enabled:false,machine_id:null}]]);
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
        const page=await browser.newPage({viewport:{width:1440,height:1080},deviceScaleFactor:1});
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
            if(api==='/server/machine/fetch'){await send(nativeResult([...machines.values()].map(m=>({...m,servers_count:[...nativeNodes.values()].filter(n=>n.machine_id===m.id).length}))));return;}
            if(api==='/snell/product/machine/catalog'){
                const items=[...machines.values()].filter(m=>m.id>Number(url.searchParams.get('after'))).map(m=>({...states.get(m.id),snell_nodes_count:states.get(m.id)?.nodes.length??0,unused_scope:!states.get(m.id)?.scope_id||(!states.get(m.id)?.snell_last_seen_at&&!states.get(m.id)?.nodes.length)}));
                await send({items,next_after:null});return;
            }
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
                await send(nativeResult([...nativeNodes.values()].filter(n=>n.machine_id===id)));return;
            }
            if(api==='/snell/product/machine/history'){
                const now=Math.floor(Date.now()/1000),hours=Number(url.searchParams.get('range_hours')),id=Number(url.searchParams.get('machine_id'));
                const sample={recorded_at:now-120,runtime_generation:0,report_interval:60,cpu_basis_points:1250,mem_total:1024,mem_used:256,disk_total:4096,disk_used:1024,component_cpu_basis_points:null,component_rss_bytes:32*1024**2,child_processes:1,native_cpu_basis_points:250,native_rss_bytes:64*1024**2,native_processes:1};
                await send({machine_id:id,range_hours:hours,server_now:now,retention_hours:24,resolution_seconds:60,samples:hours===24?[]:[sample,{...sample,recorded_at:now-60,runtime_generation:1,component_cpu_basis_points:0}]});return;
            }
            if(api==='/server/machine/history'){
                const now=Math.floor(Date.now()/1000);
                await send(nativeResult(url.searchParams.get('range_hours')==='24'?[]:[{recorded_at:now-120,cpu:10,mem_total:1024,mem_used:256,disk_total:4096,disk_used:1024},{recorded_at:now-60,cpu:20,mem_total:1024,mem_used:512,disk_total:4096,disk_used:1536}]));return;
            }
            if(api==='/server/machine/getToken'){await send(nativeResult({token:nativeToken}));return;}
            if(api==='/server/machine/resetToken'){nativeToken='R'.repeat(32);await send(nativeResult({token:nativeToken}));return;}
            if(api==='/server/manage/getNodes'){await send(nativeResult([...nativeNodes.values()]));return;}
            if(api==='/snell/product/machine/link-native'){
                const n=nativeNodes.get(body.node_id);
                if(!n||!!n.enabled!==body.expected_enabled||(body.action==='attach'?n.machine_id!==null:n.machine_id!==body.machine_id)){await send({},409);return;}
                n.machine_id=body.action==='attach'?body.machine_id:null;await send({node_id:n.id,machine_id:n.machine_id});return;
            }
            if(api==='/server/machine/drop'){
                const m=machines.get(body.id),s=states.get(body.id);
                if(!m||s?.snell_last_seen_at||s?.nodes.length||[...nativeNodes.values()].some(n=>n.machine_id===body.id)){await send({},409);return;}
                machines.delete(body.id);states.delete(body.id);await send(nativeResult(true));return;
            }
            if(api==='/server/manage/update'){
                const n=nativeNodes.get(body.id);if(!n){await send({},404);return;}
                Object.assign(n,body);await send(nativeResult(true));return;
            }
            if(api==='/snell/product/state'){
                const s=[...states.values()].find(s=>s.scope_id===body.scope_id),n=s?.nodes.find(n=>n.id===body.node_id);
                if(!n||n.revision!==body.revision){await send({},409);return;}
                n.activated=body.action==='enable';n.revision++;await send({state:n.activated?'enabled':'stopped',revision:n.revision});return;
            }
            if(api==='/server/machine/installCommand'){
                const id=Number(url.searchParams.get('id')),panel=wrongNativeOrigin?'https://cloud.ijeko.com':ORIGIN;
                await send(nativeResult({command:"curl -fsSL https://raw.githubusercontent.com/cedar2025/xboard-node/dev/install.sh | sudo bash -s -- --mode machine --panel '"+panel+"' --token '"+nativeToken+"' --machine-id "+id}));return;
            }
            if(api==='/snell/product/maintenance/begin'){
                const s=[...states.values()].find(x=>x.scope_id===body.scope_id);
                if(!s||s.maintenance){await send({},409);return;}
                s.maintenance={id:1,scope_id:body.scope_id,action:body.action,state:'draining',node_ids:s.nodes.map(n=>n.id),proof_fresh:false,new_token_seen_at:0};
                s.admission_available=false;s.snell_enabled=false;await send(s.maintenance);return;
            }
            if(api==='/snell/product/maintenance/cancel'){
                const s=[...states.values()].find(x=>x.scope_id===body.scope_id);
                if(!s?.maintenance||s.maintenance.state==='rotated'){await send({},409);return;}
                s.maintenance=null;s.admission_available=true;s.snell_enabled=true;await send({id:body.id,state:'cancelled'});return;
            }
            if(api==='/snell/product/maintenance/finish'){
                const s=[...states.values()].find(x=>x.scope_id===body.scope_id);
                if(!s?.maintenance||s.maintenance.state!=='ready'){await send({},409);return;}
                s.maintenance.state='rotated';await send({id:body.id,state:'rotated',scope_id:body.scope_id,token:ROTATED});return;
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
        assert.equal(await page.locator('#xsem-total').textContent(),'1');
        assert.equal(await page.locator('#xsem-total-nodes').textContent(),'2');
        assert.equal(await row('Existing').getByRole('button',{name:'删除',exact:true}).isDisabled(),true);
        assert.equal(await row('Existing').locator('td').nth(3).textContent().then(s=>s.includes('原生 1 · Snell 1')),true);
        await page.locator('#xsem-filter-nodes').selectOption('empty');assert.equal(await page.locator('#xsem-list tr').count(),0);
        await page.locator('#xsem-filter-nodes').selectOption('snell');assert.equal(await page.locator('#xsem-list tr').count(),1);
        await page.locator('#xsem-filter-nodes').selectOption('');
        await page.locator('#xsem-search').fill('missing fixture');assert.equal(await page.locator('#xsem-list tr').count(),0);
        await page.locator('#xsem-search').fill('');
        if(process.env.XSE_UI_SCREENSHOT_DIR){
            fs.mkdirSync(process.env.XSE_UI_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'machine-management.png')});
        }
        assert.equal(await page.locator('#xse-product-open').isVisible(),false);
        await row('Existing').getByRole('button',{name:'详情',exact:true}).click();
        await waitText('xsem-nodes','VLESS fixture');await waitText('xsem-nodes','Snell fixture');await idle();
        // Capture only synthetic detail, before any credential retrieval.
        const evidenceDir=process.env.XSE_UI_SCREENSHOT_DIR;
        if(evidenceDir){
            fs.mkdirSync(evidenceDir,{recursive:true});
            await page.locator('#xse-machine-preview').evaluate(d=>{d.scrollTop=0;});
            await page.screenshot({path:path.join(evidenceDir,'machine-detail-top.png')});
            await page.locator('#xse-machine-preview').evaluate(d=>{d.scrollTop=d.scrollHeight;});
            await page.screenshot({path:path.join(evidenceDir,'machine-detail-bottom.png')});
            await page.locator('#xse-machine-preview').evaluate(d=>{d.scrollTop=0;});
        }
        assert.equal(await page.locator('#xsem-sid').textContent(),'SID:7');
        assert.equal(await page.locator('#xsem-cpu').textContent(),'0.0%');
        assert.match(await page.locator('#xsem-mem').textContent(),/256.00 MB/);
        assert.match(await page.locator('#xsem-snell-host').textContent(),/暂无有效/);
        assert.equal(await page.locator('#xsem-snell-host-chart svg').count(),1);
        assert.equal(await page.locator('#xsem-snell-rss-chart svg').count(),1);
        assert.equal(await page.locator('#xsem-native-cpu-chart svg').count(),1);
        assert.equal(await page.locator('#xsem-native-rss-chart svg').count(),1);
        assert.equal(await page.locator('#xsem-snell-cpu-chart svg circle').count(),1);
        assert.equal(await page.locator('#xsem-snell-host-chart svg polyline').count(),0);
        const now=Math.floor(Date.now()/1000);
        states.get(7).snell_load={cpu_basis_points:1250,mem_used:512*1024**2,mem_total:1024**3,disk_used:2*1024**3,disk_total:12*1024**3,
            component_cpu_basis_points:null,component_rss_bytes:32*1024**2,child_processes:1,observed_at:now,report_interval:60,cache_ttl:300,
            native_component:{cpu_basis_points:250,rss_bytes:64*1024**2,processes:1}};
        const nativeLoad=machines.get(7).load_status;
        machines.get(7).load_status={...nativeLoad,updated_at:now-600};
        await page.locator('#xsem-detail-refresh').click();await idle();
        assert.equal(await page.locator('#xsem-cpu').textContent(),'12.5%');
        assert.match(await page.locator('#xsem-load-freshness').textContent(),/Snell 主机采样/);
        assert.match(await page.locator('#xsem-snell-component').textContent(),/CPU —.*32.00 MB.*子进程 1/);
        assert.match(await page.locator('#xsem-native-component').textContent(),/CPU 2.50%.*64.00 MB.*进程 1/);
        machines.get(7).load_status={...nativeLoad,updated_at:now};
        await page.locator('#xsem-detail-refresh').click();await idle();
        assert.equal(await page.locator('#xsem-cpu').textContent(),'0.0%');
        assert.match(await page.locator('#xsem-load-freshness').textContent(),/原生主机采样/);
        delete states.get(7).snell_load;
        await page.locator('#xsem-detail-refresh').click();await idle();
        assert.match(await page.locator('#xsem-net').textContent(),/1.00 KB\/s/);
        assert.equal(await page.locator('#xsem-history-chart svg').count(),1);
        await page.locator('#xsem-history-ranges button[data-hours="24"]').click();
        await waitText('xsem-history-status','暂无历史负载数据');await idle();
        assert.equal(await page.locator('#xsem-history-chart svg').count(),0);
        assert.equal(await page.locator('#xsem-snell-host-chart svg').count(),0);
        await page.locator('#xsem-history-ranges button[data-hours="1"]').click();await idle();
        assert.equal(await page.locator('#xsem-history-chart svg').count(),1);
        await page.locator('#xsem-view-native-token').click();await page.locator('#xsem-native-token-box').waitFor({state:'visible'});await idle();
        assert.equal(await page.locator('#xsem-native-token').inputValue(),NATIVE);
        await page.locator('#xsem-reset-native-token').click();await waitText('xsem-notice','原生 Token 已重置');await idle();
        assert.equal(await page.locator('#xsem-native-token').inputValue(),'R'.repeat(32));
        await page.locator('#xsem-hide-native-token').click();
        assert.equal(await page.locator('#xsem-native-token').inputValue(),'');
        await page.getByRole('switch',{name:'激活节点 VLESS fixture'}).click();await waitText('xsem-notice','节点配置已更新');await idle();
        assert.equal(nativeNodes.get(101).enabled,false);
        await page.getByRole('switch',{name:'激活节点 Snell fixture'}).click();await waitText('xsem-notice','节点配置已更新');await idle();
        assert.equal(states.get(7).nodes[0].activated,false);
        await page.locator('#xsem-maint-rotate').click();await waitText('xsem-maintenance-state','等待节点排空');await idle();
        assert.equal(await page.locator('#xsem-maint-finish').isDisabled(),true);
        await page.locator('#xsem-maint-cancel').click();await waitText('xsem-notice','维护已取消');await idle();
        assert.equal(states.get(7).maintenance,null);assert.equal(states.get(7).admission_available,true);
        states.get(7).maintenance={id:2,action:'policy',state:'ready',proof_fresh:true,node_ids:[102],source_node_id:102,
            policy_before:{rate:'1.00',transfer_enable:'0',rate_time_enable:false,rate_time_ranges:[]},
            policy_after:{rate:'2.00',transfer_enable:'1024',rate_time_enable:true,rate_time_ranges:[{start:'00:00',end:'23:59',rate:'3.00'}]}};
        await page.locator('#xsem-detail-refresh').click();await idle();
        assert.match(await page.locator('#xsem-maintenance-note').textContent(),/原策略：倍率 1.00.*新策略：倍率 2.00.*00:00-23:59:3.00/);
        assert.equal(await page.locator('#xsem-maint-finish').textContent(),'确认应用新计费策略');
        states.get(7).maintenance={id:3,action:'transport',state:'ready',proof_fresh:true,node_ids:[102],source_node_id:102,
            transport_before:{enabled:false,generation:0},transport_after:{enabled:true,sni:'example.com',handshake_port:43314,target_port:43315,rotate_password:false}};
        await page.locator('#xsem-detail-refresh').click();await idle();
        assert.match(await page.locator('#xsem-maintenance-note').textContent(),/原传输：普通 Snell.*新传输：Shadow-TLS V3.*TLS 43314 \/ Echo 43315/);
        assert.equal(await page.locator('#xsem-maint-finish').textContent(),'确认应用新传输配置');
        await page.locator('#xsem-maint-cancel').click();await waitText('xsem-notice','维护已取消');await idle();
        await page.locator('#xsem-associate').click();await page.locator('#xsem-associate-box').waitFor({state:'visible'});await idle();
        await page.locator('#xsem-associate-select').selectOption('103');
        await page.locator('#xsem-associate-save').click();await waitText('xsem-notice','节点已关联');await idle();
        assert.equal(nativeNodes.get(103).machine_id,7);
        await page.locator('#xsem-nodes tr').filter({hasText:'Available native'}).getByRole('button',{name:'解除关联'}).click();
        await waitText('xsem-notice','节点配置已更新');await idle();assert.equal(nativeNodes.get(103).machine_id,null);
        assert.equal(await page.locator('#xsem-bootstrap').isDisabled(),true);
        await page.locator('#xsem-native-command').click();
        await page.locator('#xsem-native-secret').waitFor({state:'visible'});await idle();
        assert.match(await page.locator('#xsem-native-value').inputValue(),/--machine-id 7$/);
        wrongNativeOrigin=true;
        await page.locator('#xsem-native-command').click();
        await waitText('xsem-notice','不匹配');await idle();
        assert.equal(await page.locator('#xsem-native-value').inputValue(),'');
        wrongNativeOrigin=false;
        await page.locator('#xsem-detail-close').click();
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
        await page.locator('#xsem-detail-close').click();
        await row('Mixed new').getByRole('button',{name:'编辑'}).click();await page.locator('#xsem-editor').waitFor({state:'visible'});await idle();
        assert.equal(await field('snell_enabled').isChecked(),true);
        await field('snell_enabled').uncheck();await page.locator('#xsem-save').click();await waitText('xsem-notice','服务器已保存');await idle();
        assert.equal(states.get(8).scope_id,18);assert.equal(states.get(8).snell_enabled,false);
        assert.equal(await page.locator('#xsem-bootstrap').isDisabled(),true);
        await page.locator('#xsem-native-command').click();await page.locator('#xsem-native-secret').waitFor({state:'visible'});await idle();
        await page.locator('#xsem-detail a[href="#/server/machine?xse-native=1"]').last().click();
        await page.locator('#xse-machine-preview').waitFor({state:'hidden'});
        await page.locator('#xse-product-open').waitFor({state:'visible'});
        assert.equal(await page.locator('#xsem-native-value').inputValue(),'');
        assert.equal(await page.locator('#xsem-snell-value').inputValue(),'');
        assert.match(page.url(),/#\/server\/machine\?xse-native=1$/);
        await page.evaluate(()=>{location.hash='#/server/machine';});
        await waitText('xsem-list','Existing');await idle();
        rejectAuth=true;
        await row('Existing').getByRole('button',{name:'详情',exact:true}).click();
        await waitText('xsem-notice','权限不足');await idle();
        assert.equal(await page.locator('#xsem-list tr').count(),0);
        assert.equal(await page.locator('#xsem-secrets').isVisible(),false);
        rejectAuth=false;preview=false;
        await page.reload();await page.locator('#xse-product-open').waitFor({state:'visible'});
        assert.equal(await page.locator('#xse-machine-preview').count(),0);
        // Remove the upstream text anchor: the same launcher survives as
        // an owned shell button rather than silently disappearing.
        await page.locator('#root button').filter({hasText:'添加服务器'}).evaluate(el=>el.textContent='Changed upstream label');
        await page.waitForFunction(()=>document.getElementById('xse-product-open').parentElement===document.body);
        await page.locator('#xse-product-open').waitFor({state:'visible'});
        assert.equal(await page.locator('#xse-product-open').count(),1);
        assert.deepEqual(errors,[]);
        console.log('PASS browser native route, default-off switch, atomic save contract, mixed nodes, credential isolation, fallback and auth failure');
    }finally{await browser.close();}
}
main().catch(error=>{console.error(error);process.exitCode=1;});
