'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'native-form.js'),'utf8');
const patch=JSON.parse(fs.readFileSync(path.join(__dirname,'patch.json'),'utf8'));
const context=vm.createContext({
    Q:{jsx:(type,props)=>({type,props}),jsxs:(type,props)=>({type,props}),Fragment:'fragment'},
    u8e:'input'
});
vm.runInContext(source,context);
const change=context.XseRc2MachineOpenChange,fields=context.XseRc2InstallFields;
function fixture(only){
    let open=false,enabled=only,options={ip:'old',port:'44443',sni:'old.example'};
    return {
        transition(next){change(open,next,only,x=>open=x,x=>enabled=x,x=>options=x)},
        get open(){return open},get enabled(){return enabled},get options(){return options},
        set enabled(value){enabled=value},set options(value){options=value}
    };
}
function switchFor(f,locked=false,busy=false){
    return fields({enabled:f.enabled,onEnabled:x=>f.enabled=x,locked,options:f.options,onOptions:x=>f.options=x,busy}).props.children[0].props.children[1].props;
}
test('open transition resets once; toggles and options survive duplicate open notification',()=>{
    const f=fixture(false);f.transition(true);
    assert.equal(f.enabled,false);assert.equal(f.options.ip,'0.0.0.0');
    switchFor(f).onClick();assert.equal(f.enabled,true);
    f.options={ip:'127.0.0.1',port:'44443',sni:'test.example'};
    f.transition(true);assert.equal(f.enabled,true);assert.equal(f.options.ip,'127.0.0.1');
    switchFor(f).onClick();assert.equal(f.enabled,false);
    f.enabled=true;f.transition(false);assert.equal(f.open,false);
    f.transition(true);assert.equal(f.enabled,false);assert.equal(f.options.port,'');
});
test('dedicated Snell form starts enabled; locked and busy controls cannot change it',()=>{
    const f=fixture(true);f.transition(true);
    const locked=switchFor(f,true);assert.equal(locked.disabled,true);locked.onClick();
    assert.equal(f.enabled,true);const busy=switchFor(f,false,true);assert.equal(busy.disabled,true);busy.onClick();
    assert.equal(f.enabled,true);
});
test('mouse pointer-down prevents validation reflow; click toggles',()=>{
    const f=fixture(false);f.transition(true);
    const props=switchFor(f);
    let prevented=false;
    props.onPointerDownCapture({pointerType:'mouse',button:0,preventDefault(){prevented=true}});
    assert.equal(prevented,true);assert.equal(f.enabled,false);
    props.onClick({detail:0});assert.equal(f.enabled,true);
    const touch=fixture(false);touch.transition(true);const touchProps=switchFor(touch);
    touchProps.onPointerDownCapture({pointerType:'touch',button:0,preventDefault(){throw Error('touch must not prevent default')}});
    assert.equal(touch.enabled,false);
});
test('native form anchor binds explicit lifecycle and retains original submit contract',()=>{
    const state=patch.operations.find(o=>o.label==='native form Snell state').replace;
    const dialog=patch.operations.find(o=>o.label==='native add form marker').replace;
    const submit=patch.operations.find(o=>o.label==='native form submit preserves ordinary payload').replace;
    assert.ok(!state.includes('xseSetEnabled(xseOnly)'));
    assert.ok(dialog.includes('onOpenChange:next=>XseRc2MachineOpenChange(o,next,xseOnly,a,xseSetEnabled,xseSetOptions)'));
    assert.ok(submit.includes('TT(xseOn?{...t,snell_enabled:true}:t)'));
    assert.ok(submit.includes('XseRc2CaptureCredential(n.data.snell,n.data.id,xseInstall)'));
});
