'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
require('./contract.js');
const form=require('./node-form.js');

const context={
    machines:[{id:7,name:'M7',is_active:true},{id:8,name:'M8',is_active:true}],
    scopes:[{id:13,kind:'machine',native_machine_id:7,enabled:true,machine_admission_enabled:true},
        {id:14,kind:'machine',native_machine_id:8,enabled:true,machine_admission_enabled:false}]
};
const values={id:null,machine_id:7,name:'Snell test',host:'node.example.com',port:'43311',server_port:'43311',
    rate:'1.25',group_ids:['3'],tags:['uat'],code:'',transfer_enable_gb:'1',rate_time_enable:false,
    rate_time_ranges:[],parent_id:'0',route_ids:[],custom_outbounds:[],custom_routes:[],ips:[],excludes:[],
    listen_address:'',protocol_settings:{version:'6',mode:'default',shadowtls_enabled:false,sni:'',handshake_port:''}};
const row={node_id:53,scope_id:13,revision:4,state:'draft',native_machine_id:7,name:values.name,
    host:values.host,port:43311,public_port:'43311',version:6,mode:'default',rate:'1.25',group_ids:[3],
    tags:['uat'],code:null,transfer_enable:'1073741824',rate_time_enable:false,rate_time_ranges:[],udp_relay:false,
    network_mode:true,shadowtls_available:true,shadowtls:{enabled:false,handshake_port:null,sni:null}};

function harness(raw){
    const events={native:[],snell:[],success:[],error:[],closed:0,refetched:0,refreshed:0};
    global.gE={success:m=>events.success.push(m),error:m=>events.error.push(m)};
    global.qL=async payload=>{events.native.push(payload);return {data:{id:91}}};
    global.window={__xseRc2NodeContext:context,xseRc2NodeRequest:async(path,data)=>{
        events.snell.push({path,data});
        const revision=path==='/create'?1:(events.snell.length+4);
        return {node_id:path==='/create'?77:53,revision,state:path==='/metadata'?undefined:'draft',...(path==='/metadata'?{metadata_only:true}:{})};
    },xseRc2RefreshNodeResources:()=>events.refreshed++};
    const api={...raw,__xseBusy:false,getValues(){return raw}};
    const args={form:api,close:()=>events.closed++,refetch:()=>events.refetched++,translate:k=>k};
    return {events,args};
}

test('managed row normalization is lossless enough for revision-checked editing',()=>{
    const normalized=form.XseRc2NormalizeNodeEditing({...row,shadowtls:{enabled:true,handshake_port:443,sni:'tls.example.com'}});
    assert.equal(normalized.id,53);assert.equal(normalized.type,'snell');assert.equal(normalized.machine_id,7);
    assert.deepEqual(normalized.group_ids,['3']);assert.equal(normalized.port,'43311');assert.equal(normalized.server_port,'43311');
    assert.deepEqual(normalized.protocol_settings,{id:53,xse_state:'draft',version:'6',mode:'default',shadowtls_enabled:true,udp_relay:false,udp_relay_active:false,udp_relay_available:false,handshake_port:'443',sni:'tls.example.com',xse_remote:true,xse_node_port:'43311',xse_transport_available:true});
    assert.equal(form.XseRc2TransferGiB(normalized,'1073741824'),'1');
    assert.equal(form.XseRc2TransferGiB(normalized,'536870912'),'0.5');
});

test('ordinary save preserves qL payload and never calls Snell',async()=>{
    const raw={...values,type:undefined,protocol_settings:{method:'aes-128-gcm'}};
    const {events,args}=harness(raw);
    await form.XseRc2NodeSubmit({...args,serverType:'shadowsocks',editing:null});
    assert.equal(events.snell.length,0);assert.equal(events.native.length,1);
    assert.deepEqual(events.native[0],(()=>{const {transfer_enable_gb:_,...rest}=raw;return {...rest,type:'shadowsocks',transfer_enable:1073741824}})());
    assert.equal(events.closed,1);assert.equal(events.refetched,1);assert.deepEqual(events.error,[]);
    const invalid={...raw,transfer_enable_gb:'not-a-number'};
    const second=harness(invalid);
    await form.XseRc2NodeSubmit({...second.args,serverType:'shadowsocks',editing:null});
    assert.equal(second.events.native[0].transfer_enable,0,'ordinary conversion must retain the original parseFloat fallback');
    assert.deepEqual(second.events.error,[]);
});

