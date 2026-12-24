'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const context=vm.createContext({});
vm.runInContext(fs.readFileSync(path.join(__dirname,'native-list.js'),'utf8'),context);
const join=context.XseRc2JoinMachines,load=context.XseRc2SnellLoad;
test('combined status uses independent timeouts and preserves both input objects',()=>{
    const combine=context.XseRc2CombinedMachine;
    const n={id:15,is_active:true,last_seen_at:null,servers_count:1,load_status:null};
    const s={xseSnellStatus:'online',last_seen_at:999,load_status:{cpu:23,updated_at:980}};
    const result=combine(n,s,1000);
    assert.equal(result.xseSnellStatus,'online');assert.equal(result.xseLoadSource,'xboard-node-snell');
    assert.equal(result.xseNativeSeen,0);assert.equal(result.servers_count,1);
    assert.equal(n.last_seen_at,null);assert.equal(n.load_status,null);
    const offline={...s,xseSnellStatus:'offline',last_seen_at:939};
    assert.equal(combine(n,offline,1000).xseSnellStatus,'offline');
    assert.equal(combine({...n,last_seen_at:701},offline,1000).xseSnellStatus,'online');
    assert.equal(combine({...n,last_seen_at:700},offline,1000).xseSnellStatus,'offline');
    assert.equal(combine({...n,last_seen_at:998,load_status:{updated_at:990}},s,1000).xseLoadSource,'xboard-node');
    assert.equal(combine(n,{xseSnellStatus:'never',last_seen_at:0},1000).xseSnellStatus,'never');
    assert.equal(combine({...n,is_active:false},s,1000).is_active,false);
});
const native=[{id:14,name:'mixed',is_active:true,servers_count:8,last_seen_at:100,load_status:{cpu:1}},{id:15,name:'ordinary',is_active:true,servers_count:5},{id:16,name:'zero',is_active:true,servers_count:0}];
const catalog=[{machine_id:14,machine_active:true,snell_enabled:true,scope_id:3,snell_nodes_count:3,snell_last_seen_at:80,snell_runtime_status:'offline',snell_load:null},{machine_id:15,machine_active:true,snell_enabled:false,scope_id:null,snell_nodes_count:0,snell_runtime_status:'not_configured'},{machine_id:16,machine_active:true,snell_enabled:true,scope_id:4,snell_nodes_count:0,snell_last_seen_at:0,snell_runtime_status:'never_seen'}];
test('Snell view reuses SID, counts only Snell, never substitutes native heartbeat or load',()=>{
    const result=join(native,catalog);
    assert.equal(JSON.stringify(result.rows.map(x=>x.id)),'[14,16]');
    assert.equal(result.rows[0].servers_count,3);
    assert.equal(result.rows[0].last_seen_at,80);
    assert.equal(result.rows[0].xseSnellStatus,'offline');
    assert.equal(result.rows[0].load_status,null);
    assert.equal(result.rows[1].servers_count,0);
    assert.equal(result.rows[1].xseSnellStatus,'never');
    assert.equal(result.available[0].id,15);
    assert.equal(native[0].servers_count,8);
    assert.equal(native[0].last_seen_at,100);
});
test('invalid or inconsistent catalog fails closed instead of showing false zeros',()=>{
    assert.throws(()=>join(native,catalog.slice(0,2)),/目录变更/);
    assert.throws(()=>join(native,[...catalog,catalog[0]]),/目录不完整/);
    assert.throws(()=>join(native,[{...catalog[0],snell_nodes_count:null},...catalog.slice(1)]),/目录不完整/);
    assert.throws(()=>join(native,[{...catalog[0],snell_runtime_status:'unknown'},...catalog.slice(1)]),/状态无效/);
});
test('independent CPU and memory sample projection; unavailable stays unavailable',()=>{
    assert.equal(load(null),null);
    assert.equal(load({cpu_basis_points:null}),null);
    const sample=load({cpu_basis_points:2300,mem_used:100,mem_total:1000,disk_used:200,disk_total:1000,observed_at:123});
    assert.equal(sample.cpu,23);
    assert.equal(sample.mem.used,100);
    assert.equal(sample.updated_at,123);
});

vm.runInContext(fs.readFileSync(path.join(__dirname,'../013-machine-detail/native-card.js'),'utf8'),context);
test('force retirement requires a scoped offline Machine with admission closed and no active nodes',()=>{
    const eligible=context.XseRc2CanForceRetire,now=1000;
    const detail={machine_id:14,scope_id:3,native_last_seen_at:699,snell_last_seen_at:699,snell_enabled:false,nodes:[],maintenance:null};
    assert.equal(eligible(detail,14,[],false,now),true);
    assert.equal(eligible({...detail,native_last_seen_at:0},14,[],false,now),true);
    for(const fields of [{machine_id:15},{scope_id:null},{snell_enabled:true},{snell_enabled:undefined},{snell_last_seen_at:700},
        {snell_last_seen_at:0},{native_last_seen_at:700},{native_last_seen_at:null},{nodes:null},{nodes:[{state:'enabled',activated:true}]},
        {nodes:[{state:'stopped',activated:false}]},{nodes:[{state:'draft',activated:false}]},{maintenance:{state:'draining'}}])
        assert.equal(eligible({...detail,...fields},14,[],false,now),false);
    assert.equal(eligible(detail,14,[{enabled:false}],false,now),false);
    assert.equal(eligible(detail,14,undefined,false,now),false);
    assert.equal(eligible(detail,14,[],true,now),false);
});
