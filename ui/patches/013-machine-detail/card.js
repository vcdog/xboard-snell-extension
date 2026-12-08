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