test('Snell create uses only /create with exact planned payload',async()=>{
    const {events,args}=harness(values);
    await form.XseRc2NodeSubmit({...args,serverType:'snell',editing:null});
    assert.equal(events.native.length,0);assert.equal(events.snell.length,1);assert.equal(events.snell[0].path,'/create');
    assert.deepEqual(events.snell[0].data,{scope_id:13,name:'Snell test',rate:'1.25',group_ids:[3],version:6,mode:'default',
        code:null,tags:['uat'],transfer_enable:'1073741824',rate_time_enable:false,rate_time_ranges:[],udp_relay:false,
        host:'node.example.com',port:43311,network_mode:true,ingress_preview:false});
    assert.equal(events.closed,1);assert.equal(events.refreshed,1);assert.deepEqual(events.error,[]);
});

test('remote create is one request and older panels cannot report false success',async()=>{
    const sni='tls.example.com';
    for(const confirmed of [false,true]){
        const {args,events}=harness({...values,protocol_settings:{...values.protocol_settings,shadowtls_enabled:true,sni,handshake_port:'443'}});
        window.__xseRc2NodeContext={...context,scopes:[{...context.scopes[0],shadowtls_remote_sni:sni}]};
        const original=window.xseRc2NodeRequest;
        window.xseRc2NodeRequest=async(...params)=>({...await original(...params),shadowtls_inherited:confirmed});
        await form.XseRc2NodeSubmit({...args,serverType:'snell',editing:null});
        assert.equal(events.snell.length,1);
        assert.equal(events.snell[0].data.inherit_shadowtls_sni,sni);
        assert.equal(events.success.length,confirmed?1:0);
        assert.equal(events.error.length,confirmed?0:1);
    }
});

test('draft edit sequences revisioned /edit then changed transport',async()=>{
    const raw={...values,id:53,protocol_settings:{version:'6',mode:'default',id:53,xse_state:'draft',shadowtls_enabled:true,sni:'tls.example.com',handshake_port:'43312'}};
    const {events,args}=harness(raw);
    await form.XseRc2NodeSubmit({...args,serverType:'snell',editing:row});
    assert.deepEqual(events.snell.map(x=>x.path),['/edit','/transport/draft']);
    assert.equal(events.snell[0].data.revision,4);assert.equal(events.snell[1].data.revision,5);
    assert.equal(events.snell[1].data.shadowtls_enabled,true);assert.equal(events.snell[1].data.handshake_port,43312);
    assert.equal(events.native.length,0);assert.deepEqual(events.error,[]);
});

test('used Snell edit is metadata-only and conversion never reaches qL',async()=>{
    const used={...row,state:'enabled'};
    let h=harness({...values,id:53,name:'Renamed',protocol_settings:{version:'6',mode:'default',id:53,xse_state:'enabled',shadowtls_enabled:false}});
    await form.XseRc2NodeSubmit({...h.args,serverType:'snell',editing:used});
    assert.deepEqual(h.events.snell.map(x=>x.path),['/metadata']);assert.deepEqual(h.events.snell[0].data,{scope_id:13,node_id:53,revision:4,name:'Renamed',tags:['uat']});
    h=harness({...values,id:53});
    await form.XseRc2NodeSubmit({...h.args,serverType:'vless',editing:used});
    assert.equal(h.events.native.length,0);assert.equal(h.events.snell.length,0);assert.match(h.events.error[0],/禁止跨原生协议与 Snell 转换/);
});

test('transport comparison and response identity reject unsafe drift',()=>{
    assert.equal(form.XseRc2TransportChanged({shadowtls_enabled:false},row),false);
    assert.equal(form.XseRc2TransportChanged({shadowtls_enabled:true,handshake_port:'443',sni:'tls.example.com'},{...row,shadowtls:{enabled:true,handshake_port:443,sni:'tls.example.com'}}),false);
    assert.equal(form.XseRc2TransportChanged({shadowtls_enabled:true,handshake_port:'444',sni:'tls.example.com'},{...row,shadowtls:{enabled:true,handshake_port:443,sni:'tls.example.com'}}),true);
    assert.throws(()=>form.XseRc2NodeResponse({node_id:54,revision:5,state:'draft'},row,'draft'),/身份/);
});

