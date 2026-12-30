'use strict';
function xseProductBase(path){
    if(!/^\/api\/v2\/[A-Za-z0-9_-]+\/snell\/product$/.test(path))throw Error('管理 API 路径无效');
    return path;
}
function xsePositive(value){
    const n=Number(value);
    if(!Number.isSafeInteger(n)||n<=0)throw Error('无效的资源 ID');
    return n;
}
function xseNext(value,after){
    if(value===null)return null;
    const next=xsePositive(value);
    if(next<=after)throw Error('分页游标无效');
    return next;
}
function xseReadAdminToken(storage,now=Date.now()){
    const raw=storage.getItem('XBOARD_ACCESS_TOKEN');
    if(!raw)throw Error('Xboard 登录状态无效，请重新登录管理后台');
    let entry;
    try{entry=JSON.parse(raw);}catch(_){throw Error('Xboard 登录凭证格式无效，请重新登录');}
    if(!entry||typeof entry.value!=='string'||!entry.value.trim()||
       (entry.expire!==null&&entry.expire!==undefined&&(!Number.isFinite(Number(entry.expire))||Number(entry.expire)<=now)))
        throw Error('Xboard 登录已过期，请重新登录管理后台');
    return entry.value;
}
// The administrative origin comes from deployment configuration, not a
// mutable query parameter, remote API response or inferred Host header.
function xseHTTPSOrigin(value){
    const url=new URL(value);
    if(url.protocol!=='https:'||!url.hostname||url.username||url.password||
       url.pathname!=='/'||url.search||url.hash)throw Error('面板地址必须是 HTTPS 源地址');
    return url.origin;
}
function xseAdminAllowed(current,configured){
    try{return xseHTTPSOrigin(current)===xseHTTPSOrigin(configured);}catch(_){return false;}
}
function xseUATInstallerAllowed(origin){
    return xseAdminAllowed(origin,'https://cloud-test.ijeko.com');
}
function xseInstallCommand(installerUrl,panelUrl,token,scopeId,machineId){
    const installer=new URL(installerUrl),panel=new URL(panelUrl);
    if(installer.protocol!=='https:'||installer.hostname!=='raw.githubusercontent.com'||
       installer.pathname!=='/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh'||
       installer.search||installer.hash)throw Error('安装脚本地址无效');
    if(panel.protocol!=='https:'||!panel.hostname||panel.username||panel.password||
       (panel.pathname!==''&&panel.pathname!=='/')||panel.search||panel.hash)throw Error('面板地址必须是 HTTPS 域名');
    if(!xseUATInstallerAllowed(panel.origin))throw Error('此 UAT 安装入口仅允许连接 cloud-test.ijeko.com');
    if(!/^[a-f0-9]{64}$/.test(token))throw Error('Scope 凭证格式无效');
    const sid=xsePositive(scopeId),mid=xsePositive(machineId);
    const quote=value=>"'"+String(value).replace(/'/g,"'\\''")+"'";
    return 'curl -fsSL '+quote(installer.href)+' | sudo bash -s -- --panel '+quote(panel.origin)+
        ' --token '+quote(token)+' --scope-id '+sid+' --machine-id '+mid;
}
function xseCandidateSettings(tag,node,core){
    const values=[tag??'',node??'',core??''];
    if(values.every(v=>v===''))return null;
    if(!/^m6\.9-uat-r5-[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/.test(values[0])||
        !/^[a-f0-9]{40}$/.test(values[1])||!/^[a-f0-9]{40}$/.test(values[2]))throw Error('候选版本锁定信息无效');
    return {tag:values[0],node:values[1],core:values[2]};
}
function xseNetworkIP(ip){
    if(!/^(?:0|[1-9][0-9]{0,2})(?:\.(?:0|[1-9][0-9]{0,2})){3}$/.test(ip))throw Error('监听地址必须为 IPv4');
    const a=ip.split('.').map(Number);
    if(a.some(n=>n>255)||ip!=='0.0.0.0'&&(a[0]===0||a[0]===127||a[0]>=224||a[0]===169&&a[1]===254))throw Error('无效的网络监听地址');
    return ip;
}
function xseTLSBackend(port,sni){
    if(!port&&!sni)return null;
    const p=xsePositive(port);
    if((p!==443&&p<1024)||p>65535||typeof sni!=='string'||sni.length>253||!/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(sni)||/^[0-9.]+$/.test(sni))
        throw Error('请使用远端 443 或本地 1024–65535 端口及有效的 TLS 证书域名');
    return {handshake_port:p,sni};
}
function xseCandidateInstallCommand(panel,token,scopeId,machineId,settings,ip,tls=null){
    const pinned=xseCandidateSettings(settings.tag,settings.node,settings.core);
    if(!pinned||!/^[a-f0-9]{64}$/.test(token))throw Error('候选安装凭证无效');
    const origin=xseHTTPSOrigin(panel),sid=xsePositive(scopeId),mid=xsePositive(machineId);
    const address=xseNetworkIP(ip);
    const installer='https://raw.githubusercontent.com/vcdog/Xboard-Node/'+pinned.node+'/deploy/snell/install-snell.sh';
    const q=v=>"'"+String(v).replace(/'/g,"'\\''")+"'";
    const backend=tls?xseTLSBackend(tls.handshake_port,tls.sni):null;
    return 'curl -fsSL --proto =https '+q(installer)+' | sudo bash -s -- --panel '+q(origin)+
        ' --token '+q(token)+' --scope-id '+sid+' --machine-id '+mid+' --candidate-tag '+q(pinned.tag)+
        ' --expected-node '+q(pinned.node)+' --expected-core '+q(pinned.core)+' --network-listen-ip '+q(address)+
        (backend?' --shadowtls-handshake-port '+backend.handshake_port+' --shadowtls-sni '+q(backend.sni):'');
}
if(typeof module!=='undefined'&&module.exports)module.exports={xseProductBase,xsePositive,xseNext,xseInstallCommand,xseReadAdminToken,xseHTTPSOrigin,xseAdminAllowed,xseUATInstallerAllowed,xseCandidateSettings,xseNetworkIP,xseCandidateInstallCommand,xseTLSBackend};
if(typeof document!=='undefined')(()=>{
    const $=id=>document.getElementById('xse-product-'+id);
    const dialog=$('dialog'),launcher=$('open');if(!dialog||!launcher)return;
    const currentOrigin=()=>xseAdminAllowed(window.location.origin,dialog.dataset.panelUrl);
    const candidate=()=>xseCandidateSettings(dialog.dataset.candidateTag,dialog.dataset.candidateNode,dialog.dataset.candidateCore);
    const installerAvailable=()=>{try{return currentOrigin()&&(candidate()!==null||xseUATInstallerAllowed(window.location.origin));}catch(_){return false;}};
    function updateInstallerGate(){
        const allowed=installerAvailable();let normal=false;
        try{normal=candidate()!==null;}catch(_){}
        $('install-submit').disabled=!allowed;$('install-gate').hidden=allowed;
        $('network-install').hidden=!normal;$('tls-install').hidden=!normal;
    }
    let token='',epoch=0,busy=false,edit=null,resources={group:[],machine:[],scope:[]};
    const notice=message=>{$('notice').textContent=message;};
    const scope=$('scope'),form=$('node');
    const clearSecret=()=>{
        $('install-command').value='';$('install-box').hidden=true;
    };
    function disconnect(){
        epoch++;token='';busy=false;edit=null;clearSecret();scope.reset();form.reset();
        $('content').hidden=true;$('rows').replaceChildren();$('machine-rows').replaceChildren();$('notice').textContent='';
        $('advanced').open=false;resources={group:[],machine:[],scope:[]};choices();
    }
    async function request(path,data){
        if(!dialog.open||!currentOrigin())throw Error('管理入口与当前环境不匹配');
        token=xseReadAdminToken(window.localStorage);
        const current=epoch;
        const response=await fetch(xseProductBase(dialog.dataset.apiBase)+path,{
            method:data===undefined?'GET':'POST',
            headers:{Authorization:token,Accept:'application/json','Content-Type':'application/json'},
            body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',
            redirect:'error',credentials:'same-origin',referrerPolicy:'no-referrer'
        });
        if(current!==epoch||!dialog.open)throw Error('管理窗口已关闭');
        if(response.status===401||response.status===403){token='';$('content').hidden=true;clearSecret();throw Error('管理员登录已失效或没有权限，请重新登录');}
        if(!response.ok)throw Error(response.status===409?'状态或版本冲突，请刷新后重试':'请求失败 HTTP '+response.status);
        const result=await response.json();
        if(current!==epoch||!dialog.open)throw Error('管理窗口已关闭');
        return result;
    }
    async function pages(path,key){
        let after=0,items=[];
        for(let page=0;page<10;page++){
            const result=await request(path+(path.includes('?')?'&':'?')+'after='+after+'&limit=100');
            if(!Array.isArray(result[key]))throw Error('列表格式无效');
            items=items.concat(result[key]);
            const next=xseNext(result.next_after,after);
            if(next===null)return items;
            after=next;
        }
        throw Error('列表超过安全加载范围（1000条），请使用分页 API');
    }
    function option(select,value,label,disabled=false){
        const o=document.createElement('option');o.value=String(value);o.textContent=label;o.disabled=disabled;select.append(o);
    }
    function choices(){
        const ms=scope.elements.native_machine_id,ss=form.elements.scope_id,gs=form.elements.group_ids;
        const m=ms.value,s=ss.value,g=new Set(Array.from(gs.selectedOptions,o=>o.value));
        ms.replaceChildren();option(ms,'','请选择 Xboard Machine');
        for(const row of resources.machine)option(ms,row.id,row.id+' · '+row.name+(row.is_active?'':'（禁用）'),!row.is_active);
        ms.value=m;
        ss.replaceChildren();option(ss,'','请选择授权范围');
        for(const row of resources.scope)option(ss,row.id,row.id+' · '+row.name+(row.native_machine_id?' · Machine '+row.native_machine_id:' · 单节点'));
        if(edit&&!Array.from(ss.options).some(o=>Number(o.value)===edit.scope_id))
            option(ss,edit.scope_id,edit.scope_id+' · 已绑定');
        ss.value=s;
        gs.replaceChildren();
        for(const row of resources.group){option(gs,row.id,row.id+' · '+row.name);gs.lastElementChild.selected=g.has(String(row.id));}
    }
    function resetForm(){
        edit=null;form.reset();form.elements.scope_id.disabled=false;form.elements.host.disabled=false;form.elements.port.disabled=false;
        form.elements.ingress_preview.disabled=false;form.elements.network_mode.disabled=false;$('save').textContent='创建草稿';modeChanged();choices();
    }
    function modeChanged(){
        const v=form.elements.version.value;
        if(v==='5')form.elements.mode.value='default';
        form.elements.mode.disabled=v==='5';
    }
    function scopeChanged(){
        scope.elements.native_machine_id.disabled=false;
        scope.elements.native_machine_id.required=true;
    }
    function editDraft(row){
        $('advanced').open=true;resetForm();edit=row;
        for(const key of ['scope_id','name','host','port','version','mode','rate']){
            if(key==='scope_id'&&!Array.from(form.elements.scope_id.options).some(o=>Number(o.value)===row.scope_id))
                option(form.elements.scope_id,row.scope_id,row.scope_id+' · 已绑定');
            form.elements[key].value=String(row[key]);
        }
        for(const o of form.elements.group_ids.options)o.selected=row.group_ids.includes(Number(o.value));
        form.elements.scope_id.disabled=true;form.elements.host.disabled=true;form.elements.port.disabled=true;
        form.elements.ingress_preview.checked=!!row.ingress_preview;form.elements.ingress_preview.disabled=true;
        form.elements.network_mode.checked=!!row.network_mode;form.elements.network_mode.disabled=true;
        modeChanged();$('save').textContent='保存草稿';form.scrollIntoView({block:'nearest'});
    }
    function action(td,label,fn){
        const b=document.createElement('button');b.type='button';b.textContent=label;
        b.addEventListener('click',()=>task(fn,b));td.append(b);
    }
    function render(nodes){
        const body=$('rows');body.replaceChildren();
        for(const row of nodes){
            const tr=document.createElement('tr');
            for(const value of [row.node_id+' · '+row.name,(row.native_machine_id??'单节点')+' / '+row.scope_id,
                row.host+':'+row.port,'V'+row.version+' / '+row.mode+' / '+row.rate+(row.shadowtls?.enabled?' / Shadow-TLS v3':''),
                (row.group_ids??[]).map(id=>resources.group.find(g=>Number(g.id)===Number(id))?.name??('ID '+id)).join('、')||'—',
                (row.traffic_upload??'—')+' / '+(row.traffic_download??'—'),row.state+(row.network_mode?(row.published?' · 已发布':row.network_ready?' · 网络就绪':' · 网络模式'):'')+(row.ingress_preview?(row.published?' · 测试发布':row.ingress_ready_at?' · 曾就绪':' · 私网测试'):''), 
                row.last_snapshot_at?new Date(row.last_snapshot_at*1000).toLocaleString():'—']){
                const td=document.createElement('td');td.textContent=String(value);tr.append(td);
            }
            const td=document.createElement('td');
            const mutate=async operation=>{
                if(!window.confirm(operation+' 节点 '+row.node_id+'？此操作不代表已完成全部流量结算。'))return;
                await request('/state',{scope_id:row.scope_id,node_id:row.node_id,revision:row.revision,action:operation});
                resetForm();await refresh();
            };
            if(row.state==='draft')action(td,'编辑',()=>{editDraft(row);});
            if(row.state==='draft'&&row.network_mode&&row.shadowtls_available){
                action(td,row.shadowtls?.enabled?'关闭 Shadow-TLS':'配置 Shadow-TLS',async()=>{
                    const enabled=!row.shadowtls?.enabled;
                    let backend=null;
                    if(enabled){
                        const port=row.shadowtls_remote_sni?'443':window.prompt('本地 TLS 握手端口（须与服务器上报一致）','44443');if(port===null)return;
                        const sni=row.shadowtls_remote_sni||window.prompt('TLS 服务证书域名','');if(sni===null)return;
                        backend=xseTLSBackend(port,sni.trim());if(!backend)throw Error('必须明确指定 TLS 后端');
                    }else if(!window.confirm('关闭此未使用草稿的 Shadow-TLS？'))return;
                    await request('/transport/draft',{scope_id:row.scope_id,node_id:row.node_id,revision:row.revision,shadowtls_enabled:enabled,network_transport:true,...(backend??{})});
                    resetForm();await refresh();
                });
            }
            if(row.state==='draft'||row.state==='stopped')action(td,'启用',()=>mutate('enable'));
            if(row.state==='enabled')action(td,'停止',()=>mutate('stop'));
            if(row.state==='enabled'&&(row.ingress_preview||row.network_mode)){
                const operation=row.publication_enabled?'unpublish':'publish';
                action(td,row.network_mode?(row.publication_enabled?'取消订阅发布':'发布至订阅'):(row.publication_enabled?'取消测试发布':'测试发布'),async()=>{
                    if(!window.confirm(row.network_mode?'按原生权限组发布，要求节点已应用最新授权。继续？':'仅发布给合成测试用户，且要求短时就绪。继续？'))return;
                    await request('/publication',{scope_id:row.scope_id,node_id:row.node_id,revision:row.revision,action:operation});
                    resetForm();await refresh();
                });
            }
            if(row.state==='draft'||row.state==='stopped')action(td,'退役',()=>mutate('retire'));
            tr.append(td);body.append(tr);
        }
    }
    function renderMachineScopes(){
        const body=$('machine-rows');body.replaceChildren();
        const scopes=resources.scope.filter(row=>row.kind==='machine'&&row.native_machine_id);
        for(const row of scopes){
            const machine=resources.machine.find(item=>item.id===row.native_machine_id);
            const last=Number(row.last_seen||0),age=last?Math.max(0,Date.now()/1000-last):Infinity;
            const state=!machine||!machine.is_active?'Machine 已禁用':!row.enabled?'认证已停用':row.machine_admission_enabled===false?'Snell 接入已关闭':age<=60?'在线':'等待连接';
            const tr=document.createElement('tr');
            for(const value of [row.name,'Machine '+row.native_machine_id+' · '+(machine?.name||'未知'),'Scope '+row.id,state,last?new Date(last*1000).toLocaleString():'尚未连接']){
                const td=document.createElement('td');td.textContent=String(value);tr.append(td);
            }
            body.append(tr);
        }
    }
    async function refresh(){
        const [group,machine,scopes,nodes]=await Promise.all([
            pages('/context?kind=group','items'),pages('/context?kind=machine','items'),
            pages('/context?kind=scope','items'),pages('/index','nodes')
        ]);
        resources={group,machine,scope:scopes};choices();render(nodes);renderMachineScopes();
    }
    async function task(fn,button){
        if(busy)return;
        busy=true;const current=epoch;if(button)button.disabled=true;
        try{await fn();if(epoch===current)notice('操作完成');}
        catch(e){if(epoch===current)notice(e.message||'操作失败');}
        finally{if(epoch===current)busy=false;if(button)button.disabled=false;}
    }
    launcher.addEventListener('click',()=>{
        disconnect();dialog.showModal();
        task(async()=>{
            if(!currentOrigin())throw Error('管理入口与当前环境不匹配');
            token=xseReadAdminToken(window.localStorage);
            await refresh();$('content').hidden=false;scopeChanged();updateInstallerGate();
        });
    });
    $('close').addEventListener('click',()=>dialog.close());
    dialog.addEventListener('close',disconnect);
    document.addEventListener('visibilitychange',()=>{if(document.hidden)clearSecret();});
    scope.elements.native_machine_id.addEventListener('change',()=>{
        const machine=resources.machine.find(row=>row.id===Number(scope.elements.native_machine_id.value));
        if(machine&&!scope.elements.name.value.trim())scope.elements.name.value=machine.name;
    });
    form.elements.version.addEventListener('change',modeChanged);
    scope.addEventListener('submit',e=>{
        e.preventDefault();task(async()=>{
            clearSecret();
            // Do not create a scope or mint a one-time credential when this
            // deployment has no authorized installer.
            if(!installerAvailable())throw Error('当前环境没有已批准的安装器');
            const pinned=candidate();const listenIP=pinned?xseNetworkIP(scope.elements.network_listen_ip.value.trim()):null;
            const tls=pinned?xseTLSBackend(scope.elements.tls_port.value,scope.elements.tls_sni.value.trim()):null;
            const data={name:scope.elements.name.value.trim(),kind:'machine',
                native_machine_id:xsePositive(scope.elements.native_machine_id.value)};
            const result=await request('/scope/create',data);
            if(!/^[a-f0-9]{64}$/.test(result.token))throw Error('凭证返回异常');
            $('install-command').value=pinned?xseCandidateInstallCommand(window.location.origin,result.token,result.scope_id,data.native_machine_id,pinned,listenIP,tls):
                xseInstallCommand(dialog.dataset.installerUrl,window.location.origin,result.token,result.scope_id,data.native_machine_id);
            $('install-info').textContent='Machine ID '+data.native_machine_id+' · Scope ID '+result.scope_id+' · 安装后自动启动独立 Snell 服务';
            $('install-box').hidden=false;
            await refresh();form.elements.scope_id.value=String(result.scope_id);
        },e.submitter);
    });
    form.addEventListener('submit',e=>{
        e.preventDefault();task(async()=>{
            const data={scope_id:xsePositive(form.elements.scope_id.value),name:form.elements.name.value.trim(),
                version:Number(form.elements.version.value),mode:form.elements.mode.value,rate:form.elements.rate.value,
                group_ids:Array.from(form.elements.group_ids.selectedOptions,o=>xsePositive(o.value))};
            if(edit){data.node_id=edit.node_id;data.revision=edit.revision;await request('/edit',data);}
            else{data.host=form.elements.host.value.trim();data.port=xsePositive(form.elements.port.value);data.ingress_preview=form.elements.ingress_preview.checked;data.network_mode=form.elements.network_mode.checked;
                if(data.ingress_preview&&data.network_mode)throw Error('网络模式与私网实验模式互斥');await request('/create',data);}
            resetForm();await refresh();
        },e.submitter);
    });
    $('reset').addEventListener('click',resetForm);
    $('refresh').addEventListener('click',()=>task(refresh,$('refresh')));
    $('copy-command').addEventListener('click',()=>task(async()=>{if($('install-command').value)await navigator.clipboard.writeText($('install-command').value);},$('copy-command')));
    $('clear-command').addEventListener('click',()=>{clearSecret();});

    // Keep the extension entry beside the native "Add server" action. The
    // Xboard SPA may re-render this page, so reattach only when needed.
    let placeQueued=false;
    function placeLauncher(){
        placeQueued=false;
        const machinePage=/^#\/server\/machine(?:[/?]|$)/.test(String(location.hash||''));
        const preview=document.getElementById('xse-machine-preview');
        const previewRoute=preview&&/^#\/server\/machine\/?(?:\?xse-preview=1)?$/.test(String(location.hash||''));
        if(!machinePage||previewRoute||!currentOrigin()){
            launcher.hidden=true;
            if(launcher.parentElement!==document.body)document.body.append(launcher);
            if(dialog.open)dialog.close();
            return;
        }
        const target=Array.from(document.querySelectorAll('#root button'))
            .find(b=>b!==launcher&&['添加服务器','Addserver','AddServer'].includes((b.textContent||'').replace(/\s+/g,'')));
        if(!target||!target.parentElement){
            // Native UI wording/layout may change. Keep the same single
            // entry available in the Blade shell; no React bundle patch.
            if(launcher.parentElement!==document.body)document.body.append(launcher);
            launcher.classList.remove('xse-launch-inline');launcher.hidden=false;
            return;
        }
        if(launcher.parentElement!==target.parentElement||launcher.previousElementSibling!==target)
            target.insertAdjacentElement('afterend',launcher);
        launcher.classList.add('xse-launch-inline');
        launcher.hidden=false;
    }
    function queuePlaceLauncher(){
        if(placeQueued)return;placeQueued=true;
        window.requestAnimationFrame(placeLauncher);
    }
    const launcherObserver=new MutationObserver(queuePlaceLauncher);
    launcherObserver.observe(document.body,{childList:true,subtree:true});
    window.addEventListener('hashchange',queuePlaceLauncher);
    queuePlaceLauncher();
})();