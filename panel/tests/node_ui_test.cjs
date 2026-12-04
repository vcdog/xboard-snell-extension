'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const ui=require('../files/public/snell-extension/node.js');
const origin='https://cloud-test.ijeko.com';
test('route preserves native fallback and Machine context',()=>{
    assert.deepEqual(ui.parseRoute(origin,'#/server/manage?xse-preview=1&machine=2&create=1'),{machine:2,create:true});
    assert.equal(ui.parseRoute(origin,'#/server/manage?xse-native=1'),null);
    assert.equal(ui.parseRoute('https://cloud.ijeko.com','#/server/manage'),null);
    assert.equal(ui.parseRoute(origin,'#/server/manage?machine=-2'),null);
});
test('native and extension rows preserve identity, visibility and raw traffic',()=>{
    const rows=ui.normalize([{id:37,name:'Japan',type:'vless',machine_id:2,port:'42010',server_port:42010,group_ids:['3'],rate:'1',online:0,show:true,u:1024,d:1024,sort:1}],
        [{node_id:50,name:'Snell',version:6,native_machine_id:2,port:43310,group_ids:[3],rate:'1',published:false,traffic_upload:'1024',traffic_download:'1024',sort:2}]);
    assert.equal(rows.length,2);assert.equal(rows[0].online,0);assert.equal(rows[1].online,null);assert.equal(rows[1].visible,false);
    assert.equal(rows[1].traffic,'2.00 KB');assert.equal(ui.filterRows(rows,{type:'snell',machine:'2',group:'3'}).length,1);
    assert.equal(ui.filterRows(rows,{machine:'independent'}).length,0);
    assert.throws(()=>ui.normalize([{id:50,type:'vless'}],[{node_id:50}]));
    assert.equal(ui.traffic(null,0),'—');assert.equal(ui.traffic('1099511627776','0'),'1.00 TB');
});
test('creation requires existing active Machine, enabled Scope and admission',()=>{
    const m=[{id:2,is_active:true}],scope={id:9,kind:'machine',native_machine_id:2,enabled:true,machine_admission_enabled:true};
    assert.equal(ui.eligible([scope],m).length,1);
    assert.equal(ui.eligible([{...scope,machine_admission_enabled:false}],m).length,0);
    assert.equal(ui.eligible([scope],[{id:2,is_active:false}]).length,0);
});

test('sort snapshot covers all live nodes, preserves original values, rejects mixed native batch',()=>{
    const native={id:37,type:'vless',sort:null,extension:false},snell={id:50,type:'snell',sort:2,extension:true,product:{revision:3,state:'enabled'}};
    const retired={id:51,type:'snell',sort:4,extension:true,product:{revision:4,state:'retired'}};
    const rows=[native,snell,retired],snapshot=ui.orderSnapshot(rows);
    assert.deepEqual(snapshot,[{id:37,type:'vless',sort:null,revision:null},{id:50,type:'snell',sort:2,revision:3}]);
    assert.deepEqual(ui.moveOrder(snapshot,1,-1).map(n=>n.id),[50,37]);assert.equal(snapshot[0].id,37);
    assert.deepEqual(ui.nativeSelection(rows,new Set([37])),[37]);assert.throws(()=>ui.nativeSelection(rows,new Set([37,50])));
});

test('Snell observation reset keeps cumulative counters, rejects counter regression',()=>{
    assert.equal(ui.sinceReset({usage_reset_sequence:0}),null);
    assert.deepEqual(ui.sinceReset({usage_reset_sequence:1,traffic_upload:'1025',traffic_download:'2049',usage_baseline_upload:'1024',usage_baseline_download:'2048'}),{value:'2 B',conflict:false});
    assert.deepEqual(ui.sinceReset({usage_reset_sequence:1,traffic_upload:'0',traffic_download:'2049',usage_baseline_upload:'1024',usage_baseline_download:'2048'}),{value:'—',conflict:true});
    assert.deepEqual(ui.sinceReset({usage_reset_sequence:1,traffic_upload:'9007199254740993',traffic_download:'0',usage_baseline_upload:'9007199254740992',usage_baseline_download:'0'}),{value:'1 B',conflict:false});
});
