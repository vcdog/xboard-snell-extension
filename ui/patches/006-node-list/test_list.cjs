'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const nativeList=fs.readFileSync(path.join(__dirname,'native-list.js'),'utf8');
const context=vm.createContext({});
vm.runInContext(fs.readFileSync(path.join(__dirname,'../008-monitor/quality.js'),'utf8'),context);
vm.runInContext(nativeList,context);
test('deployment status uses only the bound Snell heartbeat, including missing and disabled states',()=>{
    const status=context.XseRc2DeploymentStatus;
    for(const value of ['online','offline','never_seen'])
        assert.equal(status({snell_runtime_status:value,machine:{last_seen_at:0}}),value);
    assert.equal(status({machine:{last_seen_at:Date.now()/1000}}),'unknown');
    assert.equal(status({snell_runtime_status:'online'},true),'unknown');
    for(const flags of [{native_machine_active:false},{machine_admission_enabled:false},{snell_runtime_status:'credential_disabled'}])
        assert.equal(status({snell_runtime_status:'online',...flags}),'inactive');
});
const rows=context.XseRc2NodeRows,traffic=context.XseRc2BigTraffic,counts=context.XseRc2NodeCounts,format=context.XseRc2FormatBytes;
context.Q={jsx:(type,props)=>({type,props})};context.nKt='badge';
test('renders safe Snell transport badges for obfs and Shadow-TLS states',()=>{
    const badge=node=>context.XseRc2SnellTransportBadge(node).props;
    assert.equal(badge({version:4,obfs:'http'}).children,'HTTP 混淆');
    assert.equal(badge({version:4,obfs:''}).children,'无混淆');
    assert.equal(badge({version:5,obfs:'http'}).children,'HTTP 混淆');
    assert.equal(badge({version:6,obfs:'',shadowtls_available:true,shadowtls:{enabled:false}}).children,'无混淆');
    assert.equal(badge({version:6,shadowtls:{enabled:true}}).title,'Shadow-TLS v3');
    assert.equal(badge({version:6,shadowtls_available:true}).children,'未知');
    assert.equal(badge({version:6,obfs:'',shadowtls:{enabled:'false'}}).children,'未知');
    assert.equal(badge({version:4,obfs:'',shadowtls:{enabled:true}}).children,'未知');
    assert.equal(badge({version:5,obfs:'',shadowtls:{enabled:true}}).children,'STLS v3');
    assert.equal(badge({version:6,obfs:'',shadowtls:{enabled:true}}).children,'STLS v3');
    assert.equal(badge({version:4,obfs:'http',shadowtls:{enabled:true}}).children,'未知');
    assert.equal(badge({version:6,obfs:'http'}).children,'未知');
    assert.equal(badge({version:7,obfs:'http'}).children,'未知');
    assert.equal(badge({version:5,obfs:'',shadowtls:{enabled:true}})['data-xse-transport-label'],'stls');
});
const base={udp_relay:false,udp_relay_active:false,udp_relay_available:false,node_id:53,scope_id:3,revision:7,name:'managed',native_machine_id:14,host:'example.invalid',port:43311,public_port:'43311',version:6,mode:'default',group_ids:[3],state:'enabled',published:true,publication_enabled:true,traffic_upload:'9007199254740993',traffic_download:'7',usage_baseline_upload:'3',usage_baseline_download:'2',transfer_enable:'9223372036854775807',runtime:{online_users:2}};
test('normalizes managed and historical standalone nodes without numeric traffic loss',()=>{
    const result=rows([base,{...base,node_id:54,native_machine_id:null,state:'retired',published:false,runtime:null}], [{id:3,name:'UAT'}],[{id:14,name:'SG'}]);
    assert.equal(result[0].id,53);assert.equal(result[0].machine.name,'SG');assert.equal(result[0].groups[0].name,'UAT');
    assert.equal(result[0].u,'9007199254740993');assert.equal(result[0].online,2);assert.equal(result[0].show,true);
    assert.equal(result[1].machine_id,null);assert.equal(result[1].online,'—');assert.equal(result[1].show,false);
});
test('derives lifetime, display baseline and summary from exact BigInt strings',()=>{
    const result=rows([base],[],[])[0],t=traffic(result),c=counts([result]);
    assert.equal(t.lifetime,'9007199254741000');assert.equal(t.observed,'9007199254740995');assert.equal(t.conflict,false);
    assert.deepEqual(JSON.parse(JSON.stringify(c)),{total:1,draft:0,enabled:1,stopped:0,retired:0,published:1,observed:1});
    assert.equal(format('1024'),'1 KB');assert.equal(format('1536'),'1.5 KB');
    assert.equal(traffic({...result,usage_baseline_upload:'9999999999999999'}).conflict,true);
});
test('fails closed on duplicate identities, invalid states, protocols and counters',()=>{
    assert.throws(()=>rows([base,base],[],[]),/重复/);
    assert.throws(()=>rows([{...base,state:'unknown'}],[],[]),/状态/);
    assert.throws(()=>rows([{...base,version:5,mode:'unshaped'}],[],[]),/协议/);
    assert.throws(()=>rows([{...base,traffic_upload:'1e3'}],[],[]),/流量/);
    assert.throws(()=>rows([{...base,group_ids:[3,3]}],[],[]),/权限组/);
});

