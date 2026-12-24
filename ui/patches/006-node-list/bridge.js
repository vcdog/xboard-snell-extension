// P04.4: bounded, authenticated, Snell-only inventory. Never substitute
// `/server/manage/getNodes` data if the managed inventory is unavailable.
function xseNodeListId(value,label){
    const n=Number(value);if(!Number.isSafeInteger(n)||n<1)throw Error(label+' 无效');return n;
}
function xseNodeListCounter(value,label){
    const text=String(value??'0');if(!/^(?:0|[1-9]\d*)$/.test(text))throw Error(label+' 无效');return text;
}
function xseNodeListValidate(row){
    if(!row||typeof row!=='object')throw Error('Snell 节点目录格式无效');
    xseNodeListId(row.node_id,'节点 ID');xseNodeListId(row.scope_id,'Scope ID');xseNodeListId(row.revision,'节点版本');
    if(!['draft','enabled','stopped','retired'].includes(row.state)||![4,5,6].includes(Number(row.version))||
       !['default','unshaped'].includes(row.mode)||Number(row.version)!==6&&row.mode!=='default')throw Error('Snell 节点版本或状态无效');
    if(row.native_machine_id!==null&&row.native_machine_id!==undefined)xseNodeListId(row.native_machine_id,'服务器 ID');
    for(const [value,label] of [[row.udp_relay,'UDP 中继请求'],[row.udp_relay_active,'UDP 中继生效状态'],[row.udp_relay_available,'UDP 中继能力']])
        if(typeof value!=='boolean')throw Error(label+'格式无效');
    for(const [value,label] of [[row.traffic_upload,'上行流量'],[row.traffic_download,'下行流量'],[row.usage_baseline_upload,'上行基线'],[row.usage_baseline_download,'下行基线'],[row.transfer_enable,'流量上限']])xseNodeListCounter(value,label);
    if(!Array.isArray(row.group_ids)||new Set(row.group_ids.map(String)).size!==row.group_ids.length)throw Error('Snell 权限组目录无效');
    return row;
}
async function xseRc2NodeInventoryPage(after){
    if(!currentOrigin())throw Error('管理入口与当前环境不匹配');
    const response=await fetch(xseProductBase(dialog.dataset.apiBase)+'/index?after='+after+'&limit=100',{
        method:'GET',headers:{Authorization:xseReadAdminToken(window.localStorage),Accept:'application/json'},
        cache:'no-store',redirect:'error',credentials:'same-origin',referrerPolicy:'no-referrer'
    });
    if(!response.ok)throw Error('Snell 节点目录请求失败 HTTP '+response.status);
    return response.json();
}
window.xseRc2ServerNodeInventory=async()=>{
    let after=0,items=[],seen=new Set();
    for(let page=0;page<10;page++){
        const result=await xseRc2NodeInventoryPage(after);
        if(!result||!Array.isArray(result.nodes))throw Error('Snell 节点目录格式无效');
        for(const raw of result.nodes){
            const row=xseNodeListValidate(raw),id=Number(row.node_id);
            if(seen.has(id))throw Error('Snell 节点身份重复');
            seen.add(id);items.push(row);
        }
        const next=xseNext(result.next_after,after);
        if(next===null)return items;
        after=next;
    }
    throw Error('Snell 节点目录超过安全加载范围');
};

// Bounded read-only cache by actual Machine/Scope. No native metrics fallback.
const xseNodeMachineCache=new Map();
window.xseRc2NodeMachineStatus=(machine,scope)=>{
    const id=xseNodeListId(machine,'服务器 ID'),sid=xseNodeListId(scope,'Scope ID'),key=id+':'+sid;
    const old=xseNodeMachineCache.get(key);
    if(old&&(old.pending||Date.now()-old.at<15000))return old.promise;
    const entry={pending:true,at:0,promise:null};
    entry.promise=xseNodeRequest('/machine/status?machine_id='+id).then(data=>{
        if(!data||Number(data.machine_id)!==id||Number(data.scope_id)!==sid||!Array.isArray(data.nodes)||data.nodes.length>1000)throw Error('服务器监控身份不匹配');
        entry.pending=false;entry.at=Date.now();
        return {machine_id:id,scope_id:sid,snell_runtime_status:data.snell_runtime_status,snell_load:data.snell_load??null,nodes:data.nodes.map(n=>({id:n.id,revision:n.revision,activated:n.activated,runtime:n.runtime??null}))};
    }).catch(error=>{if(xseNodeMachineCache.get(key)===entry)xseNodeMachineCache.delete(key);throw error});
    xseNodeMachineCache.set(key,entry);
    if(xseNodeMachineCache.size>100)xseNodeMachineCache.delete(xseNodeMachineCache.keys().next().value);
    return entry.promise;
};
window.addEventListener('xse-rc2-node-refresh',()=>xseNodeMachineCache.clear());
