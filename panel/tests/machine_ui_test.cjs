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
