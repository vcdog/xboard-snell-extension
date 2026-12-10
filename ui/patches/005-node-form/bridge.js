// P04.3.2 bridge: product-page authenticated request helper for the native
// node form. It also works on the native node-management route, where the
// retained product dialog is present but not open.
async function xseNodeRequest(path,data){
    if(!currentOrigin())throw Error('管理入口与当前环境不匹配');
    const response=await fetch(xseProductBase(dialog.dataset.apiBase)+path,{
        method:data===undefined?'GET':'POST',headers:{Authorization:xseReadAdminToken(window.localStorage),Accept:'application/json','Content-Type':'application/json'},
        body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',redirect:'error',credentials:'same-origin',referrerPolicy:'no-referrer'
    });
    if(!response.ok)throw Error(response.status===409?'状态或版本冲突，请刷新后重试':'Snell 节点请求失败 HTTP '+response.status);
    return response.json();
}
async function xseNodePages(kind){
    let after=0,items=[];
    for(let page=0;page<10;page++){
        const result=await xseNodeRequest('/context?kind='+encodeURIComponent(kind)+'&after='+after+'&limit=100');
        if(!result||!Array.isArray(result.items))throw Error('Snell '+kind+' 目录格式无效');
        items.push(...result.items);
        const next=xseNext(result.next_after,after);
        if(next===null)return items;
        after=next;
    }
    throw Error('Snell '+kind+' 目录超过安全加载范围');
}
window.xseRc2NodeResources=async()=>{
    const [machines,scopes]=await Promise.all([xseNodePages('machine'),xseNodePages('scope')]);
    if(!machines.every(row=>row&&row.id!=null&&typeof row.is_active==='boolean')||
       !scopes.every(row=>row&&row.id!=null&&typeof row.kind==='string'))throw Error('Snell 服务器目录格式无效');
    const context={machines,scopes};
    window.__xseRc2NodeContext=context;
    return context;
};
window.xseRc2NodeRequest=(path,data)=>{
    if(!/^\/(?:create|edit|metadata|transport\/draft|maintenance\/(?:begin|status|finish|cancel))(?:\?[^#]*)?$/.test(path))throw Error('Snell 节点接口无效');
    return xseNodeRequest(path,data);
};
window.xseRc2RefreshNodeResources=()=>window.dispatchEvent(new CustomEvent('xse-rc2-node-refresh'));
