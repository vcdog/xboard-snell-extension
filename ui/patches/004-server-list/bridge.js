    // Catalog and capability work from the native form/list without opening the legacy dialog.
    window.xseRc2MachineCatalog=async()=>{
        let after=0,items=[];
        for(let page=0;page<10;page++){
            const result=await xseMachineRequest('/machine/catalog?after='+after+'&limit=100');
            if(!Array.isArray(result.items))throw Error('服务器目录格式无效');
            items.push(...result.items);
            const next=xseNext(result.next_after,after);
            if(next===null)return items;
            after=next;
        }
        throw Error('服务器目录超过安全加载范围');
    };
    window.xseRc2MachineCapability=(id,enabled)=>{
        if(typeof enabled!=='boolean')throw Error('Snell 开关无效');
        return xseMachineRequest('/machine/capability',{machine_id:xsePositive(id),snell_enabled:enabled});
    };
    window.xseRc2MachineTLS=(machine,action,sni)=>xseMachineRequest('/machine/tls-policy',{
        machine_id:xsePositive(machine.id),scope_id:xsePositive(machine.xseScopeId),
        revision:machine.xseTLS.revision,action,sni
    });