test('invalid local TLS port or SNI is rejected before draft writes',async()=>{
    for(const patch of [{handshake_port:'43311',sni:'tls.example.com'},{handshake_port:'4433',sni:'127.0.0.1'}]){
        const raw={...values,id:53,protocol_settings:{version:'6',mode:'default',id:53,xse_state:'draft',shadowtls_enabled:true,...patch}};
        const {events,args}=harness(raw);
        await form.XseRc2NodeSubmit({...args,serverType:'snell',editing:row});
        assert.equal(events.snell.length,0);assert.equal(events.native.length,0);assert.equal(events.closed,0);
        assert.match(events.error[0],/握手端口|证书域名/);
    }
});
test('transport conflict after valid draft edit refreshes and reports partial success, never retries stale revision',async()=>{
    const raw={...values,id:53,protocol_settings:{version:'6',mode:'default',id:53,xse_state:'draft',shadowtls_enabled:true,sni:'tls.example.com',handshake_port:'43312'}};
    const {events,args}=harness(raw),request=global.window.xseRc2NodeRequest;
    global.window.xseRc2NodeRequest=async(path,data)=>{
        if(path==='/transport/draft'){events.snell.push({path,data});throw Error('HTTP 409');}
        return request(path,data);
    };
    await form.XseRc2NodeSubmit({...args,serverType:'snell',editing:row});
    assert.deepEqual(events.snell.map(x=>x.path),['/edit','/transport/draft']);
    assert.equal(events.closed,1);assert.equal(events.refreshed,1);assert.equal(events.refetched,1);
    assert.equal(events.success.length,0);assert.match(events.error[0],/基础草稿已保存，Shadow-TLS 配置未确认/);
});

test('used policy waits for actual ready proof before finishing, and then uses the next metadata revision',async()=>{
    const raw={...values,id:53,name:'Policy renamed',rate:'1.50'};
    const h=harness(raw);let polls=0;
    window.confirm=()=>true;
    window.xseRc2NodeRequest=async(path,data)=>{
        h.events.snell.push({path,data});
        if(path==='/maintenance/begin')return {id:9,scope_id:13,state:'draining'};
        if(path.startsWith('/maintenance/status')){polls++;return {maintenance:{id:9,scope_id:13,state:'ready',proof_fresh:true}}}
        if(path==='/maintenance/finish')return {id:9,node_id:53,state:'completed',revision:5};
        if(path==='/metadata')return {node_id:53,revision:6,metadata_only:true};
        throw Error('unexpected request');
    };
    await form.XseRc2NodeSubmit({...h.args,serverType:'snell',editing:{...row,state:'enabled'}});
    assert.deepEqual(h.events.snell.map(x=>x.path),['/maintenance/begin','/maintenance/status?scope_id=13','/maintenance/finish','/metadata']);
    assert.equal(polls,1);assert.equal(h.events.snell[3].data.revision,5);assert.deepEqual(h.events.error,[]);
});
test('failed maintenance restores admission through cancel and never writes metadata',async()=>{
    const h=harness({...values,id:53,rate:'1.50'});window.confirm=()=>true;
    window.xseRc2NodeRequest=async(path,data)=>{h.events.snell.push({path,data});
        if(path==='/maintenance/begin')return {id:9,scope_id:13,state:'draining'};
        if(path.startsWith('/maintenance/status'))throw Error('Node unavailable');
        if(path==='/maintenance/cancel')return {id:9,state:'cancelled'};
        throw Error('unexpected write');
    };
    await form.XseRc2NodeSubmit({...h.args,serverType:'snell',editing:{...row,state:'stopped'}});
    assert.deepEqual(h.events.snell.map(x=>x.path),['/maintenance/begin','/maintenance/status?scope_id=13','/maintenance/cancel']);
    assert.equal(h.events.closed,0);assert.match(h.events.error[0],/维护未完成/);
});
test('used endpoint tampering is rejected before any maintenance or metadata write',async()=>{
    const h=harness({...values,id:53,host:'tampered.example.com',rate:'1.50'});
    await form.XseRc2NodeSubmit({...h.args,serverType:'snell',editing:{...row,state:'enabled'}});
    assert.equal(h.events.snell.length,0);assert.match(h.events.error[0],/不可修改/);
});

