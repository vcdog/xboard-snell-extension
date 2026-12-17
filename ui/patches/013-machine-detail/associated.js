// Machine status is already refreshed by the component card. Keep its rows
// local to this detail view, outside the native machineNodes query cache.
function XseRc2AssociatedInventory(machineId,native,detail,nativeError){
    const nativeRows=(nativeError?[]:native??[]).filter(n=>String(n.type).toLowerCase()!=="snell");
    const seen=new Set(nativeRows.map(n=>Number(n.id)));
    const rows=[...nativeRows];
    let warning=nativeError?"原生节点读取失败，统计仅含已读取的节点。":"";
    const partial=()=>({rows:nativeRows,snell:0,native:nativeRows.length,
        warning:warning||"Snell 节点读取失败，统计仅含原生节点。请刷新组件状态。"});
    if(detail===undefined)return {rows,snell:0,native:rows.length,warning:warning||"正在读取 Snell 节点…"};
    if(detail?.machine_id!==Number(machineId)||!Array.isArray(detail.nodes))return partial();
    for(const n of detail.nodes){
        if(n?.state==="retired")continue;
        if(!Number.isSafeInteger(detail.scope_id)||detail.scope_id<1||n?.type!=="snell"||
            !Number.isSafeInteger(n.id)||n.id<1||seen.has(n.id)||typeof n.activated!=="boolean")return partial();
        seen.add(n.id);
        rows.push({...n,node_id:n.id,scope_id:detail.scope_id,enabled:n.activated});
    }
    return {rows,warning,native:nativeRows.length,snell:rows.length-nativeRows.length};
}
function XseRc2AssociatedManage({machineId,inventory,onNavigate,label}){
    const native=()=>onNavigate("/server/manage?machine_id="+machineId);
    const snell=()=>onNavigate("/server/snell?tab=nodes&machine="+machineId);
    const mixed=inventory.native>0&&inventory.snell>0;
    const trigger=Q.jsxs(Lf,{variant:"ghost",size:"sm",className:"h-8 gap-1 text-xs",
        onClick:mixed?undefined:inventory.snell?snell:native,"aria-label":label,
        children:[label,Q.jsx(gat,{className:"size-3.5"})]});
    return mixed?Q.jsxs(Vst,{modal:false,children:[
        Q.jsx(Wst,{asChild:true,children:trigger}),
        Q.jsxs(Ust,{align:"end",children:[
            Q.jsx(XseRc2NodeMenuItem,{label:"原生节点管理",onSelect:native}),
            Q.jsx(XseRc2NodeMenuItem,{label:"Snell 节点管理",onSelect:snell})
        ]})
    ]}):trigger;
}
function XseRc2AssociatedSnell({node,detail,onNavigate,refresh}){
    const [confirm,setConfirm]=H.useState(false),[busy,setBusy]=H.useState(false);
    const active=H.useRef(false);
    const action=node.enabled?"stop":"enable";
    const valid=Number.isSafeInteger(node.revision)&&node.revision>0&&
        (node.enabled?node.state==="enabled":["draft","stopped"].includes(node.state));
    const disabled=busy||!valid||!!detail.maintenance||(!node.enabled&&!detail.admission_available);
    const navigate=tab=>onNavigate("/server/snell?tab="+tab+"&machine="+detail.machine_id);
    async function apply(){
        setConfirm(false);
        if(active.current||disabled)return;
        active.current=true;setBusy(true);
        try{
            const contract=XseRc2NodeActionContract(),plan=contract.state(node,action);
            const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);
            contract.response(result,node,"state",undefined,action);
            gE.success(node.enabled?"Snell 节点已停止":"Snell 节点已启用");
        }catch(error){XseRc2NodeActionNotice(error?.message||"无法确认 Snell 节点状态，请刷新后重试")}
        finally{active.current=false;setBusy(false);refresh()}
    }
    return Q.jsxs("tr",{"data-xse-associated-snell":node.id,className:"border-b last:border-0",children:[
        Q.jsx("td",{className:"px-3 py-2 font-mono",children:Q.jsxs("button",{type:"button",className:"inline-flex items-center gap-1 text-left text-primary hover:underline",
            onClick:()=>navigate("nodes"),children:[Q.jsxs("span",{className:"text-muted-foreground",children:["#",node.id]}),node.name,Q.jsx(Bat,{className:"size-3"})]})}),
        Q.jsx("td",{className:"px-3 py-2",children:Q.jsxs("div",{className:"flex flex-wrap items-center gap-1",children:[
            Q.jsx(nKt,{variant:"outline",className:"whitespace-nowrap font-mono text-[10px]",style:{borderColor:sqt.snell,color:sqt.snell},
                children:[4,5,6].includes(node.version)?"Snell V"+node.version:"Snell"}),
            XseRc2SnellTransportBadge(node)
        ]})}),
        Q.jsxs("td",{className:"px-3 py-2 font-mono text-muted-foreground",children:[node.host,":",node.port]}),
        Q.jsxs("td",{className:"px-3 py-2 text-center",children:[
            Q.jsx(oZt,{checked:node.enabled,disabled,"aria-label":"启用 Snell 节点 "+node.name,
                onCheckedChange:next=>{if(!disabled&&next!==node.enabled)setConfirm(true)}}),
            confirm&&Q.jsx(XseRc2NodeConfirm,{action,onClose:()=>setConfirm(false),onConfirm:apply})
        ]}),
        Q.jsx("td",{className:"px-2 py-2 text-center",children:Q.jsx(Lf,{variant:"ghost",size:"icon",className:"size-7 text-muted-foreground",
            onClick:()=>navigate("maintenance"),title:"前往 Snell 配置维护","aria-label":"前往 Snell 配置维护",children:Q.jsx(olt,{className:"size-3.5"})})})
    ]});
}
