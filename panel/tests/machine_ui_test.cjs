'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const ui=require('../files/public/snell-extension/machine.js');
const origin='https://cloud-test.ijeko.com';
const installer='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
test('only exact opt-in Machine routes and UAT origin',()=>{
    for(const hash of ['#/server/machine','#/server/machine/','#/server/machine?xse-preview=1'])assert.equal(ui.isPreview(origin,hash),true);
    for(const hash of ['#/server/machine?xse-native=1','#/server/manage','#/server/machine/other',''])assert.equal(ui.isPreview(origin,hash),false);
    assert.equal(ui.isPreview('https://cloud.ijeko.com','#/server/machine'),false);
    assert.equal(ui.basePath('/api/v2/xse-ci-admin'),'/api/v2/xse-ci-admin');
    assert.throws(()=>ui.basePath('//example.invalid/api/v2/a'));
});
test('admin credential is a nonexpired existing session',()=>{
    assert.equal(ui.adminToken({getItem:()=>JSON.stringify({value:'Bearer ci-fake',expire:9000})},1000),'Bearer ci-fake');
    for(const v of [null,'{}','not json',JSON.stringify({value:'Bearer old',expire:999}),JSON.stringify({value:'other'})])
        assert.throws(()=>ui.adminToken({getItem:()=>v},1000));
});
test('native command refuses wrong panel, machine and extra shell syntax',()=>{
    const command="curl -fsSL https://raw.githubusercontent.com/cedar2025/xboard-node/dev/install.sh | sudo bash -s -- --mode machine --panel '"+origin+"' --token '"+"N".repeat(32)+"' --machine-id 7";
    assert.equal(ui.nativeCommand(command,7,origin),command);
    for(const s of [command.replace('cloud-test','cloud'),command+'; echo unsafe',command.replace('--machine-id 7','--machine-id 8')])
        assert.throws(()=>ui.nativeCommand(s,7,origin));
    assert.throws(()=>ui.nativeCommand(command,7,'https://cloud.ijeko.com'));
});
test('Snell command is pinned and independently scoped',()=>{
    const state={installer_url:installer,machine_id:7,scope_id:2,token:'a'.repeat(64)};
    assert.match(ui.snellCommand(state,7,origin),/--scope-id 2 --machine-id 7$/);
    for(const s of [{...state,installer_url:installer.replace('r2.5.3','latest')},{...state,machine_id:8},{...state,token:'bad'},{...state,scope_id:0}])
        assert.throws(()=>ui.snellCommand(s,7,origin));
    assert.throws(()=>ui.snellCommand(state,7,'https://cloud.ijeko.com'));
});
test('merged presentation preserves protocol and IDs without changing dispatcher',()=>{
    const n={id:1,name:'native',type:'vless',host:'native.invalid',port:'443',enabled:true};
    const s={id:2,name:'extension',type:'snell',host:'snell.invalid',port:5443,activated:true};
    const rows=ui.mergeNodes([n],[s]);
    assert.deepEqual(rows.map(r=>[r.id,r.type]),[[1,'vless'],[2,'Snell']]);
    assert.throws(()=>ui.mergeNodes([n],[{...s,id:1}]));
    assert.throws(()=>ui.mergeNodes([s],[]));
});

test('native metrics distinguish missing values from measured zero',()=>{
    const empty=ui.loadMetrics(null);assert.equal(empty.cpu,null);assert.equal(empty.memText,'—');
    const load=ui.loadMetrics({cpu:0,mem:{used:256*1024**2,total:1024**3},disk:{used:3*1024**3,total:12*1024**3},net:{in_speed:1024,out_speed:2048},updated_at:100});
    assert.equal(load.cpu,0);assert.equal(load.mem,25);assert.equal(load.disk,25);assert.equal(load.netText,'↓1.00 KB/s  ↑2.00 KB/s');
    assert.equal(ui.loadMetrics({mem:{used:0,total:0}}).mem,null);
});
test('history ordered and bounded with missing samples preserved',()=>{
    const rows=ui.historySeries([{recorded_at:9000,cpu:2,mem_total:0,mem_used:0},{recorded_at:9500,cpu:null},{recorded_at:100,cpu:9}],1,10000);
    assert.equal(rows.length,2);assert.equal(rows[0].mem,null);assert.equal(rows[1].cpu,null);assert.throws(()=>ui.historySeries([],48,10000));
});