// Used-node transport changes must stay on the existing authenticated drain path.
function transportCase({edit={},fields={},other={},accept=true,drift=false}={}){
    const used={...row,state:'enabled',...edit};
    const raw={...values,id:53,...other,protocol_settings:{version:String(used.version),mode:used.mode,obfs:used.obfs||'',
        shadowtls_enabled:true,handshake_port:'43312',sni:'tls.example.com',...fields}};
    const h=harness(raw);
    window.confirm=message=>{assert.match(message,/暂停.*Snell/);assert.match(message,/重新发布/);return accept};
    const after={enabled:raw.protocol_settings.shadowtls_enabled,network_transport:true,rotate_password:false,target_port:null,
        handshake_port:raw.protocol_settings.shadowtls_enabled?43312:null,sni:raw.protocol_settings.shadowtls_enabled?'tls.example.com':null};
    const op={id:19,scope_id:13,action:'transport',source_node_id:53,source_revision:4,state:'draining',transport_after:after};
    window.xseRc2NodeRequest=async(path,data)=>{
        h.events.snell.push({path,data});
        if(path==='/maintenance/begin')return op;
        if(path.startsWith('/maintenance/status'))return {maintenance:{...op,state:'ready',source_revision:drift?5:4,proof_fresh:true}};
        if(path==='/maintenance/finish')return {id:19,state:'completed',revision:5,node_id:53,shadowtls:after};
        if(path==='/maintenance/cancel')return {id:19,state:'cancelled'};
        throw Error('unexpected write');
    };
    return form.XseRc2NodeSubmit({...h.args,serverType:'snell',editing:used}).then(()=>h.events);
}
test('used V5 and V6 change only transport via confirmed maintenance, without re-publishing',async()=>{
    for(const [state,version] of [['enabled',6],['stopped',5]]){
        const events=await transportCase({edit:{state,version}});
        assert.deepEqual(events.snell.map(r=>r.path),['/maintenance/begin','/maintenance/status?scope_id=13','/maintenance/finish']);
        assert.deepEqual(events.snell[0].data,{scope_id:13,action:'transport',source_node_id:53,source_revision:4,network_transport:true,
            shadowtls_enabled:true,handshake_port:43312,sni:'tls.example.com'});
        assert.deepEqual(events.snell[2].data,{scope_id:13,id:19});
        assert.equal(events.closed,1);assert.equal(events.refetched,1);assert.match(events.success[0],/订阅/);
    }
    const off=await transportCase({edit:{shadowtls:{enabled:true,handshake_port:43312,sni:'tls.example.com'}},fields:{shadowtls_enabled:false}});
    assert.deepEqual(off.snell[0].data,{scope_id:13,action:'transport',source_node_id:53,source_revision:4,network_transport:true,shadowtls_enabled:false});
    assert.equal(off.closed,1);
});
test('used transport refuses unsupported settings, mixed updates and cancellation before writing',async()=>{
    for(const options of [{edit:{version:4}},{edit:{version:5,obfs:'http'}},{edit:{shadowtls_available:false}},
        {edit:{network_mode:false}},{fields:{handshake_port:'43311'}},{fields:{sni:'bad name'}},
        {other:{rate:'2'}},{other:{name:'changed'}},{accept:false}]){
        const events=await transportCase(options);
        assert.equal(events.snell.length,0);assert.equal(events.native.length,0);assert.equal(events.closed,0);
        if(options.accept!==false)assert.equal(events.error.length,1);
    }
});
test('a changed transport operation cannot be finished with a fresh proof for another revision',async()=>{
    const events=await transportCase({drift:true});
    assert.deepEqual(events.snell.map(r=>r.path),['/maintenance/begin','/maintenance/status?scope_id=13','/maintenance/cancel']);
    assert.equal(events.closed,0);assert.match(events.error[0],/传输维护目标/);
});
