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
