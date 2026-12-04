'use strict';
const { chromium }=require('playwright');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.join(__dirname,'../files'),ORIGIN='https://cloud-test.ijeko.com',ADMIN='/api/v2/xse-ci-admin',TOKEN='Bearer synthetic-admin';
const source=rel=>fs.readFileSync(path.join(root,rel),'utf8');
const blade=source('resources/views/snell-extension/node.blade.php').replace(/\{\{ \$secure_path \}\}/g,'xse-ci-admin').replace(/\{\{--[\s\S]*?--\}\}/g,'');
const machines=[{id:2,name:'Japan fixture',is_active:true},{id:3,name:'Disabled fixture',is_active:false}];
const groups=[{id:16,name:'VIP03'},{id:17,name:'VIP04'}];
const scopes=[{id:9,kind:'machine',native_machine_id:2,enabled:true,machine_admission_enabled:true},{id:10,kind:'machine',native_machine_id:3,enabled:true,machine_admission_enabled:true}];
const native=[{id:37,name:'Native VLESS',type:'vless',machine_id:2,host:'node.example.invalid',port:'42010',server_port:42010,group_ids:['16'],rate:1,online:0,show:true,u:1024,d:1024,sort:1},{id:38,name:'Native independent',type:'anytls',machine_id:null,host:'independent.example.invalid',port:'443',server_port:443,group_ids:['17'],rate:1,online:2,show:false,u:1024,d:0,sort:2}];
const snell=[{node_id:50,scope_id:9,native_machine_id:2,name:'Existing Snell',version:6,mode:'default',host:'snell.example.invalid',port:43310,public_port:'43310',group_ids:[16],rate:'1.00',state:'draft',revision:1,published:false,machine_admission_enabled:true,traffic_upload:'1024',traffic_download:'2048',usage_reset_sequence:0,usage_baseline_upload:'0',usage_baseline_download:'0',sort:3}];
const calls=[];
let reject=false;
async function main(){
    const browser=await chromium.launch({headless:true});
    try{
        const page=await browser.newPage({viewport:{width:1440,height:1080},deviceScaleFactor:1});
        const errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
        await page.addInitScript(({token})=>localStorage.setItem('XBOARD_ACCESS_TOKEN',JSON.stringify({value:token,expire:Date.now()+3600000})),{token:TOKEN});
        await page.route('**/*',async route=>{
            const req=route.request(),url=new URL(req.url());
            if(url.origin!==ORIGIN){await route.abort();return;}
            if(url.pathname==='/admin'){await route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><html><head><meta charset="utf-8"></head><body><main>Native fixture shell</main>'+blade+'</body></html>'});return;}
            if(['/snell-extension/node.js','/snell-extension/node.css'].includes(url.pathname)){await route.fulfill({contentType:url.pathname.endsWith('.js')?'application/javascript':'text/css',body:source('public'+url.pathname)});return;}
            if(!url.pathname.startsWith(ADMIN+'/')){await route.abort();return;}
            const api=url.pathname.slice(ADMIN.length),body=req.method()==='POST'?req.postDataJSON():null;
            calls.push({api,body});
            const send=(data,status=200)=>route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
            if(reject||req.headers().authorization!==TOKEN){await send({},403);return;}
            if(api==='/server/manage/getNodes'){await send({status:'success',data:native});return;}
            if(api==='/server/machine/fetch'){await send({status:'success',data:machines});return;}
            if(api==='/snell/product/index'){await send({nodes:snell,next_after:null});return;}
            if(api==='/snell/product/context'){await send({items:url.searchParams.get('kind')==='group'?groups:scopes,next_after:null});return;}
            if(api==='/server/manage/update'||api==='/server/manage/batchUpdate'){
                const ids=body.ids??[body.id];
                if(ids.some(id=>!native.some(n=>n.id===id))){await send({},422);return;}
                for(const n of native.filter(n=>ids.includes(n.id))){if('show' in body)n.show=!!body.show;if('enabled' in body)n.enabled=!!body.enabled;}
                await send({status:'success',data:true});return;
            }
            if(['/server/manage/resetTraffic','/server/manage/batchResetTraffic','/server/manage/drop','/server/manage/batchDelete','/server/manage/copy'].includes(api)){
                const ids=body.ids??[body.id];
                if(ids.some(id=>!native.some(n=>n.id===id))){await send({},422);return;}
                if(api.endsWith('copy')){
                    const n=native.find(n=>n.id===body.id);
                    if(n.machine_id!==null){await send({},409);return;}
                    native.push({...n,id:39,show:false,u:0,d:0});
                }else if(api.endsWith('drop')||api.endsWith('batchDelete')){
                    for(let i=native.length-1;i>=0;i--)if(ids.includes(native[i].id))native.splice(i,1);
                }else for(const n of native.filter(n=>ids.includes(n.id))){n.u=0;n.d=0;}
                await send({status:'success',data:true});return;
            }
            if(api==='/snell/product/sort'){
                const all=[...native.map(n=>({id:n.id,type:n.type,sort:n.sort,revision:null,ref:n})),...snell.filter(n=>n.state!=='retired').map(n=>({id:n.node_id,type:'snell',sort:n.sort,revision:n.revision,ref:n}))];
                if(body.nodes.length!==all.length||body.nodes.some(e=>!all.some(n=>n.id===e.id&&n.type===e.type&&n.sort===e.sort&&n.revision===e.revision))){await send({},409);return;}
                body.nodes.forEach((n,i)=>{all.find(x=>x.id===n.id).ref.sort=i+1;});await send({updated:all.length});return;
            }
            if(api==='/snell/product/maintenance/begin'){
                const n=snell.find(x=>x.node_id===body.source_node_id&&x.scope_id===body.scope_id&&x.revision===body.source_revision);
                if(!n||n.state!=='enabled'||!['policy','transport'].includes(body.action)){await send({},409);return;}
                if(body.action==='transport'){await send({id:100,state:'draining',transport_before:n.shadowtls,transport_after:{enabled:body.shadowtls_enabled}});return;}
                await send({id:99,state:'draining',policy_before:{rate:n.rate},policy_after:{rate:body.rate}});return;
            }
            if(api==='/snell/product/transport/draft'){
                const n=snell.find(x=>x.node_id===body.node_id&&x.scope_id===body.scope_id&&x.revision===body.revision);
                if(!n||n.state!=='draft'||n.host!=='127.0.0.1'){await send({},409);return;}
                n.shadowtls={enabled:body.shadowtls_enabled,sni:body.sni,handshake_port:body.handshake_port,target_port:body.target_port,generation:1};n.revision++;
                await send({node_id:n.node_id,revision:n.revision,state:'draft',shadowtls:n.shadowtls});return;
            }
            if(api==='/snell/product/metadata'){
                const n=snell.find(x=>x.node_id===body.node_id&&x.scope_id===body.scope_id&&x.revision===body.revision);
                if(!n||n.state==='retired'){await send({},409);return;}
                n.name=body.name;n.tags=body.tags;n.revision++;
                await send({metadata_only:true,revision:n.revision});return;
            }
            if(api==='/snell/product/state/batch'){
                const ns=body.nodes.map(e=>snell.find(n=>n.node_id===e.node_id&&n.scope_id===e.scope_id&&n.revision===e.revision));
                if(ns.some(n=>!n||n.state==='retired'||body.action==='retire'&&n.state==='enabled')){await send({},409);return;}
                for(const n of ns){n.state=({enable:'enabled',stop:'stopped',retire:'retired'})[body.action];n.revision++;}
                await send({updated:ns.length});return;
            }
            if(api==='/snell/product/usage/reset'){
                const n=snell.find(x=>x.node_id===body.node_id&&x.scope_id===body.scope_id&&x.revision===body.revision);
                if(!n||n.usage_reset_sequence!==body.expected_sequence){await send({},409);return;}
                n.usage_reset_sequence++;n.usage_baseline_upload=n.traffic_upload;n.usage_baseline_download=n.traffic_download;
                await send({display_only:true,usage_reset_sequence:n.usage_reset_sequence});return;
            }
            if(api==='/snell/product/copy'){
                const n=snell.find(x=>x.node_id===body.source_node_id&&x.scope_id===body.source_scope_id&&x.revision===body.source_revision);
                if(!n||n.state==='retired'||body.scope_id!==9||body.relocate_draft){await send({},409);return;}
                snell.push({...n,node_id:52,name:body.name,host:body.host,port:body.port,public_port:String(body.port),
                    state:'draft',revision:1,published:false,traffic_upload:'0',traffic_download:'0',sort:5});
                await send({node_id:52,revision:1,state:'draft',source_node_id:n.node_id,source_retired:false});return;
            }
            if(api==='/snell/product/create'){
                if(body.scope_id!==9){await send({},409);return;}
                snell.push({...body,node_id:51,native_machine_id:2,public_port:String(body.port),state:'draft',revision:1,published:false,machine_admission_enabled:true,traffic_upload:'0',traffic_download:'0',sort:4});
                await send({node_id:51,revision:1,state:'draft'});return;
            }
            if(api==='/snell/product/edit'||api==='/snell/product/state'){
                const n=snell.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                if(!n||n.revision!==body.revision){await send({},409);return;}
                if(api.endsWith('/edit')){for(const k of ['name','group_ids','rate','version','mode'])n[k]=body[k];}
                else n.state=({enable:'enabled',stop:'stopped',retire:'retired'})[body.action];
                n.revision++;await send({node_id:n.node_id,revision:n.revision,state:n.state});return;
            }
            await send({},404);
        });
        const wait=async(id,value)=>page.waitForFunction(({id,value})=>document.getElementById(id)?.textContent.includes(value),{id,value});
        const idle=()=>page.waitForFunction(()=>!document.getElementById('xse-node-preview')?.hasAttribute('aria-busy'));
        const field=n=>page.locator('#xsen-form [name="'+n+'"]');
        const row=n=>page.locator('#xsen-rows tr').filter({hasText:n});
        await page.goto(ORIGIN+'/admin#/server/manage');
        await wait('xsen-count','共 3 项');await idle();
        assert.equal(await page.locator('#xsen-rows tr').count(),3);
        assert.match(await row('Existing Snell').textContent(),/3.00 KB/);
        assert.equal(await row('Existing Snell').locator('td').nth(6).textContent(),'—');
        assert.equal(await row('Native VLESS').locator('td').nth(6).textContent(),'0');
        native[0].metrics={active_users:2,active_connections:7,total_users:12};
        await page.locator('#xsen-refresh').click();await idle();
        assert.match(await row('Native VLESS').locator('td').nth(6).textContent(),/活跃 IP 用户 2 \/ 授权 12.*7 个连接/);
        delete native[0].metrics;
        await page.locator('#xsen-refresh').click();await idle();
        await row('Existing Snell').getByRole('button',{name:'重置统计',exact:true}).click();
        await wait('xsen-notice','统计基线已重置');await idle();
        assert.match(await row('Existing Snell').textContent(),/3.00 KB.*本期统计 0 B/);
        assert.equal(snell[0].traffic_upload,'1024');assert.equal(snell[0].traffic_download,'2048');
        if(process.env.XSE_UI_SCREENSHOT_DIR){
            fs.mkdirSync(process.env.XSE_UI_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'node-management.png')});
        }
        await page.getByRole('switch',{name:'显示节点 Native VLESS'}).click();await wait('xsen-notice','节点显隐已更新');await idle();
        assert.equal(native[0].show,false);assert.equal(snell[0].published,false);
        await page.getByRole('checkbox',{name:'选择节点 37',exact:true}).check();
        await page.getByRole('checkbox',{name:'选择节点 50',exact:true}).check();
        await page.locator('#xsen-batch').selectOption('show');await page.locator('#xsen-batch-run').click();await wait('xsen-notice','纯原生节点');await idle();
        assert.equal(calls.filter(c=>c.api==='/server/manage/batchUpdate').length,0);
        await page.getByRole('checkbox',{name:'选择节点 50',exact:true}).uncheck();
        await page.getByRole('checkbox',{name:'选择节点 38',exact:true}).check();
        await page.locator('#xsen-batch-run').click();await wait('xsen-notice','批量显隐已更新');await idle();
        assert.equal(native.every(n=>n.show),true);
        await row('Native VLESS').getByRole('button',{name:'激活',exact:true}).click();await wait('xsen-notice','原生节点操作已完成');await idle();
        assert.equal(native[0].enabled,true);
        await page.getByRole('checkbox',{name:'选择节点 37',exact:true}).check();
        await page.locator('#xsen-batch').selectOption('reset');await page.locator('#xsen-batch-run').click();await wait('xsen-notice','原生批量操作已完成');await idle();
        assert.equal(native[0].u,0);assert.equal(native[0].d,0);assert.equal(snell[0].traffic_upload,'1024');
        await page.getByRole('checkbox',{name:'选择节点 37',exact:true}).check();
        await page.locator('#xsen-batch').selectOption('delete');await page.locator('#xsen-batch-run').click();await wait('xsen-notice','解除');await idle();
        assert.equal(calls.some(c=>c.api==='/server/manage/batchDelete'),false);
        await page.getByRole('checkbox',{name:'选择节点 37',exact:true}).uncheck();
        await page.locator('#xsen-sort-edit').click();await page.locator('#xsen-order-editor').waitFor({state:'visible'});await idle();
        await page.locator('#xsen-order-rows tr').filter({hasText:'Existing Snell'}).getByRole('button',{name:'上移'}).click();
        await page.locator('#xsen-order-save').click();await wait('xsen-notice','排序已保存');await idle();
        assert.equal(snell[0].sort,2);assert.equal(native[1].sort,3);
        await page.locator('#xsen-type').selectOption('snell');assert.equal(await page.locator('#xsen-rows tr').count(),1);
        await page.locator('#xsen-all').check();await wait('xsen-count','已选择 1 项');
        await page.locator('#xsen-type').selectOption('');await page.locator('#xsen-machine').selectOption('independent');
        assert.equal(await page.locator('#xsen-rows tr').count(),1);assert.match(await page.locator('#xsen-rows').textContent(),/Native independent/);
        await page.evaluate(()=>{location.hash='#/server/manage?xse-preview=1&machine=2&create=1';});
        await page.locator('#xsen-editor').waitFor({state:'visible'});await idle();
        assert.equal(await field('machine').inputValue(),'9');
        assert.equal(await field('machine').locator('option').count(),2);
        await field('type').selectOption('vless');await page.locator('#xsen-native-form').waitFor({state:'visible'});
        assert.equal(await page.locator('#xsen-snell-fields').isVisible(),false);
        await field('type').selectOption('snell');await field('name').fill('New Snell fixture');await field('host').fill('new.example.invalid');
        await field('port').fill('43311');await field('group_ids').selectOption('16');await field('version').selectOption('5');
        await field('code').fill('r4-browser');await field('transfer_enable').fill('1048576');await field('rate_time_enable').check();await field('rate_time_ranges').fill('00:00-06:59,0.50');
        assert.equal(await field('mode').isDisabled(),true);
        if(process.env.XSE_UI_SCREENSHOT_DIR)await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'node-snell-form.png')});
        await page.locator('#xsen-save').click();await wait('xsen-notice','草稿已保存');await idle();
        assert.equal(snell.at(-1).scope_id,9);assert.equal(snell.at(-1).version,5);assert.equal(snell.at(-1).state,'draft');
        assert.equal(snell.at(-1).code,'r4-browser');assert.equal(snell.at(-1).transfer_enable,'1048576');assert.equal(snell.at(-1).rate_time_ranges[0].rate,'0.50');
        await row('New Snell fixture').getByRole('button',{name:'编辑'}).click();await page.locator('#xsen-editor').waitFor({state:'visible'});await idle();
        assert.equal(await field('host').isDisabled(),true);
        await field('name').fill('Renamed Snell fixture');await page.locator('#xsen-save').click();await wait('xsen-notice','草稿已保存');await idle();
        await row('Renamed Snell fixture').getByRole('button',{name:'启用'}).click();await wait('xsen-notice','节点配置已更新');await idle();
        assert.equal(snell.at(-1).state,'enabled');assert.equal(snell.at(-1).published,false);
        await row('Renamed Snell fixture').getByRole('button',{name:'复制',exact:true}).click();
        await page.locator('#xsen-editor').waitFor({state:'visible'});await idle();
        assert.equal(await field('rate').isDisabled(),true);assert.equal(await field('group_ids').isDisabled(),true);
        assert.equal(await field('port').inputValue(),'');await field('name').fill('Copied Snell fixture');await field('port').fill('43312');
        await page.locator('#xsen-save').click();await wait('xsen-notice','草稿已保存');await idle();
        assert.equal(snell.find(n=>n.node_id===52).state,'draft');
        assert.equal(snell.find(n=>n.node_id===51).state,'enabled');
        await row('Renamed Snell fixture').getByRole('button',{name:'停止'}).click();await wait('xsen-notice','节点配置已更新');await idle();
        await row('Renamed Snell fixture').getByRole('button',{name:'退役'}).click();await wait('xsen-notice','节点配置已更新');await idle();
        assert.equal(snell.find(n=>n.node_id===51).state,'retired');
        await row('Copied Snell fixture').getByRole('button',{name:'名称及标签',exact:true}).click();
        await page.locator('#xsen-meta-editor').waitFor({state:'visible'});
        await page.locator('#xsen-meta-form [name=name]').fill('Tagged copy');
        await page.locator('#xsen-meta-form [name=tags]').fill('UAT\nSnell');
        await page.locator('#xsen-meta-form button[type=submit]').click();await wait('xsen-notice','节点名称及标签已更新');await idle();
        assert.deepEqual(snell.find(n=>n.node_id===52).tags,['UAT','Snell']);
        await page.getByRole('checkbox',{name:'选择节点 52',exact:true}).check();
        await page.locator('#xsen-batch').selectOption('snell-enable');await page.locator('#xsen-batch-run').click();await wait('xsen-notice','Snell 批量操作已完成');await idle();
        assert.equal(snell.find(n=>n.node_id===52).state,'enabled');
        const priorRate=snell.find(n=>n.node_id===52).rate;
        await row('Tagged copy').getByRole('button',{name:'安全计费变更',exact:true}).click();
        await page.locator('#xsen-policy-editor').waitFor({state:'visible'});
        await page.locator('#xsen-policy-form [name=rate]').fill('2.50');
        await page.locator('#xsen-policy-form [name=transfer_enable]').fill('0');
        await page.locator('#xsen-policy-form [name=rate_time_enable]').uncheck();
        await page.locator('#xsen-policy-form [name=rate_time_ranges]').fill('');
        await page.locator('#xsen-policy-form button[type=submit]').click();
        await wait('xsen-notice','计费变更维护已启动');await idle();
        const proposed=calls.find(c=>c.api==='/snell/product/maintenance/begin').body;
        assert.equal(proposed.action,'policy');assert.equal(proposed.source_node_id,52);assert.equal(proposed.rate,'2.50');
        assert.equal(proposed.transfer_enable,'0');assert.deepEqual(proposed.rate_time_ranges,[]);
        assert.equal(snell.find(n=>n.node_id===52).rate,priorRate);
        // Dedicated loopback fixture without altering existing native or
        // ordinary Snell workflows in this browser contract.
        snell.push({node_id:53,scope_id:9,native_machine_id:2,name:'Local transport fixture',host:'127.0.0.1',port:43313,public_port:'43313',version:6,mode:'default',group_ids:[16],rate:'1.00',state:'draft',revision:1,shadowtls_available:true,machine_admission_enabled:true});
        await page.locator('#xsen-refresh').click();await idle();
        await row('Local transport fixture').getByRole('button',{name:'Shadow-TLS 配置'}).click();
        const transport=page.locator('#xsen-transport-form');
        await transport.locator('[name=shadowtls_enabled]').check();
        await transport.locator('[name=sni]').fill('example.com');
        await transport.locator('[name=handshake_port]').fill('43314');
        await transport.locator('[name=target_port]').fill('43315');
        await transport.locator('button[type=submit]').click();await wait('xsen-notice','Shadow-TLS 草稿配置已保存');await idle();
        assert.match(await row('Local transport fixture').textContent(),/监听待确认/);
        assert.equal(snell.find(n=>n.node_id===53).revision,2);
        assert.ok(!Object.hasOwn(calls.find(c=>c.api==='/snell/product/transport/draft').body,'password'));
        await row('Local transport fixture').getByRole('button',{name:'启用',exact:true}).click();await wait('xsen-notice','节点配置已更新');await idle();
        await row('Local transport fixture').getByRole('button',{name:'Shadow-TLS 配置'}).click();
        await transport.locator('[name=shadowtls_enabled]').uncheck();
        await transport.locator('button[type=submit]').click();await wait('xsen-notice','传输变更维护已启动');await idle();
        const tp=calls.find(c=>c.api==='/snell/product/maintenance/begin'&&c.body.action==='transport').body;
        assert.equal(tp.shadowtls_enabled,false);assert.ok(!Object.hasOwn(tp,'handshake_port'));
        assert.equal(snell.find(n=>n.node_id===53).shadowtls.enabled,true);
        assert.ok(calls.filter(c=>c.body!==null&&!c.api.startsWith('/snell/product/')).every(c=>['/server/manage/update','/server/manage/batchUpdate','/server/manage/resetTraffic','/server/manage/batchResetTraffic'].includes(c.api)&&(c.body.ids??[c.body.id]).every(id=>native.some(n=>n.id===id))));
        reject=true;await page.locator('#xsen-refresh').click();await wait('xsen-notice','权限不足');await idle();
        assert.equal(await page.locator('#xsen-rows tr').count(),0);
        await page.locator('#xsen-native').click();await page.locator('#xse-node-preview').waitFor({state:'hidden'});
        assert.match(page.url(),/#\/server\/manage\?xse-native=1$/);assert.deepEqual(errors,[]);
        console.log('PASS mixed node inventory, filters, scope-aware shared editor, draft/edit/activate/stop/retire, native fallback and auth isolation');
    }finally{await browser.close();}
}
main().catch(e=>{console.error(e);process.exitCode=1;});
