'use strict';
// Real pinned upstream bundle and real generated extension assets, synthetic
// API responses only. No access to a live panel or real credentials.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const root=path.resolve(process.argv[2]);
const origin='https://cloud-test.ijeko.com',admin='/api/v2/xse-ci-admin';
let buildMode='match';
const token='Bearer synthetic-ui-admin',now=Math.floor(Date.now()/1000);
const machines=[{id:14,name:'SG-server-01',notes:'Native fixture',is_active:true,last_seen_at:now,servers_count:3,load_status:{cpu:1,mem:{used:100,total:1000},disk:{used:200,total:1000},net:{in_speed:0,out_speed:0},updated_at:now}}];
machines.push(
    {id:15,name:'ordinary-only-fixture',notes:'Native only',is_active:true,last_seen_at:now,servers_count:4,load_status:null},
    {id:16,name:'snell-zero-fixture',notes:'Zero nodes',is_active:true,last_seen_at:now,servers_count:0,load_status:null}
);
const scopes=[{id:3,shadowtls_remote_sni:'tls.example.com',name:'SG Snell',kind:'machine',native_machine_id:14,enabled:true,machine_admission_enabled:true,last_seen:now}];
const nodes=[
    {node_id:53,name:'sg-snell-02',native_machine_id:14,scope_id:3,host:'example.invalid',port:43311,version:6,mode:'default',rate:'1.00',group_ids:[3],state:'enabled',network_mode:true,network_ready:true,published:true,publication_enabled:true,revision:1,last_snapshot_at:now,traffic_upload:'100',traffic_download:'200',usage_reset_sequence:0,usage_baseline_upload:'0',usage_baseline_download:'0',transfer_enable:'0',runtime:{online_users:1,connections:2,observed_at:now,cache_ttl:1800,metrics:{kernel_status:true}}},
    {node_id:54,name:'historical-draft',native_machine_id:null,scope_id:7,host:'draft.example.invalid',port:43312,version:5,mode:'default',rate:'1.00',group_ids:[3],state:'draft',network_mode:false,published:false,publication_enabled:false,revision:2,last_snapshot_at:0,traffic_upload:'9007199254740993',traffic_download:'7',usage_baseline_upload:'3',usage_baseline_download:'2',transfer_enable:'9223372036854775807',runtime:null},
    {node_id:55,name:'historical-retired',native_machine_id:null,scope_id:8,host:'retired.example.invalid',port:43313,version:6,mode:'unshaped',rate:'1.00',group_ids:[3],state:'retired',network_mode:false,published:false,publication_enabled:false,revision:3,last_snapshot_at:0,traffic_upload:'0',traffic_download:'0',usage_baseline_upload:'0',usage_baseline_download:'0',transfer_enable:'0',runtime:null}
];
machines[0].last_seen_at=null;machines[0].load_status=null;
Object.assign(nodes[0],{native_machine_active:true,machine_admission_enabled:true,snell_runtime_status:'online',obfs:'',shadowtls_available:true,shadowtls_remote_sni:'tls.example.com',shadowtls:{enabled:false}});
const state={machine_id:14,machine_active:true,native_last_seen_at:0,snell_enabled:true,admission_available:true,credential_available:true,credential_storage_ready:true,scope_id:3,snell_last_seen_at:now,snell_runtime_status:'online',communication:{watch_enabled:true,connected_nodes:1,eligible_nodes:1,last_watch_at:now,https_last_seen_at:now,refresh_seconds:15,report_seconds:60},maintenance:null,nodes:[{id:53,name:nodes[0].name}]};
const syntheticSnellToken='c'.repeat(64);
const catalog=[
    {...state,managed_tls:{revision:0,state:'idle',allowed:['tls.example.com','other.example.com']},snell_nodes_count:1,snell_load:{cpu_basis_points:2300,mem_used:100,mem_total:1000,disk_used:200,disk_total:1000,observed_at:now,cache_ttl:1800}},
    {machine_id:15,machine_active:true,snell_enabled:false,scope_id:null,snell_nodes_count:0,snell_last_seen_at:0,snell_runtime_status:'not_configured',snell_load:null},
    {machine_id:16,machine_active:true,snell_enabled:true,scope_id:6,snell_nodes_count:0,snell_last_seen_at:0,snell_runtime_status:'never_seen',snell_load:null}
];
scopes.push({id:6,name:'zero fixture',kind:'machine',native_machine_id:16,enabled:true,machine_admission_enabled:true,last_seen:0});
const writes=[];
const nodeWrites=[];
const actionWrites=[];
const nativeNodes=[{id:101,type:'vless',name:'native-node-ci',rate:'1.00',group_ids:['3'],host:'native.example.invalid',port:443,server_port:443,parent_id:'0',route_ids:[],custom_outbounds:[],custom_routes:[],protocol_settings:{},machine_id:14,show:true,enabled:true,transfer_enable:0,rate_time_enable:false,rate_time_ranges:[],tags:[]}];
// Isolated mixed inventory for the server-detail associated-nodes regression.
const associatedNativeNode={id:141,type:'hysteria',name:'native-associated-ci',host:'native-associated.example.invalid',port:8443,enabled:true,machine_id:14};
let associatedMode='',associatedFixture;
let rejectRebind=false,retirementStatus,retirementConflict=false;
const pendingRebind=Promise.withResolvers(),pendingRetirement=Promise.withResolvers();
let snellCreated=null;
let rejectNodeInventory=false,v45Enabled=false;
let rejectPublication=false;
function enableFixture(id){
    const item=catalog.find(row=>row.machine_id===id);
    if(!item||!item.machine_active)throw Error('fixture identity unavailable');
    item.snell_enabled=true;item.scope_id=id+100;item.snell_runtime_status='never_seen';
    scopes.push({id:item.scope_id,name:'enabled fixture',kind:'machine',native_machine_id:id,enabled:true,machine_admission_enabled:true,last_seen:0});
    return {...item,token:syntheticSnellToken};
}
const staticDir=path.join(root,'public/assets/admin/assets');
const patched=fs.readdirSync(staticDir).find(x=>x.startsWith('index-xse-rc2-')&&x.endsWith('.js'));
assert.ok(patched);
const manifest=JSON.parse(fs.readFileSync(path.join(root,'public/assets/admin/manifest.json'),'utf8'));
const locales=fs.readdirSync(path.join(root,'public/assets/admin/locales')).filter(x=>x.endsWith('.js'));
let enabled=true;
let watchEnabled=false,workerReady=true;
let labelsEnabled=false,labelsDelay=false,labelsReject=false,releaseLabels=null;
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
let kernelMode='auto';
let credentialMode='valid',releaseCredential;
async function verifyRebind(page){
    associatedFixture={...nodes[0],node_id:304,name:'snell-associated-ci',state:'stopped',native_machine_id:null,revision:10,
        native_machine_active:true,machine_admission_enabled:true,scope_enabled:true,association_state:'detached',
        published:false,publication_enabled:false,runtime:null};
    nodes.push(associatedFixture);
    await page.setViewportSize({width:1440,height:1000});
    await page.goto(origin+'/admin#/server/snell?tab=nodes');
    const detachedRow=page.locator('#xse-rc2-native-node-host').getByRole('row').filter({hasText:'snell-associated-ci'});
    const detachedActions=detachedRow.getByRole('button',{name:'节点操作',exact:true});
    await detachedRow.getByText('未关联服务器',{exact:true}).waitFor();
    const openRebind=async()=>{
        await detachedActions.click();
        await page.getByRole('menuitem',{name:'重新绑定原服务器',exact:true}).click();
    };
    const beforeRebind=actionWrites.length;
    await openRebind();
    await page.getByRole('alertdialog').getByText(/保持停用和未发布/).waitFor();
    await page.getByRole('button',{name:'取消',exact:true}).click();
    assert.equal(actionWrites.length,beforeRebind,'cancel rebind must not write');
    await page.evaluate(()=>document.documentElement.classList.add('dark'));
    await page.setViewportSize({width:390,height:844});
    const detachedCard=page.locator('#xse-rc2-native-node-host .rounded-xl.overflow-hidden').filter({hasText:'snell-associated-ci'});
    await detachedCard.getByRole('button',{name:'节点操作',exact:true}).click();
    await page.getByRole('menuitem',{name:'重新绑定原服务器',exact:true}).click();
    const mobileRebind=page.getByRole('dialog',{name:'重新绑定原服务器？',exact:true});
    await mobileRebind.getByText(/保持停用和未发布/).waitFor();
    assert.ok(await mobileRebind.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.getBoundingClientRect().width<=innerWidth));
    await mobileRebind.getByRole('button',{name:'取消',exact:true}).click();
    await mobileRebind.waitFor({state:'hidden'});
    assert.equal(actionWrites.length,beforeRebind,'cancel mobile rebind must not write');
    await page.setViewportSize({width:1440,height:1000});
    await page.evaluate(()=>document.documentElement.classList.remove('dark'));
    rejectRebind=true;
    await openRebind();
    await page.getByRole('button',{name:'确认重新绑定',exact:true}).click();
    await page.getByText('状态或版本冲突，请刷新后重试',{exact:true}).waitFor();
    await detachedRow.getByText('未关联服务器',{exact:true}).waitFor();
    rejectRebind=false;
    const rebindRevision=associatedFixture.revision;
    await openRebind();
    const rebindRequest=page.waitForRequest(req=>req.method()==='POST'&&req.url().endsWith('/snell/product/rebind'));
    await page.getByRole('button',{name:'确认重新绑定',exact:true}).click();
    await rebindRequest;
    const releaseRebind=await pendingRebind.promise;
    assert.equal(await detachedActions.isDisabled(),true,'pending rebind must block another operation');
    assert.equal(actionWrites.length,beforeRebind+2);
    releaseRebind();
    await detachedRow.getByText('SG-server-01',{exact:true}).waitFor();
    assert.equal(await detachedRow.locator('[data-xse-node-state]').innerText(),'停止');
    assert.equal(await detachedRow.getByRole('switch').isChecked(),false);
    assert.deepEqual(actionWrites.slice(beforeRebind),Array(2).fill({p:admin+'/snell/product/rebind',body:{node_id:304,scope_id:3,revision:rebindRevision}}));
    await detachedActions.click();
    assert.equal(await page.getByRole('menuitem',{name:'重新绑定原服务器',exact:true}).count(),0);
    await page.keyboard.press('Escape');
    console.log('PASS detached Snell rebind desktop and mobile dark confirmation, cancel, conflict, single write and stopped/unpublished refresh');
}

