    // Catalog and capability work from the native form/list without opening the legacy dialog.
    async function xseMachineRequest(path,data){
        if(!currentOrigin())throw Error('管理入口与当前环境不匹配');
        const response=await fetch(xseProductBase(dialog.dataset.apiBase)+path,{
            method:data===undefined?'GET':'POST',
            headers:{Authorization:xseReadAdminToken(window.localStorage),Accept:'application/json','Content-Type':'application/json'},
            body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',redirect:'error',credentials:'same-origin',referrerPolicy:'no-referrer'
        });
        if(!response.ok)throw Error('Snell 服务器请求失败 HTTP '+response.status);
        return response.json();
    }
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
