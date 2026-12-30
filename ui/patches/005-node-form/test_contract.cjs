'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const contract=require('./contract.js');
function runContractTests(C){
    let passed=0;
    const eq=(a,b)=>{if(JSON.stringify(a)!==JSON.stringify(b))throw Error("assertion mismatch: "+JSON.stringify(a));};
    const throws=f=>{let ok=false;try{f()}catch(_){ok=true}if(!ok)throw Error("expected rejection");};
    const ctx={machines:[{id:7,name:"M7",is_active:true},{id:8,name:"M8",is_active:true},{id:9,name:"M9",is_active:false}],scopes:[{id:13,kind:"machine",native_machine_id:7,enabled:true,machine_admission_enabled:true},{id:14,kind:"machine",native_machine_id:8,enabled:true,machine_admission_enabled:false},{id:15,kind:"machine",native_machine_id:9,enabled:true,machine_admission_enabled:true}]};
    const v={id:null,machine_id:7,name:"Snell test",host:"node.example.com",port:"43311",server_port:"43311",version:6,mode:"default",rate:"1.25",group_ids:["3"],tags:["uat"],code:"",transfer_enable:"0",rate_time_enable:false,rate_time_ranges:[],show:true,enabled:true,psk:"ignored",policy_generation:8};
    const row={node_id:53,scope_id:13,revision:4,state:"draft",native_machine_id:7,host:v.host,port:43311,public_port:"43311",version:6,mode:"default",network_mode:true,shadowtls_available:true,shadowtls:{enabled:false}};
    const expected={node_id:53,scope_id:13,revision:4};
    function test(f){f();passed++;}
    test(()=>eq(C.eligible(ctx.machines,ctx.scopes),[{machine_id:7,scope_id:13,name:"M7"}]));
    test(()=>throws(()=>C.eligible(ctx.machines,[...ctx.scopes,{...ctx.scopes[0],id:16}])));
    test(()=>{const r=C.create(v,ctx);eq(r.path,"/create");eq(r.data,{scope_id:13,name:"Snell test",rate:"1.25",group_ids:[3],version:6,mode:"default",code:null,tags:["uat"],transfer_enable:"0",rate_time_enable:false,rate_time_ranges:[],udp_relay:false,host:v.host,port:43311,network_mode:true,ingress_preview:false});});
    test(()=>eq(C.create({...v,version:5},ctx).data.version,5));
    test(()=>throws(()=>C.create({...v,version:4},ctx)));
    test(()=>{
        const enabled={...ctx,v45:true};
        for(const version of [4,5])for(const obfs of ["","http"]){
            const host=obfs?"Fixture.Example":"";
            const {data}=C.create({...v,version,obfs,obfs_host:host},enabled);
            eq([data.version,data.obfs,data.obfs_host],[version,obfs||null,host?host.toLowerCase():null]);
        }
        for(const patch of [{version:6,obfs:"http"},{version:5,obfs:"tls"},{version:5,obfs_host:"fixture.example"},{version:5,obfs:"http",obfs_host:"bad, psk=test"},{version:5,obfs:"http",obfs_host:"foo..bar"}])
            throws(()=>C.create({...v,...patch},enabled));
        const draft=C.editDraft({...v,id:53,version:5,obfs:"http",obfs_host:""},enabled,row,expected);
        eq([draft.data.obfs,draft.data.obfs_host],["http",null]);
    });
    test(()=>throws(()=>C.create({...v,version:5,mode:"unshaped"},ctx)));
    test(()=>eq(C.create({...v,mode:"unshaped"},ctx).data.mode,"unshaped"));
    test(()=>{for(const machine_id of [8,9,99])throws(()=>C.create({...v,machine_id},ctx));});
    test(()=>{for(const patch of [{id:53},{server_port:"43312"},{parent_id:"1"},{route_ids:["2"]},{shadowtls_enabled:true},{rate:"1.001"},{group_ids:["3",3]},{transfer_enable:"9223372036854775808"}])throws(()=>C.create({...v,...patch},ctx));});
    test(()=>{const r=C.editDraft({...v,id:53},ctx,row,expected);eq(r.path,"/edit");eq([r.data.scope_id,r.data.node_id,r.data.revision],[13,53,4]);for(const k of ["machine_id","show","enabled","psk","policy_generation","network_mode"])if(k in r.data)throw Error("unexpected field "+k);});
    test(()=>{for(const patch of [{revision:5},{state:"enabled"},{state:"stopped"},{state:"retired"},{native_machine_id:8}])throws(()=>C.editDraft(v,ctx,{...row,...patch},expected));});
    test(()=>eq(C.editDraft({...v,host:"changed.example.com"},ctx,row,expected).data.host,"changed.example.com"));
    test(()=>throws(()=>C.editDraft({...v,version:5},ctx,{...row,shadowtls:{enabled:true}},expected)));
    test(()=>eq(C.metadata(v,{...row,state:"enabled"},expected),{path:"/metadata",data:{scope_id:13,node_id:53,revision:4,name:v.name,tags:v.tags}}));
    test(()=>throws(()=>C.metadata(v,{...row,state:"retired"},expected)));
    test(()=>eq(C.transport({shadowtls_enabled:true,handshake_port:"43312",sni:"tls.example.com",password:"ignored"},row,expected),{path:"/transport/draft",data:{scope_id:13,node_id:53,revision:4,shadowtls_enabled:true,network_transport:true,handshake_port:43312,sni:"tls.example.com"}}));
    test(()=>eq(C.transport({shadowtls_enabled:false,handshake_port:43312,sni:"ignored"},row,expected).data,{scope_id:13,node_id:53,revision:4,shadowtls_enabled:false,network_transport:true}));
    test(()=>{for(const patch of [{state:"enabled"},{network_mode:false},{shadowtls_available:false}])throws(()=>C.transport({shadowtls_enabled:true,handshake_port:43312,sni:"tls.example.com"},{...row,...patch},expected));throws(()=>C.transport({shadowtls_enabled:true,handshake_port:43311,sni:"tls.example.com"},row,expected));});
    test(()=>{eq(C.route("vless",{type:"vless"}),"native");eq(C.route("snell",null),"snell");eq(C.route("snell",{type:"snell"}),"snell");throws(()=>C.route("snell",{type:"vless"}));throws(()=>C.route("vless",{type:"snell"}));});
    test(()=>{eq(C.gibToBytes("1"),"1073741824");eq(C.gibToBytes("0.5"),"536870912");throws(()=>C.gibToBytes("9999999999"));});
    test(()=>{const ranges=[{start:"00:00",end:"12:00",rate:"1"},{start:"12:00",end:"23:59",rate:"2"}];throws(()=>C.create({...v,rate_time_enable:true,rate_time_ranges:ranges},ctx));eq(C.create({...v,rate_time_enable:true,rate_time_ranges:[{...ranges[1],start:"12:01"},ranges[0]]},ctx).data.rate_time_ranges[0].start,"00:00");});
    test(()=>{
        const sni="tls.example.com";
        const selected={...ctx,scopes:ctx.scopes.map(s=>s.id===13?{...s,shadowtls_remote_sni:sni}:s),v45:true,udp_relay_available:true};
        const draft={...v,shadowtls_enabled:true,sni,handshake_port:"443"};
        for(const version of [5,6]){
            const plan=C.create({...draft,version},selected);
            eq(plan.data.inherit_shadowtls_sni,sni);
            eq(plan.data.scope_id,13);
        }
        for(const change of [{sni:"other.example.com"},{handshake_port:"44443"},{version:4},{udp_relay:true},{version:5,obfs:"http"},{machine_id:8}])
            throws(()=>C.create({...draft,...change},selected));
        throws(()=>C.create(draft,ctx));
    });
    return passed;
}
test('005 request planning: all bounded cases',()=>assert.equal(runContractTests(contract()),23));
test('443 follows the authenticated Machine target, never a free-form destination',()=>{
    const C=contract(),key={scope_id:13,node_id:53,revision:4};
    const row={...key,network_mode:true,native_machine_id:7,state:'draft',version:6,port:41681,
        shadowtls_available:true,shadowtls_remote_sni:'tls.example.com'};
    const v={version:'6',shadowtls_enabled:true,handshake_port:'443',sni:row.shadowtls_remote_sni};
    assert.equal(C.transport(v,row,key).data.handshake_port,443);
    assert.equal(C.usedTransport(v,{...row,state:'enabled'},key).sni,v.sni);
    for(const change of [{sni:'other.example.com'},{handshake_port:'444'},{handshake_port:'10443'}])
        assert.throws(()=>C.transport({...v,...change},row,key));
    assert.throws(()=>C.transport(v,{...row,shadowtls_remote_sni:null},key));
});