async function verifyForceRetirement(page){
    const retirementMachine=machines.find(m=>m.id===16),retirementCatalog=catalog.find(m=>m.machine_id===16);
    retirementMachine.last_seen_at=0;
    Object.assign(retirementCatalog,{native_last_seen_at:0,snell_last_seen_at:now-600,snell_runtime_status:'offline',snell_enabled:false});
    retirementStatus={...retirementCatalog,admission_available:false,maintenance:null,nodes:[]};
    await page.setViewportSize({width:1440,height:1000});
    await page.goto(origin+'/admin#/server/machine?machine_id=16');
    const forceRetire=page.getByRole('button',{name:'强制退役并删除',exact:true});
    const forceTitle={name:'强制退役并删除服务器？',exact:true};
    const forceDialog=page.getByRole('alertdialog',forceTitle).or(page.getByRole('dialog',forceTitle));
    const forceSubmit=forceDialog.getByRole('button',{name:'确认强制退役并删除',exact:true});
    const forceName=forceDialog.getByRole('textbox',{name:/请输入服务器名/});
    const beforeRetirement=writes.length;
    const openForce=async()=>{await forceRetire.click();await forceDialog.waitFor()};
    await openForce();
    await forceDialog.getByText(/未收到排空证明.*未上报流量.*历史账本.*不可逆/).waitFor();
    assert.equal(await forceSubmit.isDisabled(),true);
    await forceName.fill('snell-zero-fixture ');
    assert.equal(await forceSubmit.isDisabled(),true);
    await forceName.fill('snell-zero-fixture');
    assert.equal(await forceSubmit.isEnabled(),true);
    const lightForceBackground=await forceDialog.evaluate(el=>getComputedStyle(el).backgroundColor);
    await forceDialog.getByRole('button',{name:'取消',exact:true}).click();
    await forceDialog.waitFor({state:'hidden'});
    assert.equal(writes.length,beforeRetirement,'cancel force retirement must not write');
    await page.evaluate(()=>document.documentElement.classList.add('dark'));
    await page.setViewportSize({width:390,height:844});
    await openForce();
    assert.equal(await forceName.inputValue(),'');
    assert.ok(await forceDialog.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.getBoundingClientRect().width<=innerWidth));
    assert.notEqual(await forceDialog.evaluate(el=>getComputedStyle(el).backgroundColor),lightForceBackground);
    retirementConflict=true;
    await forceName.fill('snell-zero-fixture');
    await forceSubmit.click();
    await page.getByText('retirement state changed',{exact:true}).waitFor();
    await forceDialog.waitFor({state:'hidden'});
    retirementConflict=false;
    await openForce();
    await forceName.fill('snell-zero-fixture');
    const forceRequest=page.waitForRequest(req=>req.method()==='POST'&&req.url().endsWith('/snell/product/force-retire'));
    await forceSubmit.click();await forceRequest;
    const releaseRetirement=await pendingRetirement.promise;
    assert.equal(await forceSubmit.isDisabled(),true);
    assert.equal(await forceName.isDisabled(),true);
    assert.equal(await forceDialog.getByRole('button',{name:'取消',exact:true}).isDisabled(),true);
    releaseRetirement();
    await page.getByText('服务器已强制退役并删除，历史账本已保留',{exact:true}).waitFor();
    await page.waitForURL(/\/server\/machine$/);
    // Route transitions briefly render both the old drawer and the list.
    await page.getByText('snell-zero-fixture',{exact:true}).filter({visible:true}).first().waitFor({state:'hidden'});
    assert.equal(await page.getByText('snell-zero-fixture',{exact:true}).filter({visible:true}).count(),0);
    assert.deepEqual(writes.slice(beforeRetirement),Array(2).fill({p:admin+'/snell/product/force-retire',body:{machine_id:16,scope_id:6,confirm_name:'snell-zero-fixture',acknowledge:true}}));
    console.log('PASS force retirement desktop and mobile dark dialog, exact name, cancellation, conflict, pending lock and refreshed Machine list');
}
async function main(){
    const browser=await chromium.launch({headless:true});
    const page=await browser.newPage({viewport:{width:1440,height:1000}});
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    page.on('dialog',async dialog=>{errors.push('Unexpected native dialog: '+dialog.message());await dialog.dismiss()});
    try{
        await page.addInitScript(({token})=>{
            localStorage.setItem('XBOARD_ACCESS_TOKEN',JSON.stringify({value:token,expire:Date.now()+3600000}));
            localStorage.setItem('i18nextLng','zh-CN');
            localStorage.setItem('vite-ui-theme','light');
            Object.defineProperty(navigator,'clipboard',{value:{writeText:async value=>{window.syntheticCopy=value}}});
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
            const ok=data=>route.fulfill({json:{status:'success',data}});
            const json=data=>route.fulfill({json:data});
            if(p===admin+'/config/fetch')return ok({server:{server_ws_enable:false,server_ws_url:""}});
            if(p===admin+'/snell/product/watch'){
                if(req.method()==='POST'){
                    const body=req.postDataJSON();
                    assert.deepEqual(body,{enabled:!watchEnabled});
                    writes.push({p,body});watchEnabled=body.enabled;
                }
                return json({available:true,enabled:watchEnabled,worker_ready:workerReady,connected_nodes:workerReady?0:null});
            }
            if(p===admin+'/snell/product/node-kernels'){
                if(req.method()==='POST'){
                    const body=req.postDataJSON();
                    assert.deepEqual(body,{node_id:101,revision:'revision-101',mode:'xray'});
                    kernelMode=body.mode;
                    writes.push({p,body});
                    return json({mode:kernelMode});
                }
                return json({nodes:[
                    {node_id:101,machine_id:14,mode:kernelMode,revision:'revision-101',allowed:['auto','xray'],
                        state:kernelMode==='auto'?'running':'pending',kernel:kernelMode==='auto'?'xray':null},
                    {node_id:141,machine_id:14,mode:'auto',state:'running',kernel:'singbox',allowed:['auto','singbox']}
                ]});
            }
            if(p===admin+'/snell/product/subscription-labels'){
                if(req.method()==='POST'){
                    const body=req.postDataJSON();
                    assert.equal(typeof body.enabled,'boolean');
                    writes.push({p,body});
                    if(labelsReject)return route.fulfill({status:503,json:{message:'synthetic save failure'}});
                    if(labelsDelay)await new Promise(resolve=>{releaseLabels=resolve});
                    labelsEnabled=body.enabled;
                }
                return json({enabled:labelsEnabled});
            }
            if(req.method()!=='GET'){
                const body=req.postDataJSON();
                writes.push({p,body});
                if(p===admin+'/snell/product/machine/credential'){
                    assert.equal(req.method(),'POST');assert.deepEqual(body,{machine_id:14,scope_id:3});
                    if(credentialMode==='different')return json({...body,scope_id:33,snell_enabled:true,token:syntheticSnellToken});
                    if(credentialMode==='delayed')await new Promise(resolve=>{releaseCredential=resolve});
                    return json({...body,snell_enabled:true,token:syntheticSnellToken});
                }
                if(p.includes('/server/manage')||p.includes('/snell/product/create')||p.includes('/snell/product/edit')||p.includes('/snell/product/metadata')||p.includes('/snell/product/transport/draft'))nodeWrites.push({p,body});
                if(p.includes('/snell/product/detach')||p.includes('/snell/product/rebind')||p.includes('/snell/product/state')||p.includes('/snell/product/copy')||p.includes('/snell/product/usage/reset')||p.includes('/snell/product/metadata')||p.includes('/snell/product/publication'))actionWrites.push({p,body});
                if(p===admin+'/snell/product/force-retire'){
                    assert.equal(req.method(),'POST');
                    assert.deepEqual(body,{machine_id:16,scope_id:6,confirm_name:'snell-zero-fixture',acknowledge:true});
                    if(retirementConflict)return route.fulfill({status:409,json:{message:'retirement state changed'}});
                    await new Promise(resolve=>pendingRetirement.resolve(resolve));
                    machines.splice(machines.findIndex(m=>m.id===16),1);
                    catalog.splice(catalog.findIndex(m=>m.machine_id===16),1);
                    return json({machine_id:16,scope_id:6,deleted:true});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/create'){
                    assert.equal(body.scope_id,3);assert.equal(body.port,body.server_port??body.port);
                    snellCreated={node_id:201,scope_id:body.scope_id,revision:1,state:'draft',native_machine_id:14,host:body.host,port:body.port,public_port:String(body.port),version:body.version,mode:body.mode,network_mode:true,shadowtls_available:true,shadowtls:{enabled:false}};
                    return json({node_id:201,revision:1,state:'draft'});
                }
                if(req.method()==='POST'&&p===admin+'/server/manage/save'&&body.name==='native-node-ci')
                    return ok({id:101});
                if(req.method()==='POST'&&p===admin+'/server/machine/save'&&['plain-native-ci','new-snell-ci'].includes(body.name)&&!body.id&&body.is_active===true){
                    const id=body.name==='plain-native-ci'?18:19;
                    if(machines.some(m=>m.id===id))return route.fulfill({status:409,json:{message:'duplicate fixture creation'}});
                    machines.push({id,name:body.name,notes:body.notes||'',is_active:true,last_seen_at:0,servers_count:0,load_status:null});
                    catalog.push({machine_id:id,machine_active:true,snell_enabled:false,scope_id:null,snell_nodes_count:0,snell_last_seen_at:0,snell_runtime_status:'not_configured',snell_load:null});
                    const snell=body.snell_enabled===true?enableFixture(id):null;
                    return ok({id,token:'synthetic-native-'+id,install_command:'synthetic native install '+id,...(snell?{snell}:{})});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/machine/capability'&&body.machine_id===15&&body.snell_enabled===true)
                    return json(enableFixture(15));
                if(req.method()==='POST'&&p===admin+'/snell/product/machine/capability'&&body.machine_id===16&&body.snell_enabled===false){
                    const item=catalog.find(x=>x.machine_id===16);
                    item.snell_enabled=false;
                    return json({machine_id:16,snell_enabled:false});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/metadata'){
                    const node=nodes.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                    if(!node||node.revision!==body.revision)return route.fulfill({status:409,json:{message:'stale metadata'}});
                    node.name=body.name;node.tags=body.tags;node.revision++;return json({node_id:node.node_id,revision:node.revision,metadata_only:true});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/edit'){
                    const node=nodes.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                    if(!node||node.state!=='draft'||node.revision!==body.revision)return route.fulfill({status:409,json:{message:'stale draft edit'}});
                    node.host=body.host;node.port=body.port;node.public_port=String(body.port);node.name=body.name;node.rate=String(body.rate);node.group_ids=body.group_ids;node.version=Number(body.version);node.mode=body.mode;node.tags=body.tags;node.revision++;
                    return json({scope_id:node.scope_id,node_id:node.node_id,revision:node.revision,state:'draft'});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/publication'){
                    const node=nodes.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                    if(rejectPublication||!node||node.revision!==body.revision||node.state!=='enabled'||!['publish','unpublish'].includes(body.action)||body.action==='publish'&&!node.network_ready)return route.fulfill({status:409,json:{message:'stale publication readiness'}});
                    node.publication_enabled=body.action==='publish';node.published=false;node.network_ready=false;node.revision++;
                    return json({node_id:node.node_id,revision:node.revision,publication_enabled:node.publication_enabled});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/state'){
                    const node=nodes.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                    if(!node||node.revision!==body.revision)return route.fulfill({status:409,json:{message:'stale state'}});
                    if(body.action==='retire'&&node.state==='enabled')return route.fulfill({status:409,json:{message:'stop first'}});
                    node.state=({enable:'enabled',stop:'stopped',retire:'retired',delete:'retired'})[body.action];node.revision++;node.published=false;node.publication_enabled=false;node.network_ready=false;
                    return json({node_id:node.node_id,revision:node.revision,state:node.state,published:false,...(body.action==='delete'?{deleted:true}:{})});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/usage/reset'){
                    const node=nodes.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                    if(!node||node.revision!==body.revision||Number(node.usage_reset_sequence??0)!==Number(body.expected_sequence))return route.fulfill({status:409,json:{message:'stale reset'}});
                    node.usage_reset_sequence=Number(body.expected_sequence)+1;node.usage_baseline_upload=node.traffic_upload;node.usage_baseline_download=node.traffic_download;
                    return json({node_id:node.node_id,usage_reset_sequence:node.usage_reset_sequence,display_only:false,traffic_period_reset:true,traffic_period_sequence:node.usage_reset_sequence});
                }
                if(req.method()==='POST'&&p===admin+'/snell/product/copy'){
                    const node=nodes.find(n=>n.node_id===body.source_node_id&&n.scope_id===body.source_scope_id);
                    if(!node||node.state==='retired'||body.relocate_draft!==false)return route.fulfill({status:409,json:{message:'copy denied'}});
                    const copied={...node,node_id:202,scope_id:Number(body.scope_id),name:body.name,host:body.host,port:Number(body.port),public_port:String(body.port),state:'draft',revision:1,published:false,publication_enabled:false,traffic_upload:'0',traffic_download:'0',usage_baseline_upload:'0',usage_baseline_download:'0',runtime:null};
                    nodes.push(copied);return json({node_id:202,enabled:false,published:false,revision:1,state:'draft',scope_id:Number(body.scope_id),source_node_id:node.node_id,source_retired:false});
                }
            if(req.method()==='POST'&&p===admin+'/snell/product/detach'){
                const node=nodes.find(n=>n.node_id===body.node_id&&n.scope_id===body.scope_id);
                if(!node||node.revision!==body.revision)return route.fulfill({status:409,json:{message:'stale detach'}});
                node.state='stopped';node.published=false;node.publication_enabled=false;node.association_state='draining';node.revision++;
                return json({node_id:node.node_id,scope_id:node.scope_id,revision:node.revision,association_state:'draining'});
            }
            if(req.method()==='POST'&&p===admin+'/snell/product/rebind'){
                const node=associatedFixture;
                assert.deepEqual(body,{node_id:node.node_id,scope_id:node.scope_id,revision:node.revision});
                assert.equal(node.association_state,'detached');
                if(rejectRebind)return route.fulfill({status:409,json:{message:'stale rebind'}});
                await new Promise(resolve=>pendingRebind.resolve(resolve));
                Object.assign(node,{association_state:'attached',revision:node.revision+1,native_machine_id:14});
                return json({node_id:node.node_id,scope_id:node.scope_id,revision:node.revision,association_state:'attached'});
            }
            if(req.method()==='POST'&&p===admin+'/snell/product/machine/tls-policy'){
                assert.deepEqual(req.postDataJSON(),{machine_id:14,scope_id:3,revision:0,action:'probe',sni:'other.example.com'});
                Object.assign(catalog[0].managed_tls,{revision:1,state:'verified',sni:'other.example.com',probe_ms:17});
                return json({machine_id:14,scope_id:3,revision:1});
            }
                return route.fulfill({status:403,json:{message:'unexpected mutation denied in fixture'}});
            }
            if(p===admin+'/snell/product/context'){
                const kind=u.searchParams.get('kind');
                return json({items:kind==='group'?[{id:3,name:'UAT'}]:kind==='machine'?machines:scopes,next_after:null,v45_obfs:v45Enabled,udp_relay_available:true});
            }
            if(p===admin+'/snell/product/index')return rejectNodeInventory?route.fulfill({status:503,json:{message:'synthetic inventory failure'}}):json({nodes:nodes.map(n=>({udp_relay:false,udp_relay_active:false,udp_relay_available:false,...n})),next_after:null});
            if(p===admin+'/server/manage/getNodes')return ok(nativeNodes);
            if(p===admin+'/server/machine/nodes')return ok(u.searchParams.get('machine_id')==='14'&&associatedMode!=='snell'?[associatedNativeNode]:[]);
            if(p===admin+'/server/group/fetch')return ok([{id:3,name:'UAT'}]);
            if(p===admin+'/snell/product/machine/status'&&u.searchParams.get('machine_id')==='16'&&retirementStatus)return json(retirementStatus);
            if(p===admin+'/snell/product/machine/status'&&associatedMode==='error')return route.fulfill({status:503,json:{}});
            if(p===admin+'/snell/product/machine/status')return json({...state,build_versions:{actual:buildMode==='unknown'?null:{tag:'m6.9-uat-r5-rc3',node:'a'.repeat(40),core:'b'.repeat(40)},observed_at:now,comparison:{status:buildMode,fields:buildMode==='different'?['node']:[]}},snell_load:catalog[0].snell_load,nodes:(associatedMode==='native'?[]:associatedMode?[associatedFixture]:nodes).filter(n=>n.scope_id===3&&n.state!=='retired'&&n.association_state!=='detached').map(n=>({association_state:n.association_state,id:n.node_id,name:n.name,type:'snell',host:n.host,port:n.port,version:n.version,obfs:n.obfs||'',shadowtls:n.shadowtls||{enabled:false},activated:n.state==='enabled',state:n.state,revision:n.revision,runtime:n.runtime}))});
            if(p===admin+'/snell/product/machine/catalog')return json({items:catalog,next_after:null});
            if(p===admin+'/snell/product/machine/history')return json({machine_id:14,range_hours:Number(u.searchParams.get('range_hours')),samples:[{...catalog[0].snell_load,recorded_at:now}]});
            if(p===admin+'/snell/native/monthly'){
                assert.equal(req.method(),'GET');
                assert.equal(u.searchParams.get('dashboard'),'1');
                assert.ok(!u.search.includes('fixture.test'));
                const uid=req.headers()['x-snell-user-email']==='demo%40fixture.test'?42:Number(u.searchParams.get('uid'))||null;
                const status=uid===43?'incomplete':uid===44?'mismatch':'balanced';
                const stats={raw_upload:123,raw_download:456,weighted_upload:246,weighted_download:912,status,
                    all_protocol_upload:1024,all_protocol_download:1024,pending_reconciliation:0};
                return json({dashboard:1,capacity:[{scope_id:4,name:'测试服务器',hot:9000,limit:10000,level:'critical',eligible:123,archived:8000,latest:0,automatic:true},
                    {scope_id:5,name:'容量样例',hot:48500,limit:50000,level:'protection',eligible:0,archived:7000,draining:true,
                     reserve:{rows:128,max_rows:2000,bytes:4096,max_bytes:67108864,enabled:true,oldest:now},rate_hour:1200,eta_seconds:9000,recommended:50000,retention_seconds:300,policy:{dynamic_retention:true,mode:'recommend',target:60,protect:95},
                     status:'no_eligible',failures:0,jobs:[{started_at:now-1,finished_at:now,status:'archived',retention_seconds:0,reserve_drained:128,before_hot:50500,after_hot:48500,moved:2000}]}],period:{from:'2026-12-01',to:'2026-12-07'},filters:{user_id:uid},timezone:'Asia/Shanghai',
                    summary:stats,nodes:[{...stats,node_id:53,rates:[{rate:'2.00'}],days:[{...stats,date:'2026-12-01',native_upload:123,native_download:456,
                        difference_upload:0,difference_download:0,audit_status:'balanced'}]}]});
            }
            if(p===admin+'/snell/native/reconciliation/pending')return json([]);
            if(p===admin+'/server/machine/fetch')return ok(machines);
            if(p===admin+'/server/machine/installCommand')return ok({command:'synthetic native install'});
            if(p==='/api/v2/user/info')return ok({id:1,email:'test@example.invalid',is_admin:true});
            return ok([]);
        });
        const lifecycleOnly=process.argv.includes('--lifecycle');
        const rebindOnly=process.argv.includes('--rebind'),forceRetireOnly=process.argv.includes('--force-retire');
        if(lifecycleOnly||rebindOnly||forceRetireOnly){
            if(lifecycleOnly||rebindOnly)await verifyRebind(page);
            if(lifecycleOnly||forceRetireOnly)await verifyForceRetirement(page);
            assert.deepEqual(errors,[]);
            return;
        }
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
        assert.match(await machineRow.innerText(),/在线/);assert.match(await machineRow.innerText(),/23%/);
        assert.equal(await page.getByRole('button',{name:'Snell 扩展部署',exact:true}).count(),0);
        const nativeAdd=page.locator('[data-xse-native-machine-add="true"]');
        await nativeAdd.click();
        let nativeForm=page.locator('[data-xse-native-machine-form="true"]');
        let snellSwitch=nativeForm.locator('[data-xse-snell-switch="true"]');
        await snellSwitch.waitFor();
        assert.equal(await snellSwitch.getAttribute('role'),'switch');
        assert.equal(await snellSwitch.getAttribute('type'),'button');
        assert.equal(await snellSwitch.getAttribute('aria-checked'),'false');
        assert.equal(await snellSwitch.isDisabled(),false);
        await snellSwitch.click();
        // React controlled state is asynchronous; require the actual accessible state
        // and corresponding form fields, rather than reading immediately after click.
        await nativeForm.locator('[data-xse-snell-switch="true"][aria-checked="true"]').waitFor({state:'visible',timeout:5000});
        await nativeForm.locator('[name="xse_ip"]').waitFor({state:'visible',timeout:5000});
        assert.equal(await snellSwitch.getAttribute('aria-checked'),'true');
        await snellSwitch.click();
        await nativeForm.locator('[data-xse-snell-switch="true"][aria-checked="false"]').waitFor({state:'visible',timeout:5000});
        await nativeForm.locator('[name="xse_ip"]').waitFor({state:'detached',timeout:5000});
        await snellSwitch.press('Space');
        await nativeForm.locator('[data-xse-snell-switch="true"][aria-checked="true"]').waitFor({state:'visible',timeout:5000});
        await nativeForm.locator('[name="xse_ip"]').waitFor({state:'visible',timeout:5000});
        await snellSwitch.press('Enter');
        await nativeForm.locator('[data-xse-snell-switch="true"][aria-checked="false"]').waitFor({state:'visible',timeout:5000});
        await nativeForm.locator('[name="xse_ip"]').waitFor({state:'detached',timeout:5000});
        assert.equal(writes.length,0,'mouse and keyboard toggles must not issue writes');
        await nativeForm.locator('input[name="name"]').fill('plain-native-ci');
        await nativeForm.locator('input[name="name"]').press('Tab');
        await nativeForm.locator('button[type="submit"]').click();
        await page.getByText('synthetic-native-18',{exact:true}).waitFor();
        await page.keyboard.press('Escape');
        await page.getByText('synthetic-native-18',{exact:true}).waitFor({state:'hidden'});
        assert.equal(writes.length,1);
        assert.equal(Object.hasOwn(writes[0].body,'snell_enabled'),false);
        // UI-07: the native node form keeps ordinary qL creation unchanged and
        // routes an explicitly selected Snell node to the product endpoint.
        await page.goto(origin+'/admin#/server/manage');
        const kernelCell=page.locator('[data-xse-kernel="101"]').first();
        await kernelCell.getByText('Xray',{exact:true}).waitFor({timeout:10000});
        const kernelSelect=kernelCell.getByRole('combobox');
        assert.equal(await kernelSelect.inputValue(),'auto');
        assert.equal(await kernelSelect.locator('option[value=singbox]').isDisabled(),true);
        await kernelSelect.selectOption('xray');
        await kernelCell.getByRole('button',{name:'取消'}).click();
        assert.equal(await kernelSelect.inputValue(),'auto');
        await kernelSelect.selectOption('xray');
        await kernelCell.getByRole('button',{name:'确认'}).click();
        await kernelCell.getByText('等待切换',{exact:true}).waitFor({timeout:5000});
        assert.equal(await kernelCell.getByText('Xray',{exact:true}).count(),0);
        assert.equal(writes.filter(w=>w.p===admin+'/snell/product/node-kernels').length,1);
        console.log('PASS native kernel observed, incompatible disabled, cancel, force and pending state');
        const contextReadsBeforeNative=calls.filter(c=>c.p===admin+'/snell/product/context').length;
        await page.getByRole('button',{name:/add node|新增节点|添加节点/i}).first().click();
        let nodeForm=page.locator('[data-xse-native-node-dialog="true"]');
        await nodeForm.waitFor({state:'visible',timeout:15000});
        let protocol=nodeForm.locator('[data-xse-node-protocol="true"]');
        await protocol.click();
        await page.getByRole('option',{name:'VLess',exact:true}).click();
        await nodeForm.locator('[name="name"]').fill('native-node-ci');
        await nodeForm.locator('[name="host"]').fill('native.example.invalid');
        await nodeForm.locator('[name="port"]').fill('443');
        await nodeForm.locator('[name="server_port"]').fill('443');
        await nodeForm.locator('[data-xse-node-submit="true"]').click();
        await nodeForm.waitFor({state:'hidden'});
        const nativeNodeSaveCount=nodeWrites.filter(x=>x.p===admin+'/server/manage/save').length;
        assert.equal(nativeNodeSaveCount,1);assert.equal(nodeWrites.filter(x=>x.p===admin+'/snell/product/create').length,0);
        assert.equal(calls.filter(c=>c.p===admin+'/snell/product/context').length,contextReadsBeforeNative,'ordinary form must not read Snell resources');
        assert.equal(nodeWrites.find(x=>x.p===admin+'/server/manage/save').body.name,'native-node-ci');
        await page.getByRole('button',{name:/add node|新增节点|添加节点/i}).first().click();
        nodeForm=page.locator('[data-xse-native-node-dialog="true"]');
        await nodeForm.waitFor({state:'visible',timeout:15000});
        protocol=nodeForm.locator('[data-xse-node-protocol="true"]');
        await protocol.click();
        await page.getByRole('option',{name:'Snell',exact:true}).click();
        await page.getByText('Snell 版本',{exact:true}).waitFor();
        await nodeForm.locator('[data-xse-snell-version="true"]').click();
        assert.equal(await page.getByRole('option',{name:'V5',exact:true}).count(),1);
        assert.equal(await page.getByRole('option',{name:'V6',exact:true}).count(),1);
        assert.equal(await page.getByRole('option',{name:'V4',exact:true}).count(),0);
        assert.equal(await page.getByRole('option',{name:'V4（未启用）',exact:true}).isDisabled(),true);
        await page.getByRole('option',{name:'V6',exact:true}).click();
        const machineSelect=nodeForm.locator('[data-xse-node-machine-select="true"]');
        await machineSelect.waitFor();
        await machineSelect.click();
        assert.equal(await page.getByRole('option',{name:/SG-server-01/}).count(),1);
        assert.equal(await page.getByRole('option',{name:/ordinary-only-fixture/}).count(),0);
        await page.getByRole('option',{name:/SG-server-01/}).click();
        const newTls=nodeForm.locator('[data-xse-shadow-switch]');
        await newTls.click({timeout:5000});
        await nodeForm.getByText('远端 TLS 握手端口',{exact:true}).waitFor({timeout:5000});
        for(const value of ['443','tls.example.com']){
            const input=nodeForm.locator('input[value="'+value+'"]');
            assert.equal(await input.evaluate(el=>el.readOnly),true);
        }
        await newTls.click();
        assert.equal(await newTls.getAttribute('aria-checked'),'false');
        await nodeForm.locator('[data-xse-node-groups="true"]').click();
        await page.getByText('UAT',{exact:true}).last().click();
        await nodeForm.locator('[name="name"]').fill('snell-node-ci');
        await nodeForm.locator('[name="host"]').fill('snell.example.invalid');
        await nodeForm.locator('[name="port"]').fill('43311');
        await nodeForm.locator('[name="server_port"]').fill('43311');
        await nodeForm.getByRole('button',{name:/submit|保存|提交/i}).last().click();
        await page.waitForTimeout(500);
        assert.equal(nodeWrites.filter(x=>x.p===admin+'/snell/product/create').length,1);
        assert.equal(nodeWrites.filter(x=>x.p===admin+'/server/manage/save').length,nativeNodeSaveCount,'Snell must never use native qL');
        assert.deepEqual(nodeWrites.find(x=>x.p===admin+'/snell/product/create').body,{scope_id:3,name:'snell-node-ci',rate:'1',group_ids:[3],version:6,mode:'default',
            code:null,tags:[],transfer_enable:'0',rate_time_enable:false,rate_time_ranges:[],udp_relay:false,host:'snell.example.invalid',port:43311,network_mode:true,ingress_preview:false});
        await menu.click();
        await page.locator('#xse-product-content').waitFor({state:'visible'});
        assert.equal(await page.locator('#xse-product-dialog').evaluate(d=>d.matches(':modal')),false);
        assert.equal(await menu.getAttribute('aria-current'),'page');
        assert.equal(await page.locator('[data-xse-tab]').count(),5);
        const serverHost=page.locator('#xse-rc2-native-server-host');
        const snellRow=serverHost.getByRole('row').filter({hasText:'SG-server-01'});
        await snellRow.getByText('1',{exact:true}).first().waitFor({timeout:30000});
        assert.match(await snellRow.innerText(),/在线/);
        await serverHost.getByRole('row').filter({hasText:'snell-zero-fixture'}).getByText('0',{exact:true}).first().waitFor();
        assert.equal(await serverHost.getByText('ordinary-only-fixture',{exact:true}).count(),0);
        assert.equal(await serverHost.getByText('plain-native-ci',{exact:true}).count(),0);
        const actions=serverHost.locator('[data-xse-machine-actions="14"]:visible').first();
        const checkActions=async()=>{
            await actions.waitFor({state:'visible',timeout:8000});
            const buttons=actions.getByRole('button');
            assert.deepEqual(await buttons.evaluateAll(es=>es.map(e=>e.getAttribute('aria-label'))),
                ['服务器详情','Snell 节点','编辑服务器','停用 Snell 接入']);
            const rects=await buttons.evaluateAll(es=>es.map(e=>{
                const r=e.getBoundingClientRect();
                return [r.x,r.y,r.width,r.height,e.querySelectorAll('svg').length,getComputedStyle(e).color];
            }));
            assert.ok(rects.every(([x,y,w,h,n],i)=>Math.abs(y-rects[0][1])<1&&w>=32&&h>=32&&n===1&&(!i||x>=rects[i-1][0]+32)));
            assert.notEqual(rects[3][5],rects[0][5]);
            assert.equal(await actions.locator('button.text-destructive[data-xse-disable-snell]').count(),1);
        };
        await checkActions();
        assert.equal(await serverHost.locator('button.text-destructive:not([data-xse-disable-snell])').count(),0);
        await serverHost.getByRole('button',{name:'握手配置 · 未检测'}).click();
        await page.getByLabel('远端握手域名',{exact:true}).selectOption('other.example.com');
        await page.getByRole('button',{name:'检测并应用'}).click();
        await page.getByRole('button',{name:'确认操作'}).waitFor({timeout:4000});
        await page.getByRole('dialog').getByRole('button',{name:'取消',exact:true}).click();
        await page.getByRole('button',{name:'测试握手'}).click();
        await serverHost.getByRole('button',{name:'握手配置 · 检测通过'}).waitFor({timeout:7000});
        const beforeIcons=writes.length;
        await actions.getByRole('button',{name:'编辑服务器'}).click();
        const editMachine=page.locator('[data-xse-native-machine-form="true"]');
        await editMachine.waitFor({state:'visible'});
        assert.equal(await editMachine.locator('input[name="name"]').inputValue(),'SG-server-01');
        await page.getByRole('button',{name:'取消',exact:true}).click();
        await editMachine.waitFor({state:'hidden',timeout:5000});
        const power=actions.getByRole('button',{name:'停用 Snell 接入'});
        await power.hover();
        await page.getByRole('tooltip',{name:'停用 Snell 接入'}).waitFor({timeout:5000});
        await power.click();
        await page.getByText(/SG-server-01.*SID: 14.*原生协议不受影响/).waitFor({timeout:5000});
        await page.getByRole('button',{name:'取消',exact:true}).click();
        await page.getByRole('button',{name:'确认停用'}).waitFor({state:'hidden'});
        assert.equal(writes.length,beforeIcons,'opening, editing and cancelling must not change a server');
        await page.setViewportSize({width:390,height:844});
        await snellRow.waitFor({state:'hidden',timeout:5000});
        await checkActions();
        await actions.scrollIntoViewIfNeeded();
        const identityBox=await serverHost.getByText('Native fixture',{exact:true}).boundingBox();
        const actionBox=await actions.boundingBox();
        assert.ok(identityBox && actionBox && actionBox.y>=identityBox.y+identityBox.height &&
            actionBox.x>=0 && actionBox.x+actionBox.width<=390,'mobile actions must fit below the machine identity');
        await power.click();
        await page.getByRole('button',{name:'确认停用',exact:true}).waitFor({timeout:5000});
        await page.getByRole('button',{name:'取消',exact:true}).click();
        await page.getByRole('button',{name:'确认停用',exact:true}).waitFor({state:'hidden',timeout:5000});
        assert.equal(writes.length,beforeIcons,'mobile cancel must not change a server');
        await page.setViewportSize({width:1440,height:1000});
        await snellRow.waitFor({state:'visible',timeout:5000});
        await checkActions();
        assert.equal(await page.locator('[data-xse-legacy-server-dom]').isVisible(),false);
        await serverHost.locator('[data-xse-native-machine-add="true"]').click();
        nativeForm=page.locator('[data-xse-native-machine-form="true"]');
        snellSwitch=nativeForm.locator('[data-xse-snell-switch="true"]');
        await snellSwitch.waitFor();
        assert.equal(await snellSwitch.getAttribute('aria-checked'),'true');
        assert.equal(await snellSwitch.isDisabled(),true);
        await nativeForm.locator('input[name="name"]').fill('new-snell-ci');
        await nativeForm.locator('input[name="name"]').press('Tab');
        await nativeForm.locator('button[type="submit"]').click();
        await page.getByText('synthetic-native-19',{exact:true}).waitFor();
        await page.keyboard.press('Escape');
        const command=page.getByRole('textbox',{name:'Snell 安装命令',exact:true});
        await command.waitFor({timeout:15000});
        assert.match(await command.inputValue(),/--scope-id 119 --machine-id 19/);
        assert.match(await command.inputValue(),/--candidate-tag 'm6\.9-uat-r5-rc1'/);
        await page.getByRole('button',{name:'关闭并清除凭证'}).click();
        await command.waitFor({state:'detached'});
        await serverHost.getByText('new-snell-ci',{exact:true}).waitFor();
        await serverHost.getByRole('button',{name:'启用已有服务器'}).click();
        await page.getByRole('combobox',{name:'已有原生服务器'}).selectOption('15');
        await page.getByRole('button',{name:'确认启用 Snell'}).click();
        await command.waitFor();
        assert.match(await command.inputValue(),/--scope-id 115 --machine-id 15/);
        await page.getByRole('button',{name:'关闭并清除凭证'}).click();
        await command.waitFor({state:'detached'});
        await serverHost.getByText('ordinary-only-fixture',{exact:true}).waitFor();
        const machineWrites=writes.filter(x=>x.p===admin+'/server/machine/save'||x.p===admin+'/snell/product/machine/capability');
        assert.equal(machineWrites.length,3);
        assert.equal(machineWrites.find(x=>x.body.name==='new-snell-ci').body.snell_enabled,true);
        assert.deepEqual(machineWrites.find(x=>x.p===admin+'/snell/product/machine/capability').body,{machine_id:15,snell_enabled:true});
        assert.equal(machines.filter(m=>m.id===15).length,1);
        assert.equal(await page.locator('body').getByText(syntheticSnellToken,{exact:true}).count(),0);
        const stopEmpty=serverHost.locator('[data-xse-machine-actions="16"]:visible').first();
        const beforeStop=writes.length;
        await stopEmpty.getByRole('button',{name:'停用 Snell 接入'}).click();
        await page.getByText(/snell-zero-fixture.*SID: 16/).waitFor({timeout:5000});
        assert.equal(writes.length,beforeStop);
        await page.getByRole('button',{name:'确认停用',exact:true}).click();
        await stopEmpty.waitFor({state:'hidden',timeout:10000});
        assert.deepEqual(writes.slice(beforeStop),[{p:admin+'/snell/product/machine/capability',body:{machine_id:16,snell_enabled:false}}]);
        assert.equal(writes.some(w=>w.p===admin+'/server/machine/drop'),false);
        console.log('PASS horizontal Machine action icons, native edit, tooltip, cancel and confirmed Snell-only disable');
        const nativeNodeReadsBefore=calls.filter(c=>c.p===admin+'/server/manage/getNodes').length;
        await page.locator('[data-xse-tab="nodes"]').click();
        const nodeHost=page.locator('#xse-rc2-native-node-host');
        await nodeHost.getByText('sg-snell-02',{exact:true}).waitFor();
        const nodeSummary=nodeHost.locator('[data-xse-node-summary="true"]');
        assert.match(await nodeSummary.innerText(),/总数 2.*草稿 1.*启用 1.*已发布 1/s);
        assert.equal(await nodeSummary.evaluate(e=>e.parentElement?.dataset.xseNodeToolbar),'true','summary must share the compact native toolbar row');
        const nodePanelStyle=await nodeHost.evaluate(e=>{const s=getComputedStyle(e);return {border:s.borderTopWidth,padding:s.paddingTop,margin:s.marginTop}});
        assert.deepEqual(nodePanelStyle,{border:'0px',padding:'0px',margin:'0px'},'native node host must not be wrapped in a second card');
        const nodeHeaderButtons=nodeHost.locator('thead button');
        assert.ok(await nodeHeaderButtons.count()>0,'native header controls must be mounted');
        for(const width of await nodeHeaderButtons.evaluateAll(elements=>elements.filter(e=>e.isConnected&&e.getClientRects().length).map(e=>getComputedStyle(e).borderTopWidth)))assert.equal(width,'0px','extension shell must not box native table headers');
        assert.match(await nodeHost.getByRole('row').filter({hasText:'sg-snell-02'}).innerText(),/300 B.*累计 300 B/s);
        assert.match(await nodeHost.getByRole('row').filter({hasText:'historical-draft'}).innerText(),/独立部署.*—.*8 PB/s);
        assert.equal(await nodeHost.getByText('1',{exact:true}).count(),1,'actual runtime online users must be shown');
        assert.equal(await page.locator('[data-xse-legacy-node-dom]').isVisible(),false);
        assert.equal(await nodeHost.locator('[data-xse-node-actions-pending]').count(),0,'active 007 actions must not retain the planned placeholder');
        assert.equal(calls.filter(c=>c.p===admin+'/server/manage/getNodes').length,nativeNodeReadsBefore,'Snell list must not fall back to native node inventory');
        assert.equal(await nodeHost.getByRole('button',{name:/删除|重置流量|停用/}).count(),0,'managed actions must never expose native write labels');
        const actionRow=nodeHost.getByRole('row').filter({hasText:'sg-snell-02'});
        assert.match(await actionRow.innerText(),/服务器在线/);
        const waitPublicationStatus=async(rowText,label)=>page.waitForFunction(({rowText,label})=>{
            const row=[...document.querySelectorAll('#xse-rc2-native-node-host tr')].find(item=>item.textContent?.includes(rowText));
            return row?.querySelector('[data-xse-publication-status="true"]')?.textContent?.trim()===label;
        },{rowText,label});
        const nameCell=actionRow.getByText('sg-snell-02',{exact:true}).locator('xpath=ancestor::td[1]');
        assert.equal(await nameCell.locator('[data-xse-snell-version-label]').innerText(),'Snell v6','protocol badge must remain beside the node name');
        assert.equal(await nameCell.locator('[data-xse-stls-label]').count(),0,'availability alone must not imply an active wrapper');
        assert.equal(await nameCell.locator('[data-xse-transport-label]').innerText(),'无混淆');
        assert.equal(await nameCell.getByText(/运行状态/).count(),0,'runtime text belongs in the resource card');
        const nameLayout=await nameCell.locator('[data-xse-node-name]').evaluate(e=>{
            const [dot,name]=[...e.children].map(child=>child.getBoundingClientRect());
            return {direction:getComputedStyle(e).flexDirection,centerOffset:Math.abs(dot.y+dot.height/2-name.y-name.height/2)};
        });
        assert.equal(nameLayout.direction,'row');
        assert.ok(nameLayout.centerOffset<1,'node dot and name must share the native single-row center line');
        assert.ok(await nameCell.getByText('sg-snell-02',{exact:true}).evaluate(e=>{
            const range=document.createRange();
            range.selectNodeContents(e);
            const bounds=range.getBoundingClientRect();
            const lineHeight=parseFloat(getComputedStyle(e).lineHeight);
            return bounds.height>0&&bounds.height<=lineHeight+1;
        }),'node name must not wrap into an extra row');
        const resourceReads=()=>calls.filter(x=>x.p===admin+'/snell/product/machine/status').length;
        const readsBeforeHover=resourceReads(),resourceTrigger=actionRow.getByRole('button',{name:'节点资源状态',exact:true});
        const publicationSwitch=actionRow.getByRole('switch',{name:'订阅显隐',exact:true});
        const switchStyle=await publicationSwitch.evaluate(e=>{const s=getComputedStyle(e);return {width:s.width,height:s.height,padding:s.padding,borderTop:s.borderTopWidth,borderLeft:s.borderLeftWidth,borderTopColor:s.borderTopColor}});
        assert.deepEqual(switchStyle,{width:'36px',height:'20px',padding:'0px',borderTop:'2px',borderLeft:'2px',borderTopColor:'rgba(0, 0, 0, 0)'},'visibility column must use the native 36x20 switch');
        const switchThumb=publicationSwitch.locator('span').first();
        assert.deepEqual(await switchThumb.evaluate(e=>{const s=getComputedStyle(e);return {width:s.width,height:s.height}}),{width:'16px',height:'16px'},'visibility switch thumb must use the native 16px circle');
        const resourceTriggerStyle=await resourceTrigger.evaluate(e=>{const s=getComputedStyle(e);return {width:s.width,height:s.height,padding:s.padding,borderTop:s.borderTopWidth,borderLeft:s.borderLeftWidth,background:s.backgroundColor}});
        assert.equal(resourceTriggerStyle.width,'10px','node status dot must be 10px wide');
        assert.equal(resourceTriggerStyle.height,'10px','node status dot must be 10px high');
        assert.equal(resourceTriggerStyle.padding,'0px','node status dot must not carry button padding');
        assert.equal(resourceTriggerStyle.borderTop,'0px','node status dot must not carry a button border');
        assert.equal(resourceTriggerStyle.borderLeft,'0px','node status dot must not carry a button border');
        assert.match(resourceTriggerStyle.background,/rgba\(0, 0, 0, 0\)|transparent/,'node status dot trigger must be transparent');
        const actionButton=actionRow.getByRole('button',{name:'节点操作',exact:true});
        const actionStyle=await actionButton.evaluate(e=>{const s=getComputedStyle(e);return {width:s.width,height:s.height,padding:s.padding,borderTop:s.borderTopWidth,borderLeft:s.borderLeftWidth}});
        assert.deepEqual(actionStyle,{width:'32px',height:'32px',padding:'0px',borderTop:'0px',borderLeft:'0px'},'actions column must use the native ghost icon button');
        assert.deepEqual(await actionButton.locator('svg').first().evaluate(e=>{const s=getComputedStyle(e);return {width:s.width,height:s.height}}),{width:'16px',height:'16px'},'actions ellipsis icon must be 16px');
        const publicationStatus=actionRow.locator('[data-xse-publication-status="true"]');
        assert.deepEqual(await publicationStatus.evaluate(e=>{const s=getComputedStyle(e);return {position:s.position,width:s.width,height:s.height,overflow:s.overflow}}),{position:'absolute',width:'1px',height:'1px',overflow:'hidden'},'publication status is accessible text, not a second visible row');
        if(process.env.XSE_UI_SCREENSHOT_DIR){
            fs.mkdirSync(process.env.XSE_UI_SCREENSHOT_DIR,{recursive:true});
            await page.setViewportSize({width:2200,height:1000});
            await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'rc2-node-table-initial.png'),animations:'disabled',style:'[data-sonner-toaster]{display:none!important}'});
            await page.setViewportSize({width:1440,height:1000});
        }
        await resourceTrigger.hover();
        // Native Tooltip also mirrors its children under role=tooltip for assistive technology.
        // Assert the unique visual card, not the visually-hidden accessibility copy.
        const resourceCard=page.locator('[data-xse-resource-card="true"]:not([role="tooltip"] *):visible');
        const leaveResource=async()=>{
            const target=await nodeHost.getByRole('button',{name:'刷新',exact:true}).boundingBox();
            assert.ok(target);
            // Radix's hoverable-content grace area installs a pointer-move
            // listener after leaving the dot. Use a real path, not teleporting.
            await page.mouse.move(target.x+target.width/2,target.y+target.height/2,{steps:10});
            await resourceCard.waitFor({state:'hidden'});
        };
        await resourceCard.waitFor({state:'visible'});
        assert.equal(await resourceCard.count(),1,'exactly one visual resource card must be rendered');
        await resourceCard.getByText('23%',{exact:true}).waitFor();
        await resourceCard.getByText('10%',{exact:true}).waitFor();
        await resourceCard.getByText('20%',{exact:true}).waitFor();
        await resourceCard.getByText('连接数：2',{exact:true}).waitFor();
        await resourceCard.getByText('Snell v6',{exact:true}).waitFor();
        await resourceCard.getByText('无混淆',{exact:true}).waitFor();
        await resourceCard.getByText('已上报运行状态',{exact:true}).waitFor();
        assert.equal(resourceReads(),readsBeforeHover+1,'monitor status is loaded only on hover');
        await leaveResource();
        await resourceTrigger.hover();
        await resourceCard.getByText('23%',{exact:true}).waitFor();
        assert.equal(await resourceCard.count(),1,'repeat hover must render exactly one visual resource card');
        assert.equal(resourceReads(),readsBeforeHover+1,'repeat hover shares the short-lived Machine cache');
        await leaveResource();
        await nodeHost.getByRole('row').filter({hasText:'historical-draft'}).getByRole('button',{name:'节点资源状态',exact:true}).hover();
        await resourceCard.getByText('Snell v5',{exact:true}).waitFor();
        await resourceCard.getByText('运行状态未知',{exact:true}).waitFor();
        await resourceCard.getByText('历史独立节点，无托管服务器资源',{exact:true}).waitFor();
        assert.equal(resourceReads(),readsBeforeHover+1,'historical node tooltip must not fetch a fabricated Machine');
        await leaveResource();
        const openNodeMenu=async row=>{await row.getByRole('button',{name:'节点操作',exact:true}).click();return page.getByRole('menu')};
        const chooseNodeAction=async(row,name)=>{const menu=await openNodeMenu(row),item=menu.getByRole('menuitem',{name,exact:true});assert.equal(await item.locator('svg').count(),1,'node action '+name+' must have an icon');await item.click()};
        assert.equal(await actionRow.locator('[data-xse-node-actions]').count(),1);
        assert.equal(await actionRow.getByRole('button',{name:'详情',exact:true}).count(),0);
        await actionRow.getByRole('button',{name:'节点操作',exact:true}).focus();
        await page.keyboard.press('Enter');
        const enabledMenu=page.getByRole('menu');
        await enabledMenu.getByRole('menuitem',{name:'停止',exact:true}).waitFor();
        assert.deepEqual(await enabledMenu.getByRole('menuitem').allTextContents(),['编辑','复制','重置流量','删除','详情','UDP 中继面板未开放 UDP 中继能力','停止']);
        for(const item of await enabledMenu.getByRole('menuitem').all()){
            assert.equal(await item.locator('svg').count(),1,'every node menu action must have a native icon');
            assert.deepEqual(await item.locator('svg').evaluate(e=>{const s=getComputedStyle(e);return {width:s.width,height:s.height,margin:s.marginRight}}),{width:'16px',height:'16px',margin:'8px'});
        }
        if(process.env.XSE_UI_SCREENSHOT_DIR)await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'rc2-node-actions-menu.png'),animations:'disabled',style:'[data-sonner-toaster]{display:none!important}'});
        await page.keyboard.press('Escape');
        await enabledMenu.waitFor({state:'hidden'});
        const beforeCancel=actionWrites.length;
        await chooseNodeAction(actionRow,'停止');
        await page.getByRole('button',{name:'取消',exact:true}).click();
        assert.equal(actionWrites.length,beforeCancel,'cancelled action must not write');
        const visibility=actionRow.getByRole('switch',{name:'订阅显隐',exact:true});
        assert.equal(await visibility.getAttribute('aria-checked'),'true');
        assert.equal(await visibility.evaluate(e=>getComputedStyle(e).backgroundColor),'rgb(139, 92, 246)');
        assert.equal(await nodeHost.getByRole('row').filter({hasText:'historical-draft'}).getByRole('switch',{name:'订阅显隐'}).isDisabled(),true);
        await visibility.click();
        await page.getByRole('button',{name:'确认取消发布',exact:true}).click();
        await waitPublicationStatus('sg-snell-02','未发布');
        assert.equal(await visibility.getAttribute('aria-checked'),'false');
        assert.equal(await visibility.isDisabled(),true,'latest revision is not ready');
        const node53=nodes.find(n=>n.node_id===53);
        node53.network_ready=true;
        await nodeHost.getByRole('button',{name:'刷新',exact:true}).click();
        await page.waitForFunction(()=>!document.querySelector('[data-xse-publication-switch]').disabled);
        rejectPublication=true;
        await visibility.click();await page.getByRole('button',{name:'确认发布',exact:true}).click();
        await page.getByText(/状态或版本冲突/).last().waitFor();
        await waitPublicationStatus('sg-snell-02','未发布');
        assert.equal(await visibility.getAttribute('aria-checked'),'false','rejected publication must not optimistically show');
        rejectPublication=false;
        await visibility.click();await page.getByRole('button',{name:'确认发布',exact:true}).click();
        await waitPublicationStatus('sg-snell-02','待就绪');
        assert.equal(await visibility.getAttribute('aria-checked'),'true');
        assert.equal(node53.published,false,'intent is not applied readiness');
        assert.deepEqual(actionWrites.filter(x=>x.p===admin+'/snell/product/publication').map(x=>x.body.action),['unpublish','publish','publish']);
        node53.network_ready=true;node53.published=true;
        await nodeHost.getByRole('button',{name:'刷新',exact:true}).click();
        await waitPublicationStatus('sg-snell-02','已发布');
        assert.equal(writes.some(x=>x.p.includes('/server/manage')&&x.body?.id===53),false);
        await chooseNodeAction(actionRow,'详情');
        await page.getByRole('dialog').getByText('节点 ID',{exact:true}).waitFor();
        assert.equal(await page.getByRole('dialog').getByText('凭证',{exact:true}).count(),0);
        await page.getByRole('dialog').getByRole('button',{name:'关闭',exact:true}).click();
        await chooseNodeAction(actionRow,'编辑');
        const meta=page.locator('[data-xse-native-node-dialog="true"]');
        await meta.locator('[data-xse-snell-protocol-fields]').waitFor();
        assert.equal(await meta.locator('[name="host"]').isDisabled(),true);
        const usedTls=meta.locator('[data-xse-shadow-switch]');
        assert.equal(await usedTls.isEnabled(),true,'used V6 can prepare transport maintenance');
        await usedTls.click();
        await meta.getByText('远端 TLS 握手端口',{exact:true}).waitFor();
        for(const [name,value] of [['handshake_port','443'],['sni','tls.example.com']]){
            const input=meta.locator('[name="'+name+'"]');
            assert.equal(await input.inputValue(),value);
            assert.equal(await input.isEditable(),false);
        }
        await usedTls.click();
        await meta.locator('[name="name"]').fill('sg-snell-renamed');
        await meta.locator('[data-xse-node-submit]').click();
        await nodeHost.getByText('sg-snell-renamed',{exact:true}).waitFor();
        assert.equal(actionWrites.some(x=>x.p===admin+'/snell/product/metadata'&&x.body.node_id===53),true);
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'sg-snell-renamed'}),'复制');
        const copy=page.getByRole('dialog',{name:'复制 Snell 节点'});
        await copy.getByRole('combobox').click();
        await page.getByRole('option',{name:/SG Snell/}).click();
        await copy.locator('[name="name"]').fill('sg-snell-copy');
        await copy.locator('[name="host"]').fill('copy.example.invalid');
        await copy.locator('[name="port"]').fill('43314');
        await copy.getByRole('button',{name:'创建草稿',exact:true}).click();
        await nodeHost.getByText('sg-snell-copy',{exact:true}).waitFor();
        const copyWrite=actionWrites.find(x=>x.p===admin+'/snell/product/copy');
        assert.equal(copyWrite.body.relocate_draft,false);assert.equal(Object.hasOwn(copyWrite.body,'password'),false);assert.equal(nodes.find(n=>n.node_id===202).state,'draft');
        const copiedRow=nodeHost.getByRole('row').filter({hasText:'sg-snell-copy'});
        await chooseNodeAction(copiedRow,'编辑');
        const copiedEditor=page.locator('[data-xse-native-node-dialog="true"]');
        await copiedEditor.locator('[data-xse-snell-protocol-fields="true"]').waitFor({state:'visible'});
        assert.equal(await copiedEditor.locator('[data-xse-shadow-switch]').isEnabled(),true,'eligible draft can edit transport');
        await copiedEditor.locator('[name="name"]').fill('sg-snell-copy-edited');
        await copiedEditor.locator('[data-xse-node-submit="true"]').click();
        await nodeHost.getByText('sg-snell-copy-edited',{exact:true}).waitFor();
        const editWrite=nodeWrites.find(x=>x.p===admin+'/snell/product/edit'&&x.body.node_id===202);
        assert.deepEqual(editWrite.body,{scope_id:3,node_id:202,revision:1,name:'sg-snell-copy-edited',rate:'1.00',group_ids:[3],version:6,mode:'default',code:null,tags:[],transfer_enable:'0',rate_time_enable:false,rate_time_ranges:[],udp_relay:false,host:'copy.example.invalid',port:43314});
        assert.equal(writes.some(x=>x.p===admin+'/server/manage/save'&&x.body?.id===202),false);
        const originalRevision=nodes.find(n=>n.node_id===53).revision;
        const writesBeforeReset=actionWrites.length;
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'sg-snell-renamed'}),'重置流量');
        assert.equal(actionWrites.length,writesBeforeReset,'reset requires confirmation before mutation');
        await page.getByRole('button',{name:'确认重置流量',exact:true}).click();
        await page.getByText(/本期流量已重置/).waitFor();
        assert.equal(nodes.find(n=>n.node_id===53).usage_reset_sequence,1);assert.equal(nodes.find(n=>n.node_id===53).traffic_upload,'100');assert.equal(nodes.find(n=>n.node_id===53).revision,originalRevision);
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'sg-snell-renamed'}),'停止');
        await page.getByRole('button',{name:'确认停止',exact:true}).click();
        await page.getByText('Snell 节点已停止').last().waitFor();
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'sg-snell-renamed'}),'启用');
        await page.getByRole('button',{name:'确认启用',exact:true}).click();
        await page.getByText('Snell 节点已启用').waitFor();
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'sg-snell-renamed'}),'停止');
        await page.getByRole('button',{name:'确认停止',exact:true}).click();
        await page.getByText('Snell 节点已停止').last().waitFor();
        const writesBeforeRetire=actionWrites.length;
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'sg-snell-renamed'}),'删除');
        assert.equal(actionWrites.length,writesBeforeRetire,'retirement requires confirmation and never chains stop');
        await page.getByRole('button',{name:'确认删除',exact:true}).click();
        await page.getByText('Snell 节点已删除，账单与历史记录已保留').waitFor();
        assert.equal(nodes.find(n=>n.node_id===53).state,'retired');
        assert.equal(writes.some(x=>x.p.includes('/server/manage')&&x.body?.id===53),false);
        await nodeHost.getByRole('button',{name:'状态',exact:true}).click();
        await page.getByRole('option').filter({hasText:'已删除'}).click();
        await page.keyboard.press('Escape');
        await nodeHost.getByText('sg-snell-renamed',{exact:true}).waitFor();
        await nodeHost.getByRole('button',{name:'清除筛选',exact:true}).click();
        await nodeHost.getByText('sg-snell-renamed',{exact:true}).waitFor({state:'hidden'});
        const historical=nodeHost.getByRole('row').filter({hasText:'historical-draft'});
        assert.equal(await nodeHost.getByText('sg-snell-renamed',{exact:true}).count(),0,'delete removes row from default view');
        assert.equal(await nodeHost.getByText('historical-retired',{exact:true}).count(),0);
        for(const row of [historical]){
            const menu=await openNodeMenu(row);
            assert.equal(await menu.getByRole('menuitem').filter({hasText:'编辑'}).getAttribute('aria-disabled'),'true');
            assert.equal(await menu.getByRole('menuitem').filter({hasText:'复制'}).getAttribute('aria-disabled'),'true');
            await page.keyboard.press('Escape');await menu.waitFor({state:'hidden'});
        }
        const nativeNodeReadsBeforeFailedRefresh=calls.filter(c=>c.p===admin+'/server/manage/getNodes').length;
        rejectNodeInventory=true;
        await nodeHost.getByRole('button',{name:'刷新',exact:true}).click();
        await nodeHost.getByRole('alert').getByText(/数据不可确认/).waitFor();
        assert.equal(calls.filter(c=>c.p===admin+'/server/manage/getNodes').length,nativeNodeReadsBeforeFailedRefresh,'failed Snell refresh must not read native inventory');
        rejectNodeInventory=false;
        await nodeHost.getByRole('button',{name:'重试',exact:true}).click();
        await nodeHost.getByRole('alert').waitFor({state:'detached'});
        await page.locator('[data-xse-tab="monitor"]').click();
        await page.locator('#xse-product-monitor-rows').getByText('已上报运行').waitFor();
        const quality=page.locator('#xse-product-quality');
        const refreshQuality=()=>page.locator('[data-xse-panel="monitor"] [data-xse-refresh]').click();
        assert.equal(await quality.locator('article').count(),0,'ordinary Snell must not show Shadow-TLS data');
        const monitored={...nodes[0],node_id:303,state:'enabled',runtime:structuredClone(nodes[0].runtime)};
        nodes.push(monitored);
        monitored.shadowtls={enabled:true,generation:2};
        const outer={active:1,pending:1,accepted_total:6,handshake_completed_total:3,handshake_failed_total:1,
            handshake_canceled_total:1,admission_rejected_total:1,quality:{handshake_us_total:380100,
            outer_timeout:1,outer_disconnect:0,outer_unverified:0,inner_timeout:0,inner_disconnect:1,inner_rejected:0,
            tcp_sampled:5,tcp_retransmitted:1}};
        const obs=monitored.runtime.metrics.applied_transport={mode:'shadowtls-v3',generation:2,outer};
        await refreshQuality();
        await quality.getByText('75.0%',{exact:true}).waitFor();
        await quality.getByText('126.7 ms',{exact:true}).waitFor();
        await quality.getByText('20.0%',{exact:true}).waitFor();
        await quality.getByText(/外层验证失败 · 超时 1/).waitFor();
        await quality.getByText(/Snell 认证前失败 · 超时 0 · 断开 1/).waitFor();
        delete outer.quality;
        await refreshQuality();
        await quality.getByText('当前节点仅上报基础握手计数').waitFor();
        assert.equal(await quality.getByText('暂无数据',{exact:true}).count(),2);
        obs.generation=1;
        await refreshQuality();
        await quality.getByText('等待当前配置的运行采样').waitFor();
        assert.equal(await quality.locator('dd').count(),0,'mismatched generations must hide rates');
        assert.equal(nodes.pop(),monitored);
        await refreshQuality();
        await quality.locator('article').waitFor({state:'detached'});
        await page.locator('[data-xse-tab="billing"]').click();
        const billing=page.locator('#xse2-panel-billing'),monthly=page.locator('#xse-product-monthly');
        await billing.getByText('579 B',{exact:true}).first().waitFor({timeout:6000});
        await monthly.locator('[name="node_id"]').selectOption('53');
        await monthly.locator('[name="account"]').fill('demo@fixture.test');
        await monthly.locator('button[type=submit]').click();
        await page.locator('#xse-product-monthly-result').getByText(/UID 42/).waitFor({timeout:6000});
        const capacityText=await page.locator('#xse-product-capacity').innerText();
        assert.match(capacityText,/测试服务器.*紧急/s);
        assert.ok(capacityText.includes('应急暂存 128 / 2000'));
        assert.ok((await page.locator('#xse-product-capacity-jobs').innerText()).includes('暂存转归档 128'));
        assert.match(capacityText,/容量样例.*保护.*持续归档.*动态保留 5 分钟.*无可归档.*1200.*9000.*50000/s);
        assert.match(await page.locator('#xse-product-capacity-jobs').innerText(),/容量样例.*已归档.*即时安全归档.*2000.*50500.*48500/s);
        const trafficRow=page.locator('#xse-product-traffic-rows');
        assert.match(await trafficRow.innerText(),/sg-snell-renamed #53.*123 B.*456 B.*1\.13 KB.*2\.00×.*仅统计/s);
        assert.ok(calls.some(c=>c.query.includes('node_id=53')&&c.query.includes('dashboard=1')));
        assert.match(await page.locator('#xse-product-monthly-result').innerText(),/全协议.*2 KB/);
        for(const [uid,label] of [['43','证据不足'],['44','有差异']]){
            await monthly.locator('[name="account"]').fill(uid);
            await monthly.locator('button[type=submit]').click();
            await page.locator('#xse-product-totals').getByText(label,{exact:true}).waitFor({timeout:6000});
            if(uid==='43')assert.ok(!(await trafficRow.innerText()).includes('579 B'));
        }
        await monthly.locator('button[type=reset]').click();
        await trafficRow.getByText('一致').waitFor({timeout:6000});
        await billing.getByText('90.00% · 紧急',{exact:true}).waitFor();
        await billing.locator('summary').click();
        assert.match(await page.locator('#xse-product-audit-rows').innerText(),/2026-12-01.*一致/s);
        console.log('PASS Snell dashboard, scoped user, rate, native daily check');
        await page.locator('#xse-product-pending [name="scope_id"]').selectOption('3');
        await page.locator('#xse-product-pending button[type=submit]').click();
        await page.locator('#xse-product-pending-rows').getByText('此查询未返回待审核记录').waitFor();
        await page.locator('[data-xse-tab="maintenance"]').click();
        await page.locator('#xse-product-maintenance [name="machine_id"]').selectOption('14');
        await page.locator('#xse-product-maintenance button[type=submit]').click();
        await page.locator('#xse-product-maintenance-result').getByText('无待处理维护').waitFor();
        const versionResult=page.locator('#xse-product-maintenance-result');
        await versionResult.getByText('与批准安装版本一致',{exact:true}).waitFor();
        buildMode='different';
        await page.locator('#xse-product-maintenance button[type=submit]').click();
        await versionResult.getByText('与批准版本不同 · Node SHA',{exact:true}).waitFor();
        buildMode='unknown';
        await page.locator('#xse-product-maintenance button[type=submit]').click();
        await versionResult.getByText('未知 · 等待节点上报',{exact:true}).waitFor();
        buildMode='match';
        console.log('PASS approved versus actual build match, field difference and missing report');

        await page.locator('a[href="#/server/machine"]').click();
        await page.locator('#xse-product-dialog').waitFor({state:'hidden'});
        assert.equal(await page.locator('body > #xse-product-dialog').count(),1,'retained extension shell must survive route unmount');
        associatedFixture={...nodes[0],node_id:304,name:'snell-associated-ci',state:'enabled',revision:7,version:6,obfs:'',shadowtls:{enabled:true}};
        nodes.push(associatedFixture);associatedMode='mixed';
        await page.goto(origin+'/admin#/server/machine?machine_id=14');
        await page.locator('.xse2-card').getByText('承载 Snell 节点').waitFor({timeout:30000});
        // Associated-node regression: a mixed machine must keep native and Snell
        // rows in one table, while Snell actions retain their scoped revision.
        const associated=page.locator('[data-xse-associated]');
        await associated.waitFor({state:'visible',timeout:15000});
        await associated.locator('[data-xse-kernel="141"]').getByText('sing-box',{exact:true}).waitFor({timeout:8000});
        assert.equal(await associated.locator('[data-xse-associated-snell] [data-xse-kernel]').count(),0);
        const associatedSnell=associated.locator('tr[data-xse-associated-snell]');
        const associatedSwitch=associatedSnell.getByRole('switch',{name:'启用 Snell 节点 snell-associated-ci',exact:true});
        const reloadDetail=()=>page.locator('.xse2-card').getByRole('button',{name:'刷新',exact:true}).click();
        await associated.getByText('2 个已激活',{exact:true}).waitFor();
        await associated.getByText('2 个节点',{exact:true}).waitFor();
        assert.equal(await associated.locator('tbody tr').count(),2);
        assert.equal(await associated.getByText('hysteria',{exact:true}).count(),1);
        assert.equal(await associatedSnell.getByText('STLS v3',{exact:true}).count(),1);
        assert.equal(await associated.getByRole('button',{name:'取消关联 Snell 节点 snell-associated-ci',exact:true}).count(),1);
        const associatedMenu=associated.getByRole('button',{name:'前往节点管理',exact:true});
        await associatedMenu.click();
        await page.getByRole('menuitem',{name:'原生节点管理',exact:true}).waitFor();
        await page.getByRole('menuitem',{name:'Snell 节点管理',exact:true}).waitFor();
        await page.keyboard.press('Escape');
        await page.setViewportSize({width:390,height:844});
        assert.ok(await associated.evaluate(el=>el.scrollWidth<=el.clientWidth+1),'associated table scrolls within the card');
        await page.setViewportSize({width:1440,height:1000});
        const beforeSwitch=calls.length;
        await associatedSwitch.click();
        await page.getByRole('button',{name:'确认停止',exact:true}).click();
        await associatedSnell.locator('[role=switch][aria-checked=false]').waitFor();
        await associated.getByText('1 个已激活',{exact:true}).waitFor();
        assert.deepEqual(actionWrites.at(-1).body,{scope_id:3,node_id:304,revision:7,action:'stop'});
        assert.deepEqual(calls.slice(beforeSwitch).filter(c=>c.method==='POST').map(c=>c.p),[admin+'/snell/product/state']);
        const detachButton=()=>associatedSnell.getByRole('button',{name:'取消关联 Snell 节点 snell-associated-ci',exact:true});
        const beforeDetach=actionWrites.length;
        await detachButton().click();await page.getByRole('button',{name:'取消',exact:true}).click();
        assert.equal(actionWrites.length,beforeDetach,'cancel detach must not write');
        await detachButton().click();
        await page.getByRole('button',{name:'确认取消关联',exact:true}).click();
        await associatedSnell.getByText(/正在取消关联/).waitFor();
        assert.equal(await associatedSwitch.isDisabled(),true,'draining node cannot enable');
        assert.equal(await detachButton().isDisabled(),true,'duplicate detach disabled');
        assert.equal(await associated.locator('tbody tr').count(),2,'waiting proof retains association');
        await reloadDetail();await associatedSnell.getByText(/正在取消关联/).waitFor();
        associatedFixture.association_state='detached';associatedFixture.revision++;
        await reloadDetail();await associatedSnell.waitFor({state:'detached'});
        await associated.getByText('1 个节点',{exact:true}).waitFor();
        assert.equal(calls.some(x=>x.p.includes('/server/manage')&&x.body?.id===304),false);
        associatedFixture.association_state='attached';await reloadDetail();
        await associatedSnell.waitFor();
        console.log('PASS Snell unlink cancel, confirm, persistent pending, disabled activation and completed removal');
        associatedMode='error';await reloadDetail();
        await associated.getByText(/Snell 节点读取失败/).waitFor();
        assert.equal(await associatedSnell.count(),0);
        await associated.getByText('hysteria',{exact:true}).waitFor();
        associatedMode='native';await reloadDetail();
        await associated.getByRole('status').waitFor({state:'detached'});
        assert.equal(await associated.locator('tbody tr').count(),1);
        associatedMode='snell';await page.reload();
        await associatedSnell.locator('[role=switch][aria-checked=false]').waitFor();
        await associated.getByText('0 个已激活',{exact:true}).waitFor();
        assert.equal(await associated.locator('tbody tr').count(),1);
        await associatedMenu.click();
        await page.waitForURL(/\/server\/snell\?tab=nodes&machine=14/);
        await page.goto(origin+'/admin#/server/machine?machine_id=14');
        await associatedSnell.locator('[role=switch][aria-checked=false]').waitFor();
        assert.equal(nodes.pop(),associatedFixture);associatedMode='';
        console.log('PASS mixed, native-only, Snell-only, scoped stop and partial inventory recovery');
        const install=page.locator('[data-xse-snell-install]');
        await install.getByText('安装 xboard-node-snell').waitFor();
        assert.match(await page.locator('.xse2-card').innerText(),/xboard-node 心跳\s*从未上报.*xboard-node-snell 心跳\s*在线/s);
        await page.getByText(/负载与趋势来自 xboard-node-snell/).waitFor();
        const componentText=await page.locator('.xse2-card').innerText();
        assert.match(componentText,/通讯方式\s*WSS 长连接 \+ HTTPS 定时轮询/s);
        assert.match(componentText,/WSS 连接状态\s*WSS 已连接（实时通知 \+ HTTPS 校验）/s);
        assert.match(componentText,/WSS 已连接节点\s*1 \/ 1/s);
        assert.match(componentText,/WSS 最近活动\s*[^—]/s);
        assert.match(componentText,/HTTPS 最近心跳\s*[^—]/s);
        assert.match(componentText,/HTTPS 配置轮询间隔\s*15 秒/s);
        assert.match(componentText,/HTTPS 运行上报间隔\s*60 秒/s);
        assert.ok(calls.some(c=>c.p.endsWith('/machine/history')&&c.query.includes('range_hours=6')));
        assert.ok(!calls.some(c=>c.p.endsWith('/machine/credential')));
        const revealButton=install.getByRole('button',{name:'查看 Snell Token',exact:true});
        await revealButton.click();
        await install.getByText('复制 Snell Token').click();
        assert.equal(await page.evaluate(()=>window.syntheticCopy),syntheticSnellToken);
        await install.getByText('复制 Snell 安装命令').click();
        const copied=await page.evaluate(()=>window.syntheticCopy);
        assert.ok(copied.includes(syntheticSnellToken)&&copied.includes('install-snell')&&copied.includes('--scope-id 3 --machine-id 14'));
        assert.equal(await page.evaluate(t=>JSON.stringify([localStorage,sessionStorage]).includes(t),syntheticSnellToken),false);
        await install.getByText('隐藏 Snell Token').click();
        assert.equal((await install.innerText()).includes(syntheticSnellToken),false);
        await revealButton.click();
        await install.getByText('复制 Snell 安装命令').waitFor();
        await page.evaluate(()=>window.dispatchEvent(new Event('pagehide')));
        await revealButton.waitFor();
        assert.equal((await install.innerText()).includes(syntheticSnellToken),false);
        credentialMode='different';
        await revealButton.click();
        await install.getByRole('alert').waitFor();
        assert.equal((await install.innerText()).includes(syntheticSnellToken),false);
        credentialMode='delayed';
        const queued=page.waitForRequest(req=>req.url().endsWith('/machine/credential'));
        await revealButton.click();await queued;
        await install.getByText('取消读取').click();
        releaseCredential();await revealButton.waitFor();
        assert.equal((await install.innerText()).includes(syntheticSnellToken),false);
        credentialMode='valid';
        await page.setViewportSize({width:390,height:844});
        await revealButton.click();
        await install.getByText('复制 Snell 安装命令').waitFor();
        assert.ok(await install.evaluate(e=>e.scrollWidth<=e.clientWidth+1),'mobile credential must wrap within the card');
        await page.setViewportSize({width:1440,height:1000});
        await page.locator('.xse2-card').getByRole('button',{name:'Snell 节点管理'}).click();
        await page.waitForURL(/\/server\/snell\?tab=nodes&machine=14/);
        assert.equal(await install.count(),0);
        await page.locator('#xse-product-content').waitFor({state:'visible'});
        assert.match(page.url(),/\/server\/snell\?tab=nodes&machine=14/);
        assert.match(await page.locator('#xse-product-context-note').innerText(),/节点列表已按此服务器筛选.*服务器列表仍展示全部已启用 Snell 的服务器/s);
        assert.equal(await page.locator('#xse-product-context-note').getByText(/列表仍展示全部资源/).count(),0);
        await nodeHost.getByText('sg-snell-copy-edited',{exact:true}).waitFor();
        assert.equal(await nodeHost.getByRole('row').filter({hasText:'sg-snell-copy-edited'}).count(),1);
        await nodeHost.getByRole('button',{name:'添加 Snell 节点',exact:true}).click();
        nodeForm=page.locator('[data-xse-native-node-dialog="true"]');
        await nodeForm.locator('[data-xse-snell-protocol-fields="true"]').waitFor({state:'visible'});
        await nodeForm.locator('[data-xse-node-machine-select="true"]').waitFor();
        assert.match(await nodeForm.locator('[data-xse-node-machine-select="true"]').innerText(),/SG-server-01/);
        await page.keyboard.press('Escape');
        await nodeForm.waitFor({state:'hidden'});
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
        assert.equal(desktop.padding,'0px');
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
        assert.equal(mobile.padding,'0px');
        assert.equal(mobile.tabsOverflow,'auto');
        assert.equal(mobile.hiddenDisplay,'none');
        assert.notEqual(mobile.background,desktop.background,'native dark theme must change the extension background');
        assert.equal(await page.locator('[data-xse-tab="nodes"]').getAttribute('aria-selected'),'true');
        assert.equal(await page.locator('#xse-product-install-command').inputValue(),'');
        if(process.env.XSE_UI_SCREENSHOT_DIR){
            fs.mkdirSync(process.env.XSE_UI_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'rc2-dark-mobile.png')});
        }
        await page.goto(origin+'/admin#/config/system/server');
        const watch=page.getByRole('switch',{name:'Snell WSS 实时通知'});
        await page.getByText('已关闭，节点使用 HTTPS 轮询',{exact:true}).waitFor({timeout:8000});
        const native=page.getByRole('switch').filter({hasNotText:/Snell/}).first();
        assert.notEqual(await native.getAttribute('id'),'xse-watch-switch');
        const beforeWatch=writes.length;
        await watch.click();
        await page.getByText('已开启，等待节点连接',{exact:true}).waitFor({timeout:5000});
        assert.equal(await native.getAttribute('aria-checked'),'false');
        await page.reload();
        await page.getByText('已开启，等待节点连接',{exact:true}).waitFor({timeout:5000});
        assert.equal(await watch.isChecked(),true);
        await watch.click();
        await page.getByText('已关闭，节点使用 HTTPS 轮询',{exact:true}).waitFor({timeout:5000});
        workerReady=false;await page.reload();
        await page.getByText('Watch 服务未就绪，节点使用 HTTPS 轮询',{exact:true}).waitFor({timeout:5000});
        assert.equal(await watch.isDisabled(),true);
        assert.deepEqual(writes.slice(beforeWatch).map(w=>w.p),Array(2).fill(admin+'/snell/product/watch'));
        console.log('PASS isolated Snell WSS toggle, persistence and unavailable worker');
        await page.goto(origin+'/admin#/config/system/subscribe');
        const labels=page.getByRole('switch',{name:'Snell 订阅节点标识'});
        const labelStatus=page.locator('#xse-subscription-labels-status').locator('..');
        await labelStatus.getByText('关闭',{exact:true}).waitFor({timeout:8000});
        const help=page.locator('#xse-subscription-labels-help');
        assert.ok((await help.innerText()).includes('奥地利①⁶ˢ'));
        assert.ok((await help.innerText()).includes('奥地利⑫⁴ᴴ'));
        for(const width of [1440,390]){
            await page.setViewportSize({width,height:900});
            await page.waitForFunction(desktop=>{
                const w=document.getElementById('xse-subscription-labels-help')?.clientWidth;
                return desktop?w>600:w>=300&&w<=390;
            },width>600);
            const [box,description]=await page.evaluate(()=>['switch','help'].map(part=>{
                const {x,y,height}=document.getElementById('xse-subscription-labels-'+part).getBoundingClientRect();
                return {x,y,height};
            }));
            assert.ok(box.y>=description.y+description.height&&Math.abs(box.x-description.x)<2,'switch below help at its left edge');
            const lines=await help.evaluate(el=>el.offsetHeight/parseFloat(getComputedStyle(el).lineHeight));
            assert.ok(lines>=2&&lines<=3,'two or three help lines');
        }
        assert.equal(await labels.getAttribute('aria-describedby'),'xse-subscription-labels-help xse-subscription-labels-status');
        assert.equal(await labels.isChecked(),false);
        const nativeSubscribe=page.locator('button[role="switch"]:not(#xse-subscription-labels-switch)');
        assert.ok(await nativeSubscribe.count()>0);
        const nativeSubscribeState=await nativeSubscribe.evaluateAll(items=>items.map(item=>item.getAttribute('aria-checked')));
        const beforeLabels=writes.length;
        labelsDelay=true;
        await labels.click();
        await page.getByText('正在保存…',{exact:true}).waitFor();
        assert.equal(await labels.isDisabled(),true);
        await new Promise(resolve=>{const poll=()=>releaseLabels?resolve():setImmediate(poll);poll()});
        assert.equal(writes.length,beforeLabels+1,'a pending save must issue exactly one request');
        labelsDelay=false;releaseLabels();releaseLabels=null;
        await labelStatus.getByText('精简模式',{exact:true}).waitFor({timeout:5000});
        assert.deepEqual(await nativeSubscribe.evaluateAll(items=>items.map(item=>item.getAttribute('aria-checked'))),nativeSubscribeState);
        await page.reload();
        await labelStatus.getByText('精简模式',{exact:true}).waitFor({timeout:5000});
        assert.equal(await labels.isChecked(),true);
        labelsReject=true;await labels.click();
        await page.getByRole('alert').filter({hasText:'保存未确认，请重新读取。'}).waitFor({timeout:5000});
        assert.equal(await labels.isChecked(),false);
        assert.equal(await labels.isDisabled(),true);
        await page.getByRole('button',{name:'重试',exact:true}).click();
        await labelStatus.getByText('精简模式',{exact:true}).waitFor({timeout:5000});
        labelsReject=false;await labels.click();
        await labelStatus.getByText('关闭',{exact:true}).waitFor({timeout:5000});
        assert.deepEqual(writes.slice(beforeLabels).map(w=>w.p),Array(3).fill(admin+'/snell/product/subscription-labels'));
        assert.deepEqual(writes.slice(beforeLabels).map(w=>w.body),[{enabled:true},{enabled:false},{enabled:false}]);
        assert.deepEqual(await nativeSubscribe.evaluateAll(items=>items.map(item=>item.getAttribute('aria-checked'))),nativeSubscribeState);
        console.log('PASS isolated Snell subscription labels toggle, fail-closed retry and race guard');
        // Check the actual add-node selector with the managed-network gate on.
        v45Enabled=true;
        await page.setViewportSize({width:1440,height:1000});
        await page.goto(origin+'/admin#/server/manage');
        await page.getByRole('button',{name:/add node|新增节点|添加节点/i}).first().click();
        await nodeForm.locator('[data-xse-node-protocol="true"]').click();
        await page.getByRole('option',{name:'Snell',exact:true}).click();
        const versionSelect=nodeForm.locator('[data-xse-snell-version="true"]');
        await versionSelect.click();
        const v4Option=page.getByRole('option',{name:'V4',exact:true});
        await v4Option.waitFor({state:'visible',timeout:8000});
        assert.equal(await v4Option.isEnabled(),true);
        await v4Option.click();
        assert.equal(await versionSelect.innerText(),'V4');
        await nodeForm.getByText('HTTP 混淆',{exact:true}).waitFor({state:'visible',timeout:5000});
        assert.equal(await nodeForm.locator('[data-xse-shadow-switch]').isDisabled(),true);
        await nodeForm.getByText(/Snell V4 不支持 Shadow-TLS v3/).waitFor();
        console.log('PASS enabled Snell V4 selection and HTTP obfs in add-node form');
        const badgeRows=[
            [62,40681,4,'http',false,'HTTP 混淆'],[60,41682,4,'',false,'无混淆'],
            [58,41681,6,'',false,'无混淆'],[66,42681,5,'',true,'STLS v3']
        ];
        const originalNode={...node53,state:'enabled',deleted:false,deleted_at:null,network_mode:true};
        nodes.splice(0,nodes.length,...badgeRows.map(([node_id,port,version,obfs,tls])=>({...originalNode,node_id,port,public_port:String(port),version,obfs,
            name:'测试节点 '+port,shadowtls_available:false,shadowtls:{enabled:tls}})));
        await page.goto(origin+'/admin?transport=1#/server/snell');
        await page.locator('[data-xse-tab="nodes"]').click();
        for(const [,port,version,,,label] of badgeRows){
            const cell=nodeHost.getByRole('row').filter({hasText:'测试节点 '+port}).locator('[data-xse-node-name]');
            await cell.waitFor({timeout:10000});
            assert.equal(await cell.locator('[data-xse-snell-version-label]').innerText(),'Snell v'+version);
            assert.equal(await cell.locator('[data-xse-snell-version-label] + [data-xse-transport-label]').innerText(),label);
            assert.equal(await cell.locator('[data-xse-stls-label]').count(),Number(label==='STLS v3'));
            assert.ok(await cell.evaluate(e=>{
                const bounds=e.closest('td').getBoundingClientRect(),badge=e.lastElementChild.getBoundingClientRect();
                return badge.width>0&&badge.right<=bounds.right&&badge.left>=bounds.left;
            }),'transport label must stay inside the node column');
        }
        if(process.env.XSE_UI_SCREENSHOT_DIR)await nodeHost.screenshot({path:path.join(process.env.XSE_UI_SCREENSHOT_DIR,'snell-transport.png'),animations:'disabled'});
        await chooseNodeAction(nodeHost.getByRole('row').filter({hasText:'测试节点 41681'}),'编辑');
        await meta.getByText(/当前托管网络未开放 Shadow-TLS v3/).waitFor({timeout:6000});
        assert.equal(await meta.locator('[data-xse-shadow-switch]').isDisabled(),true);
        console.log('PASS transport badges, editable draft and used node, disabled capability and V4 guards');
        await verifyRebind(page);
        await verifyForceRetirement(page);
        const writesBeforeRc1=writes.length;
        enabled=false;await page.setViewportSize({width:1440,height:1000});
        await page.goto(origin+'/admin?rc1=1#/server/machine');
        await page.locator('#xse-product-open').waitFor({state:'visible',timeout:30000});
        assert.equal(await page.locator('a[href="#/server/snell"]').count(),0);
        assert.equal(calls.filter(c=>c.method!=='GET').length,writesBeforeRc1);
        assert.equal(writes.length,writesBeforeRc1);
        assert.deepEqual(errors,[]);
        console.log('PASS actual React sidebar, server form, ordinary/Snell node form split, Snell-only list, same-SID capability, credential clearing, tabs, Machine context, dark/mobile and RC1 fallback');
    }catch(e){
        console.error('Synthetic failure state',JSON.stringify({url:page.url(),errors,calls:calls.slice(-20),ui:await page.evaluate(()=>({notice:document.querySelector('#xse-product-notice')?.textContent,open:document.querySelector('#xse-product-dialog')?.open,contentHidden:document.querySelector('#xse-product-content')?.hidden,body:document.body.innerText.slice(-2400)})).catch(()=>null)}));
        throw e;
    }finally{await browser.close();}
}
main().catch(e=>{console.error(e);process.exitCode=1;});
