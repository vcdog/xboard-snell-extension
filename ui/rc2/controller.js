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
