'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const context=vm.createContext({});vm.runInContext(fs.readFileSync(path.join(__dirname,'contract.js'),'utf8'),context);
const c=context.XseRc2NodeActionContract();
const base={node_id:53,scope_id:3,revision:7,state:'enabled',native_machine_id:14,name:'node',host:'example.invalid',port:43311,version:6,mode:'default',published:false,publication_enabled:false,shadowtls:{enabled:false},usage_reset_sequence:4};
test('identity and lifecycle matrix are revision-bound',()=>{
    assert.equal(JSON.stringify(c.state(base,'stop')),'{"path":"/state","data":{"scope_id":3,"node_id":53,"revision":7,"action":"stop"}}');
    assert.deepEqual(c.state({...base,state:'stopped'},'enable').data.action,'enable');
    assert.deepEqual(c.state({...base,state:'draft'},'retire').data.action,'retire');
    assert.throws(()=>c.state(base,'retire'),/退役前/);
    assert.throws(()=>c.state({...base,state:'retired'},'enable'),/退役/);
    assert.throws(()=>c.identity(base,{...base,revision:8}),/版本/);
});
test('metadata and copy never include credentials or accounting',()=>{
    const metadata=c.metadata(base,{name:'renamed',tags:['uat']});
    assert.equal(JSON.stringify(metadata),'{"path":"/metadata","data":{"scope_id":3,"node_id":53,"revision":7,"name":"renamed","tags":["uat"]}}');
    const target={id:9,kind:'machine',native_machine_id:14,enabled:true,machine_admission_enabled:true,name:'Machine'};
    const copy=c.copy(base,target,{name:'copy',host:'copy.example.invalid',port:'43312'});
    assert.equal(JSON.stringify(copy.data),'{"source_scope_id":3,"source_node_id":53,"source_revision":7,"scope_id":9,"name":"copy","host":"copy.example.invalid","port":43312,"relocate_draft":false}');
    assert.equal(Object.hasOwn(copy.data,'password'),false);assert.equal(Object.hasOwn(copy.data,'traffic_upload'),false);
    assert.throws(()=>c.copy({...base,native_machine_id:null},target,{name:'x',host:'x.example',port:43312}),/历史独立/);
    assert.doesNotThrow(()=>c.copy({...base,shadowtls:{enabled:true}},target,{name:'x',host:'x.example',port:43312}));
});
test('reset requires a real traffic period response and rejects legacy display-only responses',()=>{
    assert.throws(()=>c.response({node_id:53,display_only:true,usage_reset_sequence:5},base,'reset',4),/流量周期/);
    const plan=c.reset(base,4);assert.equal(JSON.stringify(plan.data),'{"scope_id":3,"node_id":53,"revision":7,"kind":"traffic","expected_sequence":4}');
    assert.doesNotThrow(()=>c.response({node_id:53,display_only:false,traffic_period_reset:true,usage_reset_sequence:5,traffic_period_sequence:5},base,'reset',4));
    assert.throws(()=>c.response({scope_id:9,node_id:53,revision:7,display_only:false,traffic_period_reset:true,usage_reset_sequence:5,traffic_period_sequence:5},base,'reset',4),/身份/);
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:8,display_only:false,traffic_period_reset:true,usage_reset_sequence:5,traffic_period_sequence:5},base,'reset',4),/版本/);
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:7,display_only:false,traffic_period_reset:true,usage_reset_sequence:4,traffic_period_sequence:4},base,'reset',4),/流量周期/);
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:7,state:'enabled'},base,'state'),/版本/);
});
test('metadata, state and copy response contracts reject drift',()=>{
    assert.doesNotThrow(()=>c.response({scope_id:3,node_id:53,revision:8,metadata_only:true},base,'metadata'));
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:8},base,'metadata'),/专用接口/);
    assert.doesNotThrow(()=>c.response({scope_id:3,node_id:53,revision:8,state:'stopped',published:false},base,'state',undefined,'stop'));
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:8,state:'enabled',published:false},base,'state',undefined,'stop'),/状态/);
    const copy={node_id:202,revision:1,state:'draft',enabled:false,published:false,scope_id:9,source_node_id:53,source_retired:false};
    assert.doesNotThrow(()=>c.response(copy,base,'copy',undefined,undefined,9));
    assert.throws(()=>c.response({...copy,node_id:53},base,'copy',undefined,undefined,9),/复制响应不安全/);
    assert.throws(()=>c.response({...copy,scope_id:10},base,'copy',undefined,undefined,9),/复制响应不安全/);
});

