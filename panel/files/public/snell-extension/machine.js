'use strict';
/* Source-owned UAT workspace, not a modification of upstream React internals. */
(function(){
    const ORIGIN='https://cloud-test.ijeko.com';
    const NATIVE_ROUTE='#/server/machine?xse-native=1';
    const SNELL_INSTALL='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
    const isPreview=(origin,hash)=>origin===ORIGIN&&/^#\/server\/machine\/?(?:\?xse-preview=1)?$/.test(hash);
    function positive(value){
        const n=Number(value);
        if(!Number.isSafeInteger(n)||n<=0)throw Error('资源 ID 无效');
        return n;
    }
    function basePath(path){
        if(!/^\/api\/v2\/[A-Za-z0-9_-]+$/.test(path))throw Error('管理 API 路径无效');
        return path;
    }
    function adminToken(storage,now=Date.now()){
        let entry;
        try{entry=JSON.parse(storage.getItem('XBOARD_ACCESS_TOKEN')||'null');}
        catch(_){throw Error('管理员登录已失效，请重新登录');}
        if(!entry||typeof entry.value!=='string'||!/^Bearer [^\s]+$/.test(entry.value)||
            (entry.expire!=null&&(!Number.isFinite(Number(entry.expire))||Number(entry.expire)<=now)))
            throw Error('管理员登录已失效，请重新登录');
        return entry.value;
    }
    function nativeCommand(command,machineId,origin){
        if(origin!==ORIGIN||typeof command!=='string')throw Error('仅允许 UAT 安装命令');
        const m=/^curl -fsSL https:\/\/raw\.githubusercontent\.com\/cedar2025\/xboard-node\/dev\/install\.sh \| sudo bash -s -- --mode machine --panel 'https:\/\/cloud-test\.ijeko\.com' --token '[A-Za-z0-9]{32}' --machine-id ([1-9][0-9]*)$/.exec(command);
        if(!m||positive(m[1])!==positive(machineId))throw Error('原生安装命令与 UAT 面板或 Machine 不匹配，请检查原生 app_url；未显示凭证');
        return command;
    }
    function snellCommand(state,machineId,origin){
        if(origin!==ORIGIN||state.installer_url!==SNELL_INSTALL||positive(state.machine_id)!==positive(machineId)||
            !/^[a-f0-9]{64}$/.test(state.token||''))throw Error('Snell 安装凭证或面板版本不匹配');
        return "curl -fsSL '"+SNELL_INSTALL+"' | sudo bash -s -- --panel '"+ORIGIN+"' --token '"+state.token+
            "' --scope-id "+positive(state.scope_id)+" --machine-id "+positive(machineId);
    }
    function mergeNodes(native,snell){
        if(!Array.isArray(native)||!Array.isArray(snell))throw Error('关联节点格式无效');
        const seen=new Set(),out=[];
        for(const [rows,extension] of [[native,false],[snell,true]]){
            for(const n of rows){
                const id=positive(n.id);
                if(seen.has(id)||(!extension&&n.type==='snell')||(extension&&n.type!=='snell'))throw Error('关联节点边界冲突');
                seen.add(id);
                out.push({id,name:String(n.name??''),type:extension?'Snell':String(n.type??''),
                    address:String(n.host??'')+':'+String(n.port??''),
                    state:extension?(n.activated?'已激活':'草稿 / 已停止'):(n.enabled?'已启用':'已禁用')});
            }
        }
        return out;
    }
    if(typeof module!=='undefined'&&module.exports){module.exports={isPreview,positive,basePath,adminToken,nativeCommand,snellCommand,mergeNodes};return;}
    const dialog=document.getElementById('xse-machine-preview');
    if(!dialog||location.origin!==ORIGIN)return;
    const $=name=>document.getElementById('xsem-'+name);
    const form=$('form');
    let epoch=0,busy=false,controller=null,machines=[],selected=null,editing=null,editInitial=null,detailState=null;
    const notice=message=>{$('notice').textContent=message;};
    const live=()=>dialog.open&&isPreview(location.origin,location.hash);
    function clearSecret(){
        for(const key of ['native','snell']){
            $(key+'-value').value='';$(key+'-secret').hidden=true;
        }
        $('secrets').hidden=true;
    }
    function secret(kind,command){
        if(!live()||document.hidden)return;
        $(kind+'-value').value=command;$(kind+'-secret').hidden=false;$('secrets').hidden=false;
    }
    function resetEditor(){
        editing=null;editInitial=null;form.reset();$('editor').hidden=true;
    }
    function resetDetail(){
        selected=null;detailState=null;clearSecret();$('nodes').replaceChildren();$('detail').hidden=true;
        $('bootstrap').disabled=true;$('native-command').disabled=true;
    }
    function disconnect(){
        epoch++;controller?.abort();controller=null;busy=false;dialog.removeAttribute('aria-busy');
        machines=[];resetEditor();resetDetail();$('list').replaceChildren();$('count').textContent='';notice('');
    }
    function leave(){
        if(isPreview(location.origin,location.hash))location.hash=NATIVE_ROUTE;
        if(dialog.open)dialog.close();
        disconnect();
    }
    async function request(route,data){
        if(!live())throw Error('管理窗口已关闭');
        const current=epoch;
        const token=adminToken(window.localStorage);
        const response=await fetch(basePath(dialog.dataset.adminBase)+route,{
            method:data===undefined?'GET':'POST',headers:{Authorization:token,Accept:'application/json','Content-Type':'application/json'},
            body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',credentials:'same-origin',
            redirect:'error',referrerPolicy:'no-referrer',signal:controller.signal
        });
        if(current!==epoch||!live())throw Error('管理窗口已关闭');
        if(response.status===401||response.status===403){
            clearSecret();resetEditor();resetDetail();machines=[];$('list').replaceChildren();
            throw Error('管理员登录已失效或权限不足');
        }
        if(!response.ok)throw Error(response.status===409?'状态冲突，请刷新后确认':response.status===422?'参数校验失败':response.status===404?'接口未启用或资源不存在':'请求失败 HTTP '+response.status);
        const result=await response.json();
        if(current!==epoch||!live())throw Error('管理窗口已关闭');
        return result;
    }
    async function native(route,data){
        const result=await request('/server/machine/'+route,data);
        if(result.status!=='success'||!Object.prototype.hasOwnProperty.call(result,'data'))throw Error('原生接口返回异常');
        return result.data;
    }
    const snell=(route,data)=>request('/snell/product/machine/'+route,data);
    const date=value=>Number(value)>0?new Date(Number(value)*1000).toLocaleString():'尚未连接';
    function cell(tr,value){const td=document.createElement('td');td.textContent=String(value??'');tr.append(td);}
    function action(td,label,fn){
        const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',()=>task(fn));td.append(b);
    }
    function renderList(){
        const body=$('list');body.replaceChildren();$('count').textContent=machines.length+' 台服务器';
        for(const m of machines){
            const tr=document.createElement('tr');
            for(const v of [m.id,m.name,m.is_active?'启用':'禁用',m.servers_count??0,date(m.last_seen_at)])cell(tr,v);
            const td=document.createElement('td');
            action(td,'详情',()=>showDetail(m.id));
            action(td,'编辑',()=>showEditor(m));
            tr.append(td);body.append(tr);
        }
    }
    async function refresh(){
        const rows=await native('fetch');
        if(!Array.isArray(rows)||rows.length>1000)throw Error('服务器列表超过安全加载范围或格式无效');
        const ids=new Set();
        for(const row of rows){const id=positive(row.id);if(ids.has(id))throw Error('重复服务器 ID');ids.add(id);}
        machines=rows;renderList();
    }
    async function showEditor(machine=null){
        resetDetail();resetEditor();
        let s=null;
        if(machine)s=await snell('status?machine_id='+positive(machine.id));
        if(s&&positive(s.machine_id)!==positive(machine.id))throw Error('服务器状态不匹配');
        editing=machine?positive(machine.id):null;
        editInitial=machine?{active:!!machine.is_active,snell:!!s.snell_enabled}:null;
        form.elements.name.value=machine?.name??'';
        form.elements.notes.value=machine?.notes??'';
        form.elements.is_active.checked=machine?!!machine.is_active:true;
        form.elements.snell_enabled.checked=machine?!!s.snell_enabled:false;
        $('editor-title').textContent=machine?'编辑服务器 #'+editing:'新建服务器';
        $('editor').hidden=false;form.elements.name.focus();
    }
    function renderDetail(m,s,nodes){
        $('detail-title').textContent='#'+positive(m.id)+' · '+String(m.name);
        $('detail-state').textContent='服务器 '+(s.machine_active?'启用':'禁用')+' · Snell 扩展 '+(s.snell_enabled?'启用':'关闭');
        $('native-state').textContent='最近心跳：'+date(s.native_last_seen_at);
        const state={not_configured:'未配置',credential_disabled:'认证已禁用',never_seen:'尚未连接',online:'心跳在线',offline:'心跳离线'};
        $('snell-state').textContent=(state[s.snell_runtime_status]??'未知')+' · 最近心跳：'+date(s.snell_last_seen_at);
        $('scope').textContent='Scope：'+(s.scope_id??'未创建')+' · 接入：'+(s.admission_available?'允许':'关闭');
        $('bootstrap').disabled=s.bootstrap_rotation_available!==true;
        $('native-command').disabled=false;
        $('nodes').replaceChildren();
        for(const n of nodes){const tr=document.createElement('tr');for(const v of [n.id,n.name,n.type,n.address,n.state])cell(tr,v);$('nodes').append(tr);}
        $('detail').hidden=false;
    }
    async function showDetail(id,bootstrap=null){
        id=positive(id);resetEditor();resetDetail();selected=id;
        const m=machines.find(row=>Number(row.id)===id);
        if(!m)throw Error('服务器不在当前列表，请刷新');
        // Retain a newly issued one-time command even if a subsequent read fails.
        if(bootstrap?.token){
            $('detail-title').textContent='#'+id+' · '+String(m.name);
            $('detail-state').textContent='服务器已保存，正在读取最新状态';
            $('native-state').textContent='待刷新';$('snell-state').textContent='待刷新';$('scope').textContent='';
            $('detail').hidden=false;
            secret('snell',snellCommand(bootstrap,id,location.origin));
        }
        const [s,nodes]=await Promise.all([snell('status?machine_id='+id),native('nodes?machine_id='+id)]);
        if(positive(s.machine_id)!==id)throw Error('服务器状态不匹配');
        detailState=s;renderDetail(m,s,mergeNodes(nodes,s.nodes));
    }
    async function task(fn){
        if(busy||!live())return;
        busy=true;const current=epoch;dialog.setAttribute('aria-busy','true');notice('');
        try{await fn();}
        catch(e){if(epoch===current&&live())notice(e instanceof Error&&e.name!=='AbortError'?e.message:'操作未完成');}
        finally{if(epoch===current){busy=false;dialog.removeAttribute('aria-busy');}}
    }
    form.addEventListener('submit',e=>{
        e.preventDefault();task(async()=>{
            const payload={name:form.elements.name.value.trim(),notes:form.elements.notes.value,
                is_active:form.elements.is_active.checked,snell_enabled:form.elements.snell_enabled.checked};
            if(!payload.name)throw Error('请输入服务器名称');
            if(editing!==null)payload.id=editing;
            if(payload.snell_enabled&&!payload.is_active&&(!editInitial||!editInitial.snell))throw Error('首次启用 Snell 时需要启用服务器');
            if(editInitial&&((editInitial.active&&!payload.is_active)||(editInitial.snell&&!payload.snell_enabled))&&
                !window.confirm('将停止相应服务的新接入授权，历史结算仍保留。确定保存？'))return;
            clearSecret();
            const saved=await native('save',payload);
            let id;
            try{id=positive(saved.id);if(editing!==null&&id!==editing)throw Error('ID');}
            catch(_){resetEditor();throw Error('保存接口已返回成功但身份无法确认，请刷新，不要重复提交');}
            const bootstrap=saved.snell;
            resetEditor();
            // Add the saved identity to local view before refreshing, so a transient
            // list failure cannot lose a newly issued bootstrap credential.
            machines=machines.filter(row=>Number(row.id)!==id);
            machines.push({id,name:payload.name,notes:payload.notes,is_active:payload.is_active});
            renderList();
            try{
                await showDetail(id,bootstrap);
                await refresh();
                notice('服务器已保存');
            }catch(_){
                if(live())notice('服务器已保存，但详情或列表刷新失败。请刷新核对，勿重复创建。未使用的 Snell 凭证可安全重置。');
            }
        });
    });
    $('add').addEventListener('click',()=>task(()=>showEditor()));
    $('cancel').addEventListener('click',()=>{if(!busy)resetEditor();});
    $('refresh').addEventListener('click',()=>task(async()=>{resetDetail();resetEditor();await refresh();}));
    $('detail-close').addEventListener('click',()=>{if(!busy)resetDetail();});
    $('native-command').addEventListener('click',()=>task(async()=>{
        if(!selected||!detailState)throw Error('请先刷新详情');
        $('native-value').value='';$('native-secret').hidden=true;
        const r=await native('installCommand?id='+selected);
        secret('native',nativeCommand(r.command,selected,location.origin));
    }));
    $('bootstrap').addEventListener('click',()=>task(async()=>{
        if(!selected||detailState?.bootstrap_rotation_available!==true)throw Error('已使用凭证不能直接轮换');
        if(!window.confirm('旧的未使用 Snell Token 将失效，继续？'))return;
        $('snell-value').value='';$('snell-secret').hidden=true;
        const r=await snell('bootstrap-token',{machine_id:selected});
        secret('snell',snellCommand(r,selected,location.origin));
        notice('未使用的 Snell 凭证已轮换');
    }));
    for(const kind of ['native','snell'])$(kind+'-copy').addEventListener('click',()=>task(async()=>{
        const value=$(kind+'-value').value;
        if(!value)throw Error('没有可复制的命令');
        await navigator.clipboard.writeText(value);notice('已复制；请勿共享此凭证');
    }));
    $('clear').addEventListener('click',clearSecret);
    $('native').addEventListener('click',e=>{e.preventDefault();leave();});
    dialog.addEventListener('cancel',e=>{e.preventDefault();leave();});
    window.addEventListener('pagehide',()=>{if(dialog.open)dialog.close();disconnect();});
    window.addEventListener('pageshow',event=>{if(event.persisted)syncRoute();});
    document.addEventListener('visibilitychange',()=>{if(document.hidden)clearSecret();});
    function syncRoute(){
        if(isPreview(location.origin,location.hash)){
            if(!dialog.open){disconnect();controller=new AbortController();dialog.showModal();task(refresh);}
        }else if(dialog.open){dialog.close();disconnect();}
    }
    window.addEventListener('hashchange',syncRoute);
    syncRoute();
})();
