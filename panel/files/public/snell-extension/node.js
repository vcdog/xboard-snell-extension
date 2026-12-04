'use strict';
(function(){
    const ORIGIN='https://cloud-test.ijeko.com', NATIVE='#/server/manage?xse-native=1';
    function id(v){const n=Number(v);if(!Number.isSafeInteger(n)||n<1)throw Error('资源 ID 无效');return n;}
    function parseRoute(origin,hash){
        if(origin!==ORIGIN||!/^#\/server\/manage\/?(?:\?|$)/.test(hash))return null;
        const q=new URLSearchParams(hash.split('?')[1]||'');
        if([...q.keys()].some(k=>!['xse-preview','machine','create'].includes(k))||q.get('xse-preview')&&q.get('xse-preview')!=='1')return null;
        if(q.getAll('machine').length>1||q.getAll('create').length>1)return null;
        try{return {machine:q.has('machine')?id(q.get('machine')):null,create:q.get('create')==='1'};}catch(_){return null;}
    }
    function traffic(u,d){
        // Native node counters are raw bytes. No inference from rate or grants.
        if(!/^\d+$/.test(String(u??''))||!/^\d+$/.test(String(d??'')))return '—';
        const n=BigInt(u)+BigInt(d);let unit=0,scale=1n;
        while(n>=scale*1024n&&unit<4){scale*=1024n;unit++;}
        if(!unit)return n+' B';
        const hundredths=(n*100n+scale/2n)/scale;
        return (hundredths/100n)+'.'+String(hundredths%100n).padStart(2,'0')+' '+['B','KB','MB','GB','TB'][unit];
    }
    function sinceReset(n){
        if(!Number.isSafeInteger(n.usage_reset_sequence)||n.usage_reset_sequence<1)return null;
        const fields=[n.traffic_upload,n.traffic_download,n.usage_baseline_upload,n.usage_baseline_download];
        if(fields.some(v=>!/^\d+$/.test(String(v??''))))return {value:'—',conflict:true};
        const [u,d,bu,bd]=fields.map(v=>BigInt(v));
        if(u<bu||d<bd)return {value:'—',conflict:true};
        return {value:traffic(u-bu,d-bd),conflict:false};
    }
    function normalize(native,snell){
        if(!Array.isArray(native)||!Array.isArray(snell))throw Error('节点列表格式异常');
        const seen=new Set();
        return [...native.map(n=>({id:id(n.id),name:String(n.name??''),type:String(n.type??''),machine:n.machine_id==null||Number(n.machine_id)===0?null:id(n.machine_id),host:String(n.host??''),port:String(n.port??''),internal:String(n.server_port??''),groups:(Array.isArray(n.group_ids)?n.group_ids:[]).map(id),rate:String(n.rate??''),online:n.online??null,metrics:n.metrics??null,visible:!!n.show,enabled:!!n.enabled,traffic:traffic(n.u,n.d),extension:false,sort:n.sort})),
            ...snell.map(n=>({id:id(n.node_id),name:String(n.name??''),type:'snell',machine:n.native_machine_id==null?null:id(n.native_machine_id),host:String(n.host??''),port:String(n.public_port??n.port??''),internal:String(n.port??''),groups:(n.group_ids??[]).map(id),rate:String(n.rate??''),online:n.runtime?.online_users??null,visible:!!n.published,traffic:traffic(n.traffic_upload,n.traffic_download),usage:sinceReset(n),extension:true,sort:n.sort,product:n}))].map(n=>{
                if(seen.has(n.id)||(!n.extension&&n.type==='snell'))throw Error('原生与 Snell 节点身份冲突');
                seen.add(n.id);return n;
            }).sort((a,b)=>(a.sort==null?Number.MAX_SAFE_INTEGER:Number(a.sort))-(b.sort==null?Number.MAX_SAFE_INTEGER:Number(b.sort))||a.id-b.id);
    }
    function eligible(scopes,machines){
        const active=new Set(machines.filter(m=>m.is_active===true).map(m=>id(m.id)));
        return scopes.filter(s=>s.kind==='machine'&&s.native_machine_id!=null&&s.enabled===true&&s.machine_admission_enabled===true&&active.has(id(s.native_machine_id)));
    }
    function filterRows(rows,query){
        const search=String(query.search??'').trim().toLowerCase();
        return rows.filter(n=>(!search||[n.id,n.name,n.host,n.port].some(v=>String(v).toLowerCase().includes(search)))&&(!query.type||n.type===query.type)&&(!query.machine||(query.machine==='independent'?n.machine===null:n.machine===Number(query.machine)))&&(!query.group||n.groups.includes(Number(query.group))));
    }
    function orderSnapshot(rows){
        const active=rows.filter(n=>!n.extension||n.product.state!=='retired');
        if(!active.length||active.length>1000)throw Error('排序目录数量超出范围');
        return active.map(n=>{
            const sort=n.sort==null?null:Number(n.sort);
            if(sort!==null&&!Number.isSafeInteger(sort))throw Error('节点排序值异常');
            return {id:id(n.id),type:n.type,sort,revision:n.extension?id(n.product.revision):null};
        });
    }
    function moveOrder(order,index,delta){
        if(!Number.isInteger(index)||![-1,1].includes(delta)||index<0||index>=order.length||index+delta<0||index+delta>=order.length)return order.slice();
        const result=order.slice();[result[index],result[index+delta]]=[result[index+delta],result[index]];return result;
    }
    function nativeSelection(rows,selection){
        const selected=[...selection].map(k=>rows.find(n=>n.id===k));
        if(!selected.length||selected.length>1000||selected.some(n=>!n||n.extension))throw Error('请选择纯原生节点，Snell 节点需独立操作');
        return selected.map(n=>n.id);
    }
    if(typeof module!=='undefined'&&module.exports){module.exports={parseRoute,traffic,sinceReset,normalize,eligible,filterRows,orderSnapshot,moveOrder,nativeSelection};return;}
    const dialog=document.getElementById('xse-node-preview');
    if(!dialog||location.origin!==ORIGIN)return;
    const $=n=>document.getElementById('xsen-'+n),form=$('form');
    let epoch=0,abort=null,busy=false,rows=[],machines=[],groups=[],scopes=[],page=1,sort=0,selection=new Set(),editing=null,copying=null,relocating=false,metadata=null,migrating=null,policyEditing=null,transportEditing=null,order=[];
    const live=()=>dialog.open&&parseRoute(location.origin,location.hash)!==null;
    const notice=s=>{$('notice').textContent=s;};
    async function request(route,data){
        if(!live()||!/^\/api\/v2\/[A-Za-z0-9_-]+$/.test(dialog.dataset.adminBase))throw Error('管理入口无效');
        let session;try{session=JSON.parse(localStorage.getItem('XBOARD_ACCESS_TOKEN')||'null');}catch(_){}
        if(!session||typeof session.value!=='string'||!/^Bearer [^\s]+$/.test(session.value)||(session.expire!=null&&(!Number.isFinite(Number(session.expire))||Number(session.expire)<=Date.now())))throw Error('管理员登录失效');
        const current=epoch;
        const r=await fetch(dialog.dataset.adminBase+route,{method:data===undefined?'GET':'POST',headers:{Authorization:session.value,Accept:'application/json','Content-Type':'application/json'},body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',redirect:'error',credentials:'same-origin',referrerPolicy:'no-referrer',signal:abort.signal});
        if(current!==epoch||!live())throw Error('管理页面已关闭');
        if(r.status===401||r.status===403){rows=[];machines=[];groups=[];scopes=[];selection.clear();resetEditor();closeOrder();render();throw Error('管理员登录失效或权限不足');}
        if(!r.ok)throw Error(r.status===409?'状态或版本冲突，请刷新核对':r.status===422?'参数校验失败':'请求失败 HTTP '+r.status);
        const json=await r.json();
        if(current!==epoch||!live())throw Error('管理页面已关闭');
        return json;
    }
    async function native(route){const r=await request(route);if(r.status!=='success'||!Array.isArray(r.data))throw Error('原生列表异常');return r.data;}
    const product=(path,data)=>request('/snell/product'+path,data);
    async function pages(path,key){
        let after=0,result=[];
        for(let i=0;i<10;i++){
            const r=await product(path+(path.includes('?')?'&':'?')+'after='+after+'&limit=100');
            if(!Array.isArray(r[key]))throw Error('列表格式异常');
            result.push(...r[key]);if(r.next_after===null)return result;
            const next=id(r.next_after);if(next<=after)throw Error('分页游标异常');after=next;
        }
        throw Error('Snell 目录超过预览加载上限');
    }
    function option(select,value,label,disabled=false){const o=document.createElement('option');o.value=String(value);o.textContent=label;o.disabled=disabled;select.append(o);}
    function options(select,values,all){
        const old=select.value;select.replaceChildren();option(select,'',all);
        for(const [v,label] of values)option(select,v,label);
        if([...select.options].some(o=>o.value===old))select.value=old;
    }
    async function refresh(){
        const [a,b,m,g,s]=await Promise.all([native('/server/manage/getNodes'),pages('/index','nodes'),native('/server/machine/fetch'),pages('/context?kind=group','items'),pages('/context?kind=scope','items')]);
        if(a.length>10000||m.length>1000)throw Error('原生目录超过安全加载范围');
        rows=normalize(a,b);machines=m;groups=g;scopes=s;selection=new Set([...selection].filter(k=>rows.some(n=>n.id===k)));
        options($('type'),[...new Set(rows.map(n=>n.type).concat('snell'))].sort().map(t=>[t,t==='snell'?'Snell':t]),'全部类型');
        options($('machine'),[['independent','独立部署'],...machines.map(m=>[id(m.id),m.name])],'全部服务器');
        options($('group'),groups.map(g=>[id(g.id),g.name]),'全部权限组');render();
    }
    function cell(tr,value){const td=document.createElement('td');td.textContent=String(value??'—');tr.append(td);return td;}
    function secondary(td,value){const s=document.createElement('small');s.className='xsen-muted';s.textContent=value;td.append(s);}
    function chip(td,value){const s=document.createElement('span');s.className='xsen-chip';s.textContent=value;td.append(s);}
    function button(td,name,fn){const b=document.createElement('button');b.type='button';b.textContent=name;b.addEventListener('click',()=>task(fn));td.append(b);}
    function selectedRows(){
        let result=filterRows(rows,{search:$('search').value,type:$('type').value,machine:$('machine').value,group:$('group').value});
        if(sort)result=result.slice().sort((a,b)=>sort*(a.id-b.id));
        const size=Number($('size').value),total=Math.max(1,Math.ceil(result.length/size));page=Math.min(total,Math.max(1,page));
        return {result,total,shown:result.slice((page-1)*size,page*size)};
    }
    function render(){
        const {result,total,shown}=selectedRows(),body=$('rows');body.replaceChildren();
        for(const n of shown){
            const tr=document.createElement('tr'),pick=cell(tr,'');const check=document.createElement('input');check.type='checkbox';check.checked=selection.has(n.id);check.setAttribute('aria-label','选择节点 '+n.id);check.addEventListener('change',()=>{check.checked?selection.add(n.id):selection.delete(n.id);updateCount();});pick.append(check);
            cell(tr,n.id);const visibility=cell(tr,'');
            const toggle=document.createElement('input');toggle.type='checkbox';toggle.setAttribute('role','switch');toggle.setAttribute('aria-label','显示节点 '+n.name);toggle.checked=n.visible;
            if(n.extension){
                const p=n.product;
                // Actual publication freshness and publication intent differ.
                toggle.disabled=!p.ingress_preview||p.state!=='enabled'||p.publication_enabled&&!p.published;
                toggle.addEventListener('change',()=>{toggle.checked=n.visible;task(()=>publication(n));});
                secondary(visibility,p.state+(p.publication_enabled&&!p.published?' · 发布待就绪':''));
            }else toggle.addEventListener('change',()=>{toggle.checked=n.visible;task(()=>setNativeVisibility(n));});
            visibility.prepend(toggle);
            const name=cell(tr,n.name);chip(name,n.type==='snell'?'Snell V'+n.product.version:n.type);
            if(n.extension){if(n.product.shadowtls?.enabled)chip(name,'Shadow-TLS V3 · 回环');for(const tag of n.product.tags??[])chip(name,tag);if(n.product.code)secondary(name,'自定义 ID: '+n.product.code);}
            const m=machines.find(m=>Number(m.id)===n.machine);
            const deployment=cell(tr,n.machine===null?'独立部署':m?.name??('SID:'+n.machine+'（记录不存在）'));
            if(n.extension){secondary(deployment,'xboard-node-snell');secondary(deployment,n.product.machine_admission_enabled===false?'接入关闭':'Scope '+n.product.scope_id);}
            else if(n.machine!==null){const age=Date.now()/1000-Number(m?.last_seen_at||0);secondary(deployment,!m||!m.is_active?'服务器不可用':Number(m.last_seen_at)>0&&age>=-5&&age<=120?'服务器在线':Number(m.last_seen_at)>0?'服务器离线':'从未上报');}
            const address=cell(tr,n.host+':'+n.port);secondary(address,'(内部端口 '+n.internal+')');
            const online=cell(tr,n.online===null?'—':n.online);
            const runtime=n.extension?n.product.runtime:null,metrics=n.extension?runtime?.metrics:n.metrics;
            if(runtime)secondary(online,runtime.connections+' 个连接 · 实际会话');
            if(n.extension&&n.product.shadowtls?.enabled){const obs=metrics?.applied_transport;const fresh=obs?.mode==='shadowtls-v3'&&obs.generation===n.product.shadowtls.generation&&metrics.kernel_status;secondary(online,fresh?'Shadow-TLS 已监听 · G'+obs.generation:'Shadow-TLS 已配置 · 监听待确认');if(fresh&&obs.outer){const o=obs.outer;secondary(online,'外层 '+o.active+' · 握手中 '+o.pending+' · 未完成 '+o.handshake_failed_total+'（本次监听）');}}
            if(metrics&&Number.isInteger(metrics.active_users)&&Number.isInteger(metrics.total_users)&&Number.isInteger(metrics.active_connections))
                secondary(online,'活跃 IP 用户 '+metrics.active_users+' / 授权 '+metrics.total_users+(n.extension?'':' · '+metrics.active_connections+' 个连接'));
            const rate=cell(tr,n.rate?Number(n.rate).toFixed(2)+' x':'—');if(n.extension&&n.product.rate_time_enable)secondary(rate,'分时倍率');
            const group=cell(tr,'');for(const gid of n.groups)chip(group,groups.find(g=>Number(g.id)===gid)?.name??('#'+gid));
            const usage=cell(tr,n.traffic);
            if(n.usage)secondary(usage,n.usage.conflict?'统计基线异常，待核对':'本期统计 '+n.usage.value);
            if(n.extension&&BigInt(n.product.transfer_enable??0)>0n)secondary(usage,'上限 '+traffic(n.product.transfer_enable,0)+(n.product.limit_reached?' · 已达上限':''));
            const actions=cell(tr,'');
            if(!n.extension){
                const a=document.createElement('a');a.href=NATIVE;a.textContent='原生编辑 ↗';actions.append(a);
                button(actions,n.enabled?'停用':'激活',()=>nativeOperation(n,n.enabled?'disable':'enable'));
                button(actions,'重置流量',()=>nativeOperation(n,'reset'));
                if(n.machine===null){button(actions,'复制',()=>nativeOperation(n,'copy'));button(actions,'删除',()=>nativeOperation(n,'delete'));}
            }
            else{
                const p=n.product;
                if(p.state==='draft')button(actions,'编辑',()=>openEditor(n));
                const pub=p.shadowtls_publication;if(pub?.available&&(pub.enabled||pub.ready))button(actions,pub.enabled?'取消回环订阅':'发布回环订阅',()=>transportPublication(n));
                if(p.shadowtls_available&&p.state!=='retired'&&(n.host==='127.0.0.1'||p.shadowtls?.enabled))button(actions,'Shadow-TLS 配置',()=>openTransport(n));
                if(p.state!=='retired')button(actions,'名称及标签',()=>openMetadata(n));
                if(n.machine!==null&&!p.ingress_preview&&['enabled','stopped'].includes(p.state))button(actions,'安全计费变更',()=>openPolicy(n));
                if(p.state!=='retired'&&Number.isSafeInteger(p.usage_reset_sequence)&&!n.usage?.conflict)button(actions,'重置统计',()=>resetUsage(n));
                if(n.machine!==null&&!p.ingress_preview&&p.state!=='retired'&&!p.shadowtls?.enabled){
                    button(actions,'复制',()=>openCopy(n,false));
                    if(p.state==='draft')button(actions,'迁移草稿',()=>openCopy(n,true));
                    else if(['enabled','stopped'].includes(p.state))button(actions,'迁移已使用节点',()=>openMigration(n));
                }
                if(['draft','stopped'].includes(p.state)){button(actions,'启用',()=>mutate(n,'enable'));button(actions,'退役',()=>mutate(n,'retire'));}
                if(p.state==='enabled'){button(actions,'停止',()=>mutate(n,'stop'));if(p.ingress_preview)button(actions,p.publication_enabled?'取消测试发布':'测试发布',()=>publication(n));}
            }
            body.append(tr);
        }
        $('page').textContent='第 '+page+' 页，共 '+total+' 页';
        $('first').disabled=$('prev').disabled=page===1;$('next').disabled=$('last').disabled=page===total;updateCount();
    }
    function updateCount(){
        const {result,shown}=selectedRows();$('count').textContent='已选择 '+selection.size+' 项，共 '+result.length+' 项';
        $('all').checked=shown.length>0&&shown.every(n=>selection.has(n.id));$('all').indeterminate=shown.some(n=>selection.has(n.id))&&!$('all').checked;
    }
    function resetEditor(){closeMetadata();closeMigration();closePolicy();closeTransport();editing=null;copying=null;relocating=false;form.reset();$('editor').hidden=true;$('list').hidden=false;$('copy-note').hidden=true;}
    function closeOrder(){order=[];$('order-editor').hidden=true;$('order-rows').replaceChildren();$('list').hidden=false;}
    function renderOrder(){
        const body=$('order-rows');body.replaceChildren();
        order.forEach((entry,i)=>{
            const n=rows.find(n=>n.id===entry.id),tr=document.createElement('tr');
            cell(tr,i+1);cell(tr,'#'+entry.id+' '+(n?.name??''));cell(tr,entry.type);
            const ops=cell(tr,'');
            for(const [label,delta] of [['上移',-1],['下移',1]]){
                const b=document.createElement('button');b.type='button';b.textContent=label;b.disabled=i+delta<0||i+delta>=order.length;
                b.addEventListener('click',()=>{if(!busy){order=moveOrder(order,i,delta);renderOrder();}});ops.append(b);
            }
            body.append(tr);
        });
    }
    async function editOrder(){
        await refresh();order=orderSnapshot(rows);$('list').hidden=true;$('order-editor').hidden=false;renderOrder();
    }
    async function saveOrder(){
        if(!order.length||!window.confirm('保存全部未退役节点的统一顺序？'))return;
        const expected=order.length,r=await product('/sort',{nodes:order});
        if(r.updated!==expected)throw Error('排序返回异常，请刷新核对');
        closeOrder();try{await refresh();notice('排序已保存');}catch(_){if(live())notice('排序已保存，列表刷新失败，请重新刷新。');}
    }
    async function setNativeVisibility(n){
        if(n.extension)throw Error('Snell 不能使用原生显隐接口');
        const current=(await native('/server/manage/getNodes')).find(row=>Number(row.id)===n.id&&row.type!=='snell');
        if(!current||!!current.show!==n.visible)throw Error('节点状态已变化，请刷新');
        const r=await request('/server/manage/update',{id:n.id,show:n.visible?0:1});
        if(r.status!=='success'||r.data!==true)throw Error('原生显隐操作失败');
        await refresh();notice('节点显隐已更新');
    }
    const nativeLabels={show:'显示',hide:'隐藏',enable:'激活',disable:'停用',reset:'重置流量',delete:'删除',copy:'复制'};
    async function nativeOperation(n,action){
        if(n.extension||!['enable','disable','reset','delete','copy'].includes(action))throw Error('请选择原生节点操作');
        if(!window.confirm(nativeLabels[action]+'原生节点 #'+n.id+'？'+(action==='reset'?'仅清零原生节点流量计数，不重置用户额度。':action==='delete'?'删除不可撤销。':'')))return;
        const current=(await native('/server/manage/getNodes')).find(row=>Number(row.id)===n.id&&row.type!=='snell');
        if(!current||!!current.enabled!==n.enabled||(current.machine_id==null?null:Number(current.machine_id))!==n.machine)throw Error('节点状态已变化，请刷新');
        if(['delete','copy'].includes(action)&&n.machine!==null)throw Error('请先解除服务器关联');
        const route={enable:'update',disable:'update',reset:'resetTraffic',delete:'drop',copy:'copy'}[action],data={id:n.id};
        if(action==='enable'||action==='disable')data.enabled=action==='enable';
        const r=await request('/server/manage/'+route,data);
        if(r.status!=='success'||r.data!==true)throw Error('原生节点操作失败');
        await refresh();notice('原生节点操作已完成');
    }
    async function batchVisibility(){
        const action=$('batch').value;
        if(action.startsWith('snell-'))return batchSnell(action.slice(6));
        if(!['show','hide','enable','disable','reset','delete'].includes(action))throw Error('请选择批量操作');
        const ids=nativeSelection(rows,selection),chosen=rows.filter(n=>ids.includes(n.id));
        if(action==='delete'&&chosen.some(n=>n.machine!==null))throw Error('请先解除所选节点的服务器关联');
        if(!window.confirm(nativeLabels[action]+'所选 '+ids.length+' 个原生节点？'+(action==='reset'?'仅清零节点流量计数，不重置用户额度。':action==='delete'?'删除不可撤销。':'')))return;
        const current=await native('/server/manage/getNodes');
        if(chosen.some(n=>!current.some(row=>Number(row.id)===n.id&&row.type!=='snell'&&
            (row.machine_id==null?null:Number(row.machine_id))===n.machine)))throw Error('节点目录已变化，请刷新');
        const data={ids};let route='batchUpdate';
        if(action==='show'||action==='hide')data.show=action==='show'?1:0;
        else if(action==='enable'||action==='disable')data.enabled=action==='enable';
        else route=action==='reset'?'batchResetTraffic':'batchDelete';
        const r=await request('/server/manage/'+route,data);
        if(r.status!=='success'||r.data!==true)throw Error('原生批量操作失败');
        selection.clear();await refresh();notice(action==='show'||action==='hide'?'批量显隐已更新':'原生批量操作已完成');
    }
    async function batchSnell(action){
        const chosen=[...selection].map(k=>rows.find(n=>n.id===k));
        if(!['enable','stop','retire'].includes(action)||!chosen.length||chosen.length>100||
            chosen.some(n=>!n?.extension||n.product.state==='retired'||(action==='retire'&&n.product.state==='enabled')))
            throw Error('请选择 1–100 个符合条件的 Snell 节点；退役前必须停止，不允许混合批量操作');
        if(!window.confirm(({enable:'启用',stop:'停止',retire:'退役'}[action])+' '+chosen.length+' 个 Snell 节点？全部成功或全部回滚，退役不代表结算完成。'))return;
        const payload=chosen.map(n=>({scope_id:id(n.product.scope_id),node_id:n.id,revision:id(n.product.revision)}));
        const r=await product('/state/batch',{action,nodes:payload});
        if(r.updated!==payload.length)throw Error('批量操作返回异常，请刷新核对');
        selection.clear();await refresh();notice('Snell 批量操作已完成');
    }
    function closeMigration(){migrating=null;$('migrate-editor').hidden=true;$('migrate-target').replaceChildren();}
    function openMigration(n){
        resetEditor();closeOrder();migrating=n;
        const target=$('migrate-target'),possible=rows.filter(x=>x.extension&&x.machine!==null&&x.machine!==n.machine&&x.product.state==='draft'&&!x.product.ingress_preview);
        for(const x of possible)option(target,x.id,'#'+x.id+' '+x.name+' · SID:'+x.machine);
        $('migrate-begin').disabled=!possible.length;
        $('migrate-editor').hidden=false;$('list').hidden=true;
        if(!possible.length)notice('没有目标草稿，请先使用复制功能');
    }
    $('migrate-cancel').addEventListener('click',()=>{if(!busy){closeMigration();$('list').hidden=false;}});
    $('migrate-begin').addEventListener('click',()=>task(async()=>{
        const source=migrating,target=rows.find(x=>x.id===Number($('migrate-target').value));
        if(!source||!target?.extension||target.product.state!=='draft'||target.machine===source.machine)throw Error('目标草稿已变化，请刷新');
        if(!window.confirm('暂停源 Machine 全部 Snell 节点并启动迁移维护？原生服务不受影响。'))return;
        await product('/maintenance/begin',{scope_id:id(source.product.scope_id),action:'migrate',source_node_id:source.id,source_revision:id(source.product.revision),
            target_scope_id:id(target.product.scope_id),target_node_id:target.id,target_revision:id(target.product.revision)});
        closeMigration();$('list').hidden=false;await refresh();notice('迁移维护已启动，请在源服务器详情中查看并完成');
    }));
    async function transportPublication(n){
        const p=n.product,v=p.shadowtls_publication;
        if(!v?.available||!Number.isSafeInteger(v.sequence)||v.sequence<0||(!v.enabled&&!v.ready))throw Error('发布就绪证据已变化，请刷新');
        if(!window.confirm(v.enabled?'取消该回环研发节点的订阅发布？':'仅向明确授权的本机研发用户发布测试订阅，不开放公网服务。确认？'))return;
        await product('/transport/publication',{scope_id:id(p.scope_id),node_id:id(p.node_id),revision:id(p.revision),expected_sequence:v.sequence,action:v.enabled?'unpublish':'publish'});
        await refresh();notice('回环订阅发布状态已更新');
    }
    function closeTransport(){transportEditing=null;$('transport-form').reset();$('transport-editor').hidden=true;}
    function configureTransport(){
        const f=$('transport-form').elements,on=f.shadowtls_enabled.checked;
        $('transport-fields').hidden=!on;
        for(const k of ['sni','handshake_port','target_port']){f[k].disabled=!on;f[k].required=on;}
        f.rotate_password.disabled=!on||!transportEditing?.shadowtls?.enabled;
        if(f.rotate_password.disabled)f.rotate_password.checked=false;
    }
    function openTransport(n){
        resetEditor();closeOrder();transportEditing=n.product;
        const p=transportEditing,s=p.shadowtls??{},f=$('transport-form').elements;
        $('transport-node').textContent='#'+n.id+' '+n.name;
        f.shadowtls_enabled.checked=!!s.enabled;f.sni.value=s.sni??'';f.handshake_port.value=s.handshake_port??'';f.target_port.value=s.target_port??'';
        $('transport-hint').textContent=p.state==='draft'?'草稿配置不会启动节点。':'已使用节点必须暂停该 Machine 全部 Snell 节点，完成排空和账单审计后在服务器详情确认。';
        configureTransport();$('list').hidden=true;$('transport-editor').hidden=false;
    }
    $('transport-form').elements.shadowtls_enabled.addEventListener('change',configureTransport);
    $('transport-cancel').addEventListener('click',()=>{if(!busy){closeTransport();$('list').hidden=false;}});
    $('transport-form').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const p=transportEditing;if(!p)throw Error('请重新选择节点');
        const f=$('transport-form').elements,on=f.shadowtls_enabled.checked;
        const payload={shadowtls_enabled:on,rotate_password:on&&f.rotate_password.checked};
        if(on){payload.sni=f.sni.value.trim();payload.handshake_port=id(f.handshake_port.value);payload.target_port=id(f.target_port.value);
            if(payload.handshake_port<1024||payload.target_port<1024||payload.handshake_port>65535||payload.target_port>65535||
                payload.handshake_port===payload.target_port||[payload.handshake_port,payload.target_port].includes(Number(p.port)))throw Error('请检查三个独立端口');}
        if(p.state==='draft'){
            await product('/transport/draft',{scope_id:id(p.scope_id),node_id:id(p.node_id),revision:id(p.revision),...payload});
            closeTransport();$('list').hidden=false;await refresh();notice('Shadow-TLS 草稿配置已保存');
        }else{
            if(!window.confirm('将暂停该 Machine 全部 Snell 节点；排空审计后才切换传输方式，原生服务不受影响。'))return;
            await product('/maintenance/begin',{scope_id:id(p.scope_id),source_node_id:id(p.node_id),source_revision:id(p.revision),action:'transport',...payload});
            closeTransport();$('list').hidden=false;await refresh();notice('传输变更维护已启动，请在服务器详情确认');
        }
    });});
    function closePolicy(){policyEditing=null;$('policy-form').reset();$('policy-editor').hidden=true;}
    function openPolicy(n){
        resetEditor();closeOrder();policyEditing=n.product;
        const e=$('policy-form').elements,p=policyEditing;
        $('policy-node').textContent='#'+n.id+' '+n.name;
        e.rate.value=p.rate;e.transfer_enable.value=p.transfer_enable??'0';e.rate_time_enable.checked=!!p.rate_time_enable;
        e.rate_time_ranges.value=(p.rate_time_ranges??[]).map(r=>r.start+'-'+r.end+','+r.rate).join('\n');
        $('list').hidden=true;$('policy-editor').hidden=false;
    }
    $('policy-cancel').addEventListener('click',()=>{if(!busy){closePolicy();$('list').hidden=false;}});
    $('policy-form').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const p=policyEditing;if(!p)throw Error('请重新选择节点');
        const fields=$('policy-form').elements,proposal=readBillingFields(fields);
        if(!window.confirm('将暂停本机全部 Snell 节点。只有账本排空及审计通过后才会应用新计费参数，原生节点不受影响。'))return;
        await product('/maintenance/begin',{scope_id:id(p.scope_id),source_node_id:id(p.node_id),source_revision:id(p.revision),action:'policy',rate:fields.rate.value,...proposal});
        closePolicy();$('list').hidden=false;await refresh();notice('计费变更维护已启动，请在服务器详情确认审计后应用');
    });});
    function closeMetadata(){
        metadata=null;$('meta-form').reset();$('meta-editor').hidden=true;
    }
    function openMetadata(n){
        resetEditor();closeOrder();metadata=n.product;
        const f=$('meta-form');f.elements.name.value=n.name;f.elements.tags.value=(metadata.tags??[]).join('\n');
        $('list').hidden=true;$('meta-editor').hidden=false;
    }
    $('meta-cancel').addEventListener('click',()=>{if(!busy){closeMetadata();$('list').hidden=false;}});
    $('meta-form').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const p=metadata;if(!p)throw Error('请重新选择节点');
        const f=$('meta-form'),tags=f.elements.tags.value.split(/\r?\n/).map(v=>v.trim()).filter(Boolean);
        if(tags.length>20||tags.some(t=>t.length>32)||new Set(tags).size!==tags.length)throw Error('标签数量、长度或重复项不符合要求');
        const r=await product('/metadata',{scope_id:id(p.scope_id),node_id:id(p.node_id),revision:id(p.revision),name:f.elements.name.value.trim(),tags});
        if(r.metadata_only!==true)throw Error('编辑返回异常，请刷新核对');
        closeMetadata();$('list').hidden=false;await refresh();notice('节点名称及标签已更新');
    });});
    function configureType(){
        const isSnell=form.elements.type.value==='snell';$('native-form').hidden=isSnell;$('snell-fields').hidden=!isSnell;
        for(const e of $('snell-fields').querySelectorAll('input,select,button'))e.disabled=!isSnell;
        if(isSnell){form.elements.machine.disabled=!!editing;form.elements.host.disabled=!!editing;form.elements.port.disabled=!!editing;mode();
            for(const k of ['rate','group_ids','version','code','transfer_enable','rate_time_enable','rate_time_ranges'])form.elements[k].disabled=!!copying;
            if(copying)form.elements.mode.disabled=true;
        }
    }
    function mode(){if(form.elements.version.value==='5')form.elements.mode.value='default';form.elements.mode.disabled=form.elements.version.value==='5';}
    async function openEditor(n=null,machine=null){
        closeOrder();resetEditor();editing=n?.product??null;form.elements.type.value='snell';form.elements.type.disabled=!!editing;
        const ms=form.elements.machine;ms.replaceChildren();option(ms,'','请选择服务器');
        for(const s of eligible(scopes,machines)){const m=machines.find(m=>Number(m.id)===Number(s.native_machine_id));option(ms,s.id,m.name+' · SID:'+m.id);}
        if(editing&&!Array.from(ms.options).some(o=>Number(o.value)===Number(editing.scope_id)))option(ms,editing.scope_id,editing.native_machine_id?'已绑定 SID:'+editing.native_machine_id:'已绑定独立 Scope');
        if(editing){ms.value=String(editing.scope_id);for(const k of ['name','rate','host','port','version','mode'])form.elements[k].value=String(editing[k]);fillAdvanced(editing);}
        else if(machine){const scope=eligible(scopes,machines).find(s=>Number(s.native_machine_id)===machine);if(scope)ms.value=String(scope.id);else notice('当前服务器尚未启用 Snell，请先在服务器管理中启用。');}
        const gs=form.elements.group_ids;gs.replaceChildren();
        for(const g of groups){option(gs,g.id,g.name);gs.lastElementChild.selected=!!editing?.group_ids.includes(Number(g.id));}
        $('native-create').href=machine?'#/server/machine?xse-native=1':NATIVE;
        $('editor-title').textContent=editing?'编辑节点 #'+editing.node_id:'添加节点';$('editor').hidden=false;$('list').hidden=true;configureType();
    }
    function fillAdvanced(p){
        form.elements.code.value=p.code??'';
        form.elements.transfer_enable.value=p.transfer_enable??'0';
        form.elements.rate_time_enable.checked=!!p.rate_time_enable;
        form.elements.rate_time_ranges.value=(p.rate_time_ranges??[]).map(r=>r.start+'-'+r.end+','+r.rate).join('\n');
    }
    function readBillingFields(e){
        const enabled=e.rate_time_enable.checked;
        const ranges=e.rate_time_ranges.value.split(/\r?\n/).map(s=>s.trim()).filter(Boolean).map(s=>{
            const m=s.match(/^(\d{2}:\d{2})-(\d{2}:\d{2}),(\d{1,3}(?:\.\d{1,2})?)$/);
            if(!m)throw Error('分时倍率格式错误，请使用 HH:MM-HH:MM,倍率');
            return {start:m[1],end:m[2],rate:m[3]};
        });
        if(!/^\d+$/.test(e.transfer_enable.value)||BigInt(e.transfer_enable.value)>9223372036854775807n)throw Error('流量上限字节数无效');
        if(enabled&&!ranges.length||!enabled&&ranges.length)throw Error('请核对分时倍率开关及时间段');
        return {transfer_enable:e.transfer_enable.value,rate_time_enable:enabled,rate_time_ranges:ranges};
    }
    function advanced(){return {code:form.elements.code.value.trim()||null,...readBillingFields(form.elements)};}
    async function openCopy(n,move){
        if(!n.extension||n.machine===null||n.product.ingress_preview||n.product.state==='retired'||move&&n.product.state!=='draft')throw Error('节点不支持此操作');
        await openEditor(null,n.machine);
        copying=n.product;relocating=move;form.elements.type.disabled=true;fillAdvanced(copying);form.elements.code.value='';
        form.elements.name.value=(n.name+(move?'（迁移）':'（副本）')).slice(0,100);
        form.elements.host.value=n.host;form.elements.port.value='';
        for(const k of ['rate','version','mode'])form.elements[k].value=String(copying[k]);
        for(const o of form.elements.group_ids.options)o.selected=copying.group_ids.includes(Number(o.value));
        if(move){for(const o of form.elements.machine.options)if(Number(o.value)===Number(copying.scope_id))o.disabled=true;form.elements.machine.value='';}
        $('editor-title').textContent=(move?'迁移未使用草稿 #':'复制节点 #')+n.id;
        $('copy-note').hidden=false;
        $('copy-note').textContent=move?'创建目标新草稿并原子退役原草稿；保留旧 ID 与历史证据。':'复制协议配置、倍率和权限组；新 ID、新凭证，不复制流量、授权或发布状态。';
        configureType();
    }
    async function resetUsage(n){
        const p=n.product;
        if(!p||p.state==='retired'||!Number.isSafeInteger(p.usage_reset_sequence)||p.usage_reset_sequence<0)throw Error('统计基线不可用');
        if(!window.confirm('重新统计 Snell 节点 #'+n.id+' 的后续流量？原始累计计数、用户额度和历史账单不会清零。'))return;
        const r=await product('/usage/reset',{scope_id:id(p.scope_id),node_id:n.id,revision:id(p.revision),expected_sequence:p.usage_reset_sequence});
        if(r.display_only!==true||r.usage_reset_sequence!==p.usage_reset_sequence+1)throw Error('统计重置返回异常，请刷新核对');
        await refresh();notice('统计基线已重置，累计计费不变');
    }
    async function mutate(n,action){
        const p=n.product;if(!window.confirm(({enable:'启用',stop:'停止',retire:'退役'}[action])+'节点 #'+n.id+'？保留历史账单，不代表流量已全部结算。'))return;
        await product('/state',{scope_id:id(p.scope_id),node_id:id(p.node_id),revision:id(p.revision),action});await refresh();notice('节点配置已更新');
    }
    async function publication(n){
        const p=n.product;if(!window.confirm('仅用于受控合成用户测试发布，继续？'))return;
        await product('/publication',{scope_id:id(p.scope_id),node_id:id(p.node_id),revision:id(p.revision),action:p.publication_enabled?'unpublish':'publish'});await refresh();notice('测试发布状态已更新');
    }
    async function task(fn){
        if(busy||!live())return;busy=true;const current=epoch;dialog.setAttribute('aria-busy','true');notice('');
        try{await fn();}catch(e){if(current===epoch&&live())notice(e instanceof Error?e.message:'操作失败');}
        finally{if(current===epoch){busy=false;dialog.removeAttribute('aria-busy');}}
    }
    form.addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        if(form.elements.type.value!=='snell')throw Error('请使用原生表单');
        const scope_id=id(form.elements.machine.value),p={scope_id,name:form.elements.name.value.trim(),rate:form.elements.rate.value,version:Number(form.elements.version.value),mode:form.elements.mode.value,group_ids:Array.from(form.elements.group_ids.selectedOptions,o=>id(o.value))};
        if(!p.name||!p.group_ids.length)throw Error('请填写名称和权限组');
        if(copying){
            if(!eligible(scopes,machines).some(s=>Number(s.id)===scope_id))throw Error('目标服务器未启用 Snell 接入');
            if(relocating&&scope_id===Number(copying.scope_id))throw Error('请选择不同的目标服务器');
            if(!window.confirm(relocating?'确认创建新草稿并退役旧草稿？':'确认复制为新的未激活草稿？'))return;
            await product('/copy',{source_scope_id:id(copying.scope_id),source_node_id:id(copying.node_id),source_revision:id(copying.revision),
                scope_id,name:p.name,host:form.elements.host.value.trim(),port:id(form.elements.port.value),relocate_draft:relocating});
        }else if(editing){Object.assign(p,advanced());p.node_id=id(editing.node_id);p.revision=id(editing.revision);await product('/edit',p);}
        else{
            if(!eligible(scopes,machines).some(s=>Number(s.id)===scope_id))throw Error('服务器未启用 Snell 接入，请刷新');
            p.host=form.elements.host.value.trim();p.port=id(form.elements.port.value);Object.assign(p,advanced());await product('/create',p);
        }
        resetEditor();try{await refresh();notice('草稿已保存');}catch(_){if(live())notice('草稿保存成功，但列表刷新失败；请勿重复提交。');}
    });});
    form.elements.type.addEventListener('change',configureType);form.elements.version.addEventListener('change',mode);
    $('add').addEventListener('click',()=>task(()=>openEditor(null,$('machine').value&&$('machine').value!=='independent'?id($('machine').value):null)));
    $('cancel').addEventListener('click',()=>{if(!busy)resetEditor();});
    $('refresh').addEventListener('click',()=>task(refresh));
    $('batch-run').addEventListener('click',()=>task(batchVisibility));
    $('sort-edit').addEventListener('click',()=>task(editOrder));
    $('order-save').addEventListener('click',()=>task(saveOrder));
    $('order-cancel').addEventListener('click',()=>{if(!busy)closeOrder();});
    for(const key of ['search','type','machine','group','size'])$(key).addEventListener(key==='search'?'input':'change',()=>{page=1;render();});
    $('sort-id').addEventListener('click',()=>{sort=sort===1?-1:1;page=1;render();});
    $('all').addEventListener('change',()=>{for(const n of selectedRows().shown)$('all').checked?selection.add(n.id):selection.delete(n.id);render();});
    for(const [key,fn] of [['first',()=>1],['prev',()=>page-1],['next',()=>page+1],['last',()=>selectedRows().total]])$(key).addEventListener('click',()=>{page=fn();render();});
    function disconnect(){epoch++;abort?.abort();abort=null;busy=false;dialog.removeAttribute('aria-busy');rows=[];machines=[];groups=[];scopes=[];selection.clear();page=1;sort=0;resetEditor();closeOrder();$('batch').value='';$('rows').replaceChildren();notice('');}
    function sync(){
        const route=parseRoute(location.origin,location.hash);
        if(!route){if(dialog.open)dialog.close();disconnect();return;}
        if(dialog.open)dialog.close();disconnect();abort=new AbortController();dialog.showModal();
        $('search').value='';$('type').value='';$('machine').value='';$('group').value='';
        task(async()=>{await refresh();if(route.machine&&[...$('machine').options].some(o=>o.value===String(route.machine))){$('machine').value=String(route.machine);render();}if(route.create)await openEditor(null,route.machine);});
    }
    dialog.addEventListener('cancel',e=>{e.preventDefault();location.hash=NATIVE;});
    window.addEventListener('hashchange',sync);window.addEventListener('pagehide',()=>{if(dialog.open)dialog.close();disconnect();});window.addEventListener('pageshow',e=>{if(e.persisted)sync();});sync();
})();