test('native dropdown keeps the same state and readonly operation boundaries',()=>{
    const menu=row=>Array.from(c.menu(row));
    assert.deepEqual(menu(base),['edit','copy','reset','separator','delete','detail','udp','stop']);
    assert.deepEqual(menu({...base,state:'draft'}),['edit','copy','reset','separator','delete','detail','udp','enable']);
    assert.deepEqual(menu({...base,state:'stopped',shadowtls:{enabled:true}}),['edit','copy','reset','separator','delete','detail','udp','enable']);
    for(const row of [{...base,state:'retired'},{...base,native_machine_id:null},{...base,state:'unknown'}]){const items=c.menuState(row);for(const item of items.filter(x=>['edit','copy','reset','delete'].includes(x.key)))assert.equal(item.disabled,true);}
    assert.equal(c.menuState({...base,state:"stopped"}).find(x=>x.key==="enable").disabled,false);
    assert.equal(c.menuState({...base,state:"draft",native_machine_id:null}).find(x=>x.key==="enable").disabled,true);
    assert.equal(c.menuState(base,{inventoryFailed:true}).filter(x=>x.key!=='separator'&&x.key!=='detail').every(x=>x.disabled),true);
    assert.throws(()=>c.response({node_id:53,revision:8,state:'retired',published:false},base,'state',undefined,'delete'),/状态/);
    assert.doesNotThrow(()=>c.response({node_id:53,revision:8,state:'retired',published:false,deleted:true},base,'state',undefined,'delete'));
});

test('rebind targets only the detached node and immutable original scope',()=>{
    const detached={...base,state:'stopped',association_state:'detached',native_machine_id:null};
    const menu=(row,options)=>c.menuState(row,options).find(x=>x.key==='rebind');
    assert.equal(menu(detached).disabled,false);
    assert.equal(menu(detached,{inventoryFailed:true}).disabled,true);
    for(const association_state of ['draining','attached',undefined]){
        const row={...detached,association_state};
        assert.equal(menu(row),undefined);
        assert.throws(()=>c.rebind(row),/已取消关联/);
    }
    assert.equal(menu({...detached,state:'retired'}),undefined);
    for(const fields of [{state:'enabled'},{published:true},{publication_enabled:true}]){
        const row={...detached,...fields};
        assert.equal(menu(row).disabled,true);
        assert.throws(()=>c.rebind(row),/未启用、未发布/);
    }
    assert.throws(()=>c.rebind(detached,{...detached,revision:6}),/版本/);
    assert.throws(()=>c.rebind(detached,{...detached,scope_id:4}),/身份/);
    assert.equal(menu({...detached,machine_admission_enabled:false}).disabled,true);
    assert.throws(()=>c.rebind({...detached,native_machine_active:false}),/原服务器不可用/);
    const plan=c.rebind(detached);
    assert.equal(JSON.stringify(plan),'{"path":"/rebind","data":{"scope_id":3,"node_id":53,"revision":7}}');
    const result={node_id:53,scope_id:3,revision:8,association_state:'attached'};
    assert.equal(c.response(result,plan.data,'rebind'),result);
    for(const fields of [{scope_id:undefined},{scope_id:4},{node_id:54},{revision:7},{association_state:'draining'}])
        assert.throws(()=>c.response({...result,...fields},plan.data,'rebind'),/身份|版本|不匹配/);
});

test('publication switch is revision-bound and distinguishes intent from applied readiness',()=>{
    const ready={...base,network_mode:true,network_ready:true};
    const pending={...ready,publication_enabled:true,published:false,network_ready:false};
    assert.equal(c.publicationView(ready).canToggle,true);
    const unavailable={...ready,network_ready:false,shadowtls:{enabled:true,handshake_port:443,sni:"a.example.com"}};
    assert.match(c.publicationView(unavailable).reason,/握手配置/);
    assert.match(c.publicationView({...unavailable,shadowtls_remote_sni:"a.example.com"}).reason,/授权/);
    assert.equal(c.publicationView(pending).checked,true);
    assert.equal(c.publicationView(pending).label,'待就绪');
    assert.equal(c.publicationView(pending).canToggle,true,'unpublish must remain available when readiness is lost');
    assert.equal(JSON.stringify(c.publication(ready,'publish')),'{"path":"/publication","data":{"scope_id":3,"node_id":53,"revision":7,"action":"publish"}}');
    assert.equal(c.publication(pending,'unpublish').data.action,'unpublish');
    for(const row of [{...ready,network_ready:false},{...ready,state:'draft'},{...ready,native_machine_id:null},{...ready,network_mode:false},{...ready,published:true}]){
        assert.equal(c.publicationView(row).canToggle,false);
        assert.throws(()=>c.publication(row,'publish'),/发布状态|就绪/);
    }
    assert.throws(()=>c.publication(pending,'publish'),/发布状态/);
    assert.doesNotThrow(()=>c.response({node_id:53,revision:8,publication_enabled:true},ready,'publication',undefined,'publish'));
    assert.throws(()=>c.response({node_id:53,revision:8,publication_enabled:false},ready,'publication',undefined,'publish'),/发布响应/);
    assert.throws(()=>c.response({node_id:53,revision:7,publication_enabled:true},ready,'publication',undefined,'publish'),/版本/);
});
