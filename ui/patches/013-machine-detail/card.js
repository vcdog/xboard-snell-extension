    // Shared Machine requests stay on the approved origin and out of browser caches.
    async function xseMachineRequest(path,data,signal){
        if(!currentOrigin())throw Error('管理入口与当前环境不匹配');
        const response=await fetch(xseProductBase(dialog.dataset.apiBase)+path,{
            method:data===undefined?'GET':'POST',signal,
            headers:{Authorization:xseReadAdminToken(window.localStorage),Accept:'application/json','Content-Type':'application/json'},
            body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',redirect:'error',credentials:'same-origin',referrerPolicy:'no-referrer'
        });
        if(path==='/force-retire'&&response.status===409){
            const error=await response.json().catch(()=>null);
            throw Error(typeof error?.message==='string'&&error.message?error.message:'服务器状态已变化，请刷新后重试');
        }
        if(!response.ok)throw Error('Snell 服务器请求失败 HTTP '+response.status);
        return response.json();
    }
    window.xseRc2MachineCredential=(machine,scope,signal)=>xseMachineRequest('/machine/credential',{machine_id:xsePositive(machine),scope_id:xsePositive(scope)},signal);
    window.xseRc2ReplaceMissingBootstrap=(machine,scope)=>xseMachineRequest('/machine/bootstrap-token',{machine_id:xsePositive(machine),missing_scope_id:xsePositive(scope)});
    window.xseRc2ForceRetireMachine=(machine,scope,name)=>xseMachineRequest('/force-retire',{
        machine_id:xsePositive(machine),scope_id:xsePositive(scope),confirm_name:name,acknowledge:true
    });
    window.xseRc2MachineHistory=async(machine,hours)=>{
        const id=xsePositive(machine);
        const d=await xseMachineRequest('/machine/history?machine_id='+id+'&range_hours='+xsePositive(hours));
        if(d.machine_id!==id||d.range_hours!==hours||!Array.isArray(d.samples))throw Error('负载历史不匹配');
        return d.samples.filter(x=>Number.isFinite(x.cpu_basis_points)).map(x=>({...x,cpu:x.cpu_basis_points/100}));
    };
    window.xseRc2MountMachine=(host,value,navigate,update=()=>{},nativeLoad)=>{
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
        card.append(el('small','两套心跳独立记录。任一已启用组件在线，服务器即显示在线。进程采样由 Snell 提供。'));host.replaceChildren(card);
        async function load(manual=false){
            if(ctrl.signal.aborted||refreshButton.disabled)return;
            refreshButton.disabled=true;
            if(manual){update(undefined);dl.replaceChildren();message.textContent='正在读取组件状态…';}
            try{
                const d=await xseMachineRequest('/machine/status?machine_id='+id,undefined,ctrl.signal);
                if(ctrl.signal.aborted)return;if(d.machine_id!==id)throw Error('服务器身份不匹配');
                dl.replaceChildren();defs(dl,machineEntries(d,nativeLoad));message.textContent='组件状态（只读）';update(d);
            }catch(e){if(!ctrl.signal.aborted){update(null);dl.replaceChildren();message.textContent='无法读取组件状态：'+(e.message||'未知错误');}}
            finally{if(!ctrl.signal.aborted)refreshButton.disabled=false;}
        }
        refreshButton.addEventListener('click',()=>load(true));load();
        const timer=setInterval(()=>{if(!document.hidden)load()},30000);
        return ()=>{clearInterval(timer);ctrl.abort();host.replaceChildren();};
    };