test('one physical Machine with two runtimes is counted once; native-offline Snell-online remains online',()=>{
    const now=10000,m={id:7,name:'fixture',is_active:true,last_seen_at:9000,servers_count:1,load_status:{cpu:90,updated_at:9000}};
    const s={machine_id:7,scope_id:17,admission_available:true,snell_enabled:true,snell_runtime_status:'online',snell_last_seen_at:9990,snell_nodes_count:2};
    const view=ui.machineView(m,s,now);
    assert.equal(view.state,'online');assert.equal(view.nativeOnline,false);assert.equal(view.snellOnline,true);assert.equal(view.count,3);assert.equal(view.high,false);
    assert.deepEqual(ui.summary([view]),{total:1,online:1,offline:0,high:0,nodes:3});
    assert.equal(ui.machineView({...m,last_seen_at:9995,load_status:{cpu:80,updated_at:9995}},s,now).high,true);
    assert.equal(ui.machineView({...m,is_active:false},s,now).state,'disabled');
    assert.equal(ui.machineView({...m,last_seen_at:0},{...s,snell_last_seen_at:0,admission_available:false,snell_runtime_status:'never_seen'},now).state,'never');
    assert.equal(ui.filterMachines([view],{nodes:'snell',search:'fixture'}).length,1);
    assert.equal(ui.filterMachines([view],{state:'offline'}).length,0);
    assert.equal(ui.relative(100,100+3*86400),'3d');
    assert.throws(()=>ui.machineView(m,{...s,machine_id:8},now));
});

test('Snell history preserves measured zero, missing CPU, generation and server-clock range',()=>{
    const data={machine_id:7,range_hours:1,server_now:10000,resolution_seconds:60,retention_hours:24,samples:[
        {recorded_at:9000,runtime_generation:1,report_interval:60,cpu_basis_points:null,component_cpu_basis_points:0,component_rss_bytes:1048576},
        {recorded_at:9500,runtime_generation:2,report_interval:60,cpu_basis_points:0,component_cpu_basis_points:125,component_rss_bytes:0},
        {recorded_at:10001,runtime_generation:2,cpu_basis_points:12}]};
    const p=ui.snellHistorySeries(data,7,1);
    assert.equal(p.length,2);assert.equal(p[0].cpu,null);assert.equal(p[0].component,0);
    assert.equal(p[0].rss,1);assert.equal(p[1].cpu,0);assert.equal(p[1].generation,2);assert.equal(p[1].rss,0);
    assert.throws(()=>ui.snellHistorySeries(data,8,1));
});

test('Snell fallback respects negotiated sampling cadence rather than native 120s',()=>{
    const now=10000,m={id:7,is_active:true,last_seen_at:9000,servers_count:0,load_status:{cpu:1,updated_at:9000}};
    const state={machine_id:7,scope_id:17,admission_available:true,snell_runtime_status:'online',snell_last_seen_at:9999,snell_nodes_count:1};
    const load={cpu_basis_points:9000,observed_at:now-400,report_interval:300,cache_ttl:900};
    assert.equal(ui.machineView(m,{...state,snell_load:load},now).loadSource,'snell');
    assert.equal(ui.machineView(m,{...state,snell_load:load},now).high,true);
    assert.equal(ui.machineView(m,{...state,snell_load:{...load,observed_at:now-901}},now).loadSource,'native');
    assert.equal(ui.machineView(m,{...state,snell_load:{...load,cache_ttl:10000}},now).loadSource,'native');
});
