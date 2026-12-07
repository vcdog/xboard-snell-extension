    // Runs within the RC1 product closure. Reuse its authenticated CRUD,
    // revision checks, install command handling and lifecycle operations.
    const tabs=['servers','nodes','monitor','billing','maintenance'];
    let activeTab='servers',contextMachine=null,owner=null;
    const all=sel=>Array.from(dialog.querySelectorAll(sel));
    const el=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=String(text);return n;};
    const stamp=v=>Number(v)>0?new Date(Number(v)*1000).toLocaleString():'—';
    const known=v=>v==null?'未知':String(v);
    const states={online:'在线',offline:'离线',never_seen:'从未上报',not_configured:'未部署',credential_disabled:'凭证停用'};
    function selectTab(name,force=false){
        if(!tabs.includes(name)||busy&&!force)return;
        if(name!=='servers')clearSecret();
        activeTab=name;
        for(const b of all('[data-xse-tab]')){const active=b.dataset.xseTab===name;b.setAttribute('aria-selected',String(active));b.tabIndex=active?0:-1;}
        for(const p of all('[data-xse-panel]'))p.hidden=p.dataset.xsePanel!==name;
        $('advanced').open=true;
    }
    for(const b of all('[data-xse-tab]'))b.addEventListener('click',()=>selectTab(b.dataset.xseTab));
    $('tabs').addEventListener('keydown',e=>{
        const i=tabs.indexOf(activeTab),j=e.key==='ArrowRight'?(i+1)%tabs.length:e.key==='ArrowLeft'?(i+tabs.length-1)%tabs.length:e.key==='Home'?0:e.key==='End'?tabs.length-1:-1;
        if(j<0||busy)return;e.preventDefault();selectTab(tabs[j]);all('[data-xse-tab]')[j].focus();
    });
    for(const b of all('[data-xse-refresh]'))b.addEventListener('click',()=>task(refresh,b));
    function row(body,values){const tr=el('tr');for(const v of values)tr.append(el('td',known(v)));body.append(tr);}
    function empty(body,n,message){if(body.childElementCount)return;const tr=el('tr'),td=el('td',message);td.colSpan=n;tr.append(td);body.append(tr);}
    function defs(host,entries){host.replaceChildren();for(const [k,v] of entries)host.append(el('dt',k),el('dd',known(v)));}
    function refill(select,items,label){const v=select.value;select.replaceChildren();option(select,'','请选择');for(const item of items)option(select,item.id,label(item));if([...select.options].some(o=>o.value===v))select.value=v;}
    function renderReadOnly(nodes){
        const body=$('monitor-rows');body.replaceChildren();
        for(const n of nodes.filter(n=>n.state!=='retired')){
            const r=n.runtime,m=r?.metrics;
            row(body,[n.node_id+' · '+n.name,'V'+n.version+' / '+n.mode,n.state,n.network_mode?(n.network_ready?'就绪':'未就绪'):'不适用',m?.kernel_status===true?'已上报运行':m?.kernel_status===false?'已上报停止':'未知',r?.online_users,r?.connections,stamp(r?.observed_at)]);
        }
        empty(body,8,'暂无托管节点');
        refill($('pending').elements.scope_id,resources.scope,s=>s.id+' · '+s.name);
        refill($('maintenance').elements.machine_id,resources.machine,m=>m.id+' · '+m.name);
        defs($('candidate'),[['候选 Tag',dialog.dataset.candidateTag||'未配置'],['Node SHA',dialog.dataset.candidateNode||'未配置'],['Core SHA',dialog.dataset.candidateCore||'未配置']]);
    }
    function prefillContext(){
        const note=$('context-note');note.hidden=contextMachine===null;
        if(contextMachine===null)return;
        const machine=resources.machine.find(m=>Number(m.id)===contextMachine);
        if(!machine){note.textContent='未找到来源服务器 SID:'+contextMachine+'，未自动选择。';return;}
        note.textContent='来源服务器：'+machine.name+' · SID:'+contextMachine+'。表单已预选可用关联资源，列表仍展示全部资源。';
        if(machine.is_active){scope.elements.native_machine_id.value=String(machine.id);scope.elements.name.value=machine.name;}
        const s=resources.scope.find(s=>s.kind==='machine'&&Number(s.native_machine_id)===contextMachine&&s.enabled&&s.machine_admission_enabled!==false);
        if(s){form.elements.scope_id.value=String(s.id);$('pending').elements.scope_id.value=String(s.id);}
        $('maintenance').elements.machine_id.value=String(machine.id);
    }
    $('monthly').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        $('monthly-result').textContent='';const f=e.target.elements,kind=f.kind.value,month=f.month.value;
        if(!['user','server'].includes(kind)||!/^\d{4}-(0[1-9]|1[0-2])$/.test(month))throw Error('查询条件无效');
        const id=xsePositive(f.id.value),d=await request('/monthly?'+new URLSearchParams({kind,id,month}),undefined,'native');
        $('monthly-result').textContent=month+' · '+(kind==='server'?'Snell 节点':'全协议用户')+' #'+id+' · 上传 '+known(d.upload)+' 字节 / 下载 '+known(d.download)+' 字节';
    },e.submitter);});
    $('pending').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const body=$('pending-rows');body.replaceChildren();$('pending-result').textContent='';
        const scope_id=xsePositive(e.target.elements.scope_id.value);
        const records=await request('/reconciliation/pending?'+new URLSearchParams({scope_id,after:0,limit:100}),undefined,'native');
        if(!Array.isArray(records))throw Error('待对账列表格式无效');
        for(const r of records)row(body,[r.node_id,r.report_id,r.reason,r.state,stamp(r.created_at)]);
        empty(body,5,'此查询未返回待审核记录');$('pending-result').textContent='本次 '+records.length+' 条（最多 100 条）';
    },e.submitter);});
    function machineEntries(d){
        const sample=d.snell_load,native=sample?.native_component;
        const cpu=v=>v==null?'未知':(Number(v)/100).toFixed(2)+'%';
        const rss=v=>v==null?'未知':(Number(v)/1048576).toFixed(1)+' MiB';
        return [['原生 Machine',d.machine_active?'已启用':'已禁用'],['Machine 记录心跳',stamp(d.native_last_seen_at)],
            ['xboard-node 进程采样',native==null?'未知':native.processes>0?'已观察到 '+native.processes+' 个进程':'未观察到进程'],
            ['xboard-node CPU / RSS',cpu(native?.cpu_basis_points)+' / '+rss(native?.rss_bytes)],
            ['xboard-node-snell 心跳',states[d.snell_runtime_status]||'未知'],['Snell Scope',d.scope_id??'未配置'],
            ['Snell 接入',d.admission_available?'允许':'未开放'],['承载 Snell 节点',Array.isArray(d.nodes)?d.nodes.length:'未知'],
            ['Snell 子进程数',known(sample?.child_processes)],['Snell CPU / RSS',cpu(sample?.component_cpu_basis_points)+' / '+rss(sample?.component_rss_bytes)],
            ['组件采样时间',stamp(sample?.observed_at)],['最近 Snell 心跳',stamp(d.snell_last_seen_at)],
            ['维护状态',d.maintenance?known(d.maintenance.state):'无待处理维护']];
    }
    $('maintenance').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const host=$('maintenance-result');host.replaceChildren();
        const id=xsePositive(e.target.elements.machine_id.value),d=await request('/machine/status?machine_id='+id);
        if(Number(d.machine_id)!==id)throw Error('服务器身份不匹配');
        const dl=el('dl');dl.className='xse2-definition';defs(dl,machineEntries(d));host.append(dl);
    },e.submitter);});
    function clearReadOnly(){
        for(const k of ['monitor-rows','pending-rows','candidate','maintenance-result'])$(k).replaceChildren();
        for(const k of ['monthly-result','pending-result','context-note'])$(k).textContent='';
        for(const k of ['monthly','pending','maintenance'])$(k).reset();
        $('pending').elements.scope_id.replaceChildren();$('maintenance').elements.machine_id.replaceChildren();
    }
    function unmount(){
        owner=null;contextMachine=null;
        // React removes its route host before passive effects are disposed.
        // Restore the retained element to its inert home before resetting.
        document.body.append(dialog);
        disconnect();clearReadOnly();if(dialog.open)dialog.close();
        dialog.classList.remove('xse2-page');
    }
    window.xseRc2Mount=(host,search)=>{
        if(!(host instanceof HTMLElement)||!currentOrigin())return ()=>{};
        if(owner)unmount();const key={};owner=key;disconnect();clearReadOnly();
        const q=new URLSearchParams(search||''),tab=tabs.includes(q.get('tab'))?q.get('tab'):'servers';
        try{if(q.has('machine'))contextMachine=xsePositive(q.get('machine'));}catch(_){contextMachine=null;}
        host.append(dialog);dialog.classList.add('xse2-page');dialog.show();selectTab(tab,true);
        task(async()=>{token=xseReadAdminToken(window.localStorage);await refresh();prefillContext();$('content').hidden=false;scopeChanged();updateInstallerGate();selectTab(tab,true);});
        return ()=>{if(owner===key)unmount();};
    };
    // Additive native Machine detail: read-only status, explicit scoped links.
    window.xseRc2MountMachine=(host,value,navigate)=>{
        if(!(host instanceof HTMLElement)||!currentOrigin())return ()=>{};
        let id;try{id=xsePositive(value);}catch(_){return ()=>{};}
        const ctrl=new AbortController(),card=el('article');card.className='xse2-card';card.append(el('h3','运行组件 · Snell 扩展'));
        const message=el('p','正在读取组件状态…');message.setAttribute('role','status');card.append(message);
        const dl=el('dl');dl.className='xse2-definition';card.append(dl);
        const actions=el('div');actions.className='xse2-actions';card.append(actions);
        const refreshButton=el('button','刷新');refreshButton.type='button';actions.append(refreshButton);
        for(const [tab,label] of [['servers','Snell 部署管理'],['nodes','Snell 节点管理'],['maintenance','配置维护']]){
            const b=el('button',label);b.type='button';b.addEventListener('click',()=>navigate('/server/snell?tab='+tab+'&machine='+id));actions.append(b);
        }
        card.append(el('small','独立组件心跳及承载节点，不修改原生在线判定。'));host.replaceChildren(card);
        async function load(){
            if(ctrl.signal.aborted)return;refreshButton.disabled=true;dl.replaceChildren();message.textContent='正在读取组件状态…';
            try{
                const admin=xseReadAdminToken(window.localStorage);
                const res=await fetch(xseProductBase(dialog.dataset.apiBase)+'/machine/status?machine_id='+id,{headers:{Authorization:admin,Accept:'application/json'},cache:'no-store',credentials:'same-origin',redirect:'error',referrerPolicy:'no-referrer',signal:ctrl.signal});
                if(!res.ok)throw Error('状态查询失败 HTTP '+res.status);
                const d=await res.json();if(ctrl.signal.aborted)return;if(Number(d.machine_id)!==id)throw Error('服务器身份不匹配');
                defs(dl,machineEntries(d));message.textContent='组件状态（只读）';
            }catch(e){if(!ctrl.signal.aborted)message.textContent='无法读取组件状态：'+(e.message||'未知错误');}
            finally{if(!ctrl.signal.aborted)refreshButton.disabled=false;}
        }
        refreshButton.addEventListener('click',load);load();
        return ()=>{ctrl.abort();host.replaceChildren();};
    };
    window.addEventListener('pagehide',()=>{if(owner)unmount();});
    launcher.hidden=true;
    window.dispatchEvent(new Event('xse-rc2-ready'));
