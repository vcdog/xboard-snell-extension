'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {xseProductBase,xsePositive,xseNext,xseInstallCommand,xseReadAdminToken,xseHTTPSOrigin,xseAdminAllowed,xseUATInstallerAllowed,xseCandidateSettings,xseNetworkIP,xseCandidateInstallCommand,xseTLSBackend}=require('../files/public/snell-extension/product.js');
test('only same-origin native product API path',()=>{
    assert.equal(xseProductBase('/api/v2/xse-ci-admin/snell/product'),'/api/v2/xse-ci-admin/snell/product');
    for(const p of ['https://example.invalid/api/v2/a/snell/product','//example.invalid','/api/v2/../snell/product','/api/v2/a/snell/product?x=1'])
        assert.throws(()=>xseProductBase(p));
});
test('positive safe IDs and monotonic bounded pagination',()=>{
    assert.equal(xsePositive('12'),12);assert.equal(xseNext(12,11),12);assert.equal(xseNext(null,12),null);
    for(const v of [0,-1,'','NaN',1.2,Number.MAX_SAFE_INTEGER+1])assert.throws(()=>xsePositive(v));
    assert.throws(()=>xseNext(12,12));
});

test('one-command Machine installer is pinned, quoted and rejects unsafe inputs',()=>{
    const url='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
    const command=xseInstallCommand(url,'https://cloud-test.ijeko.com','a'.repeat(64),12,7);
    assert.match(command,/sudo bash -s --/);
    assert.match(command,/--scope-id 12 --machine-id 7/);
    assert.match(command,/'https:\/\/cloud-test\.ijeko\.com'/);
    assert.throws(()=>xseInstallCommand(url,'http://cloud-test.ijeko.com','a'.repeat(64),12,7));
    assert.throws(()=>xseInstallCommand(url,'https://cloud-test.ijeko.com','not-a-token',12,7));
    assert.throws(()=>xseInstallCommand(url.replace('r2.5.3','latest'),'https://cloud-test.ijeko.com','a'.repeat(64),12,7));
    assert.throws(()=>xseInstallCommand(url,'https://cloud-test.ijeko.com','a'.repeat(64),0,7));
});

test('UAT installer refuses the production panel origin',()=>{
    const url='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
    assert.throws(()=>xseInstallCommand(url,'https://cloud.ijeko.com','a'.repeat(64),12,7));
});

test('reuse the pinned Xboard React admin session without asking for a second credential',()=>{
    const storage={getItem:key=>{
        assert.equal(key,'XBOARD_ACCESS_TOKEN');
        return JSON.stringify({value:'Bearer admin-session-token',time:100,expire:5000});
    }};
    assert.equal(xseReadAdminToken(storage,1000),'Bearer admin-session-token');
    assert.throws(()=>xseReadAdminToken({getItem:()=>null},1000),/登录状态无效/);
    assert.throws(()=>xseReadAdminToken({getItem:()=>'{bad json'},1000),/格式无效/);
    assert.throws(()=>xseReadAdminToken({getItem:()=>JSON.stringify({value:'Bearer old',expire:999})},1000),/已过期/);
});

test('UAT installer rejects an alternate port on the test domain',()=>{
    const url='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
    assert.throws(()=>xseInstallCommand(url,'https://cloud-test.ijeko.com:8443','a'.repeat(64),12,7));
});

test('deployment-specific admin origin is independent of the old UAT installer',()=>{
    assert.equal(xseHTTPSOrigin('https://cloud-test.ijeko.com/'),'https://cloud-test.ijeko.com');
    assert.equal(xseAdminAllowed('https://cloud.ijeko.com','https://cloud.ijeko.com/'),true);
    assert.equal(xseAdminAllowed('https://cloud-test.ijeko.com','https://cloud.ijeko.com'),false);
    assert.equal(xseAdminAllowed('https://cloud-test.ijeko.com',''),false);
    assert.equal(xseUATInstallerAllowed('https://cloud.ijeko.com'),false);
    for(const v of ['http://cloud-test.ijeko.com','https://cloud-test.ijeko.com/admin','https://cloud-test.ijeko.com/?x=1','https://evil@cloud-test.ijeko.com','https://cloud-test.ijeko.com/#x'])
        assert.equal(xseAdminAllowed('https://cloud-test.ijeko.com',v),false);
});

test('explicit approved candidate is origin-independent and immutable',()=>{
    const node='a'.repeat(40),core='b'.repeat(40),settings=xseCandidateSettings('m6.9-uat-r5-candidate1',node,core);
    assert.equal(xseCandidateSettings('','',''),null);
    const command=xseCandidateInstallCommand('https://panel.example.invalid','c'.repeat(64),12,7,settings,'0.0.0.0');
    assert.ok(command.includes('/'+node+'/deploy/snell/install-snell.sh'));
    assert.ok(command.includes("--candidate-tag 'm6.9-uat-r5-candidate1'")&&command.includes("--network-listen-ip '0.0.0.0'"));
    assert.throws(()=>xseCandidateSettings('latest',node,core));
    assert.throws(()=>xseCandidateSettings('m6.9-uat-r5-candidate1','main',core));
    assert.throws(()=>xseCandidateSettings('',node,core));
    for(const ip of ['127.0.0.1','169.254.10.1','224.0.0.1','256.0.0.1','1.2.3.04','0.1.2.3','localhost','0.0.0.0;true'])
        assert.throws(()=>xseNetworkIP(ip));
    assert.equal(xseNetworkIP('192.168.20.3'),'192.168.20.3');
});

test('normal-network wrapper uses explicit operator TLS policy only',()=>{
    assert.equal(xseTLSBackend('',''),null);
    const tls=xseTLSBackend('44443','tls.example.invalid');
    assert.deepEqual(tls,{handshake_port:44443,sni:'tls.example.invalid'});
    const command=xseCandidateInstallCommand('https://panel.example.invalid','c'.repeat(64),12,7,
        xseCandidateSettings('m6.9-uat-r5-test','a'.repeat(40),'b'.repeat(40)),'0.0.0.0',tls);
    assert.ok(command.includes("--shadowtls-handshake-port 44443 --shadowtls-sni 'tls.example.invalid'"));
    assert.deepEqual(xseTLSBackend('443','tls.example.invalid'),{handshake_port:443,sni:'tls.example.invalid'});
    for(const [port,sni] of [['442','tls.example.invalid'],['444','tls.example.invalid'],['1023','tls.example.invalid'],['443','127.0.0.1'],['44443','127.0.0.1'],['44443','https://tls.example.invalid'],['44443','']])
        assert.throws(()=>xseTLSBackend(port,sni));
});