test('keeps the Snell protocol badge in the node-name column',()=>{
    assert.match(nativeList,/data-xse-node-name/);
    assert.match(nativeList,/data-xse-snell-version-label/);
    assert.match(nativeList,/children:"Snell v"\+row\.original\.version/);
    assert.match(nativeList,/XseRc2SnellTransportBadge\(row\.original\)/);
    assert.match(nativeList,/data-xse-transport-label/);
});

test('resource card uses only fresh matching Snell host and node metrics',()=>{
    const now=2000,node={...base,state:'enabled'};
    const r={observed_at:1990,cache_ttl:45,online_users:2,connections:4,metrics:{kernel_status:true}};
    const status={machine_id:14,scope_id:3,snell_runtime_status:'online',snell_load:{observed_at:1990,cache_ttl:45,cpu_basis_points:2300,mem_used:100,mem_total:1000,disk_used:200,disk_total:1000},nodes:[{id:53,revision:7,activated:true,runtime:r}]};
    const view=context.XseRc2ResourceView(node,status,now);
    assert.equal(view.host.cpu,23);assert.equal(view.host.memory,10);assert.equal(view.host.disk,20);assert.equal(view.runtime.connections,4);
    assert.equal(context.XseRc2ResourceView({...node,scope_id:4},status,now).host,null);
    assert.equal(context.XseRc2ResourceView({...node,revision:8},status,now).runtime,null);
    assert.equal(context.XseRc2ResourceView(node,status,2040).host,null);
    assert.equal(context.XseRc2ResourceView(node,status,2040).runtime,null);
    assert.equal(context.XseRc2ResourceView(node,{...status,snell_load:{...status.snell_load,cpu_basis_points:null}},now).host.cpu,null);
    assert.equal(context.XseRc2ResourceView(node,{...status,snell_load:{...status.snell_load,mem_used:2000}},now).host,null);
    assert.match(nativeList,/XseRc2SnellTransportBadge\(node\)/);
});

test('deleted nodes require an explicit history filter; clearing it restores the default list',()=>{
    const items=[base,{...base,node_id:54,state:'retired'}];
    assert.equal(context.XseRc2NodeVisibleRows(items,[]).length,1);
    assert.equal(context.XseRc2NodeVisibleRows(items,[{id:'state',value:['enabled']}]).length,1);
    assert.equal(context.XseRc2NodeVisibleRows(items,[{id:'state',value:['retired']}]).length,2);
    const current=rows([{...base,traffic_period_valid:true,traffic_period_upload:'0',traffic_period_download:'2'}],[],[])[0];
    assert.equal(traffic(current).observed,'2');
    assert.equal(traffic({...current,traffic_period_valid:false,traffic_period_upload:null}).conflict,true);
});

test('loads a mixed server inventory with both V4 modes and still rejects V4 unshaped',async()=>{
    const payload={nodes:[base,{...base,node_id:54,version:4,obfs:''},{...base,node_id:55,version:4,obfs:'http',obfs_host:'example.invalid'}],next_after:null};
    const bridge=vm.createContext({
        window:{localStorage:{},addEventListener(){}},dialog:{dataset:{}},
        currentOrigin:()=>true,xseProductBase:()=>'/snell',xseReadAdminToken:()=>'fixture',
        xseNext:next=>next,fetch:async()=>({ok:true,json:async()=>payload})
    });
    vm.runInContext(fs.readFileSync(path.join(__dirname,'bridge.js'),'utf8'),bridge);
    const load=bridge.window.xseRc2ServerNodeInventory;
    const result=rows(await load(),[],[]);
    assert.equal(result.length,3);
    assert.equal(result[1].version,4);
    assert.equal(result[2].version,4);
    const invalid={...payload.nodes[2],mode:'unshaped'};
    assert.throws(()=>rows([invalid],[],[]),/协议/);
    payload.nodes[2]=invalid;
    await assert.rejects(()=>load(),/版本或状态/);
});
