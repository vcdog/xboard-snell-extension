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
    assert.throws(()=>c.copy({...base,shadowtls:{enabled:true}},target,{name:'x',host:'x.example',port:43312}),/Shadow-TLS/);
});
test('reset requires next display-only sequence and response drift fails',()=>{
    const plan=c.reset(base,4);assert.equal(JSON.stringify(plan.data),'{"scope_id":3,"node_id":53,"revision":7,"expected_sequence":4}');
    assert.doesNotThrow(()=>c.response({node_id:53,display_only:true,usage_reset_sequence:5},base,'reset',4));
    assert.throws(()=>c.response({scope_id:9,node_id:53,revision:7,display_only:true,usage_reset_sequence:5},base,'reset',4),/身份/);
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:8,display_only:true,usage_reset_sequence:5},base,'reset',4),/版本/);
    assert.throws(()=>c.response({scope_id:3,node_id:53,revision:7,display_only:true,usage_reset_sequence:4},base,'reset',4),/下一/);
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
    assert.deepEqual(menu(base),['detail','metadata','copy','reset','separator','stop']);
    assert.deepEqual(menu({...base,state:'draft'}),['detail','edit','copy','reset','separator','enable','retire']);
    assert.deepEqual(menu({...base,state:'stopped',shadowtls:{enabled:true}}),['detail','metadata','reset','separator','enable','retire']);
    for(const row of [{...base,state:'retired'},{...base,native_machine_id:null},{...base,state:'unknown'}])assert.deepEqual(menu(row),['detail']);
});

test('publication switch is revision-bound and distinguishes intent from applied readiness',()=>{
    const ready={...base,network_mode:true,network_ready:true};
    const pending={...ready,publication_enabled:true,published:false,network_ready:false};
    assert.equal(c.publicationView(ready).canToggle,true);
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
