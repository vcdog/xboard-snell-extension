'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const context=vm.createContext({});
vm.runInContext(fs.readFileSync(path.join(__dirname,'native-list.js'),'utf8'),context);
const rows=context.XseRc2NodeRows,traffic=context.XseRc2BigTraffic,counts=context.XseRc2NodeCounts,format=context.XseRc2FormatBytes;
const base={node_id:53,scope_id:3,revision:7,name:'managed',native_machine_id:14,host:'example.invalid',port:43311,public_port:'43311',version:6,mode:'default',group_ids:[3],state:'enabled',published:true,publication_enabled:true,traffic_upload:'9007199254740993',traffic_download:'7',usage_baseline_upload:'3',usage_baseline_download:'2',transfer_enable:'9223372036854775807',runtime:{online_users:2}};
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
