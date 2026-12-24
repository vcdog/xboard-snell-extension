// P04.5: managed Snell row actions. Every mutation is revision-bound and
// refreshes the isolated product inventory; native rows never enter here.
function XseRc2NodeActionNotice(message){gE.error(message)}
// Reuse the exact native B5t dropdown primitives; never call B5t or its native write APIs.
function XseRc2NodeMenuItem({label,onSelect,disabled=false,danger=false,icon:Icon,reason=""}){
    return Q.jsxs($st,{className:danger?"cursor-pointer text-destructive focus:text-destructive":"cursor-pointer",disabled,onSelect,title:disabled?reason:undefined,"aria-label":disabled&&reason?label+"（"+reason+"）":label,children:[Icon&&Q.jsx(Icon,{className:"mr-2 size-4"}),Q.jsx("span",{children:label}),disabled&&reason&&Q.jsx("span",{className:"ml-auto max-w-[9rem] truncate pl-2 text-[10px] text-muted-foreground",children:reason})]});
}
function XseRc2NodeConfirm({action,onClose,onConfirm}){
    const info={
        publish:["发布 Snell 节点？","仅向符合原生权限组及客户端条件的用户发布。后端将重新检查授权就绪；发布意图保存后仍需最新 revision 的就绪确认。","确认发布"],
        unpublish:["取消订阅发布？","从新生成的订阅中隐藏此节点，不停止节点或清除计费数据。已获取的旧订阅不会立即失效。","确认取消发布"],
        reset:["重置本期流量？","开始新的流量统计周期，并按新周期重新计算节点流量上限。累计流量、用户账单与历史审计保留；迟到报告按实际结算时间计入新周期。","确认重置流量"],
        stop:["停止 Snell 节点？","停止接入后可再次启用；不会删除账单或审计证据。","确认停止"],
        enable:["启用 Snell 节点？","仅启用当前 revision 的节点，不改变发布状态。","确认启用"],
        retire:["退役 Snell 节点？","退役前必须先停止；保留账单与审计证据，不执行链式停止或硬删除。","确认退役"],
        detach:["取消关联 Snell 节点？","将先停止该节点并取消订阅发布。确认远端停止监听、待补报清空后才解除服务器关联。节点配置、历史流量、账单和去重记录会保留；离线或补报异常时继续等待。","确认取消关联"],
        rebind:["重新绑定原服务器？","此 Snell 节点将重新关联原服务器，保持停用和未发布。","确认重新绑定"],
        delete:["删除 Snell 节点？","将停止接入、取消订阅发布并从默认列表移除。账单、累计流量和审计历史会保留，已删除记录仍可从状态筛选查看。","确认删除"]
    }[action];
    if(!info)return null;
    return Q.jsx(iQt,{open:true,onOpenChange:open=>{if(!open)onClose()},children:Q.jsxs(sQt,{className:"sm:max-w-[425px]",children:[Q.jsxs(oQt,{children:[Q.jsx(lQt,{children:info[0]}),Q.jsx(cQt,{children:info[1]})]}),Q.jsxs(aQt,{children:[Q.jsx(uQt,{children:"取消"}),Q.jsx(dQt,{className:["retire","delete","detach"].includes(action)?ytt({variant:"destructive"}):undefined,onClick:onConfirm,children:info[2]})]})]})});
}
function XseRc2NodeDetails({node,onClose}){
    const traffic=XseRc2BigTraffic(node),detail=XseRc2NodeActionContract().detail(node),udp=XseRc2NodeActionContract().udpRelayView(node);
    return Q.jsx(htt,{open:true,onOpenChange:onClose,children:Q.jsxs(ptt,{className:"max-w-lg",children:[Q.jsxs(mtt,{children:[Q.jsx(_tt,{children:"Snell 节点详情"}),Q.jsx(vtt,{children:"只读信息，不显示凭证或密钥。UDP 中继可从节点操作菜单切换。"})]}),Q.jsxs("dl",{className:"grid grid-cols-2 gap-2 p-4 text-xs",children:[Q.jsx("dt",{children:"节点 ID"}),Q.jsx("dd",{children:detail.node_id}),Q.jsx("dt",{children:"Scope ID"}),Q.jsx("dd",{children:detail.scope_id}),Q.jsx("dt",{children:"Revision"}),Q.jsx("dd",{children:detail.revision}),Q.jsx("dt",{children:"协议"}),Q.jsx("dd",{children:`V${detail.version} · ${detail.mode}`}),Q.jsx("dt",{children:"状态"}),Q.jsx("dd",{children:detail.state}),Q.jsx("dt",{children:"归属"}),Q.jsx("dd",{children:node.association_state==="detached"?"未关联服务器":node.native_machine_id==null?"历史独立节点":`Machine ${node.native_machine_id}`}),Q.jsx("dt",{children:"UDP 请求"}),Q.jsx("dd",{children:udp.requested?"开启":"关闭"}),Q.jsx("dt",{children:"UDP 生效"}),Q.jsx("dd",{children:udp.active?"已生效":"未生效"}),Q.jsx("dt",{children:"UDP 能力"}),Q.jsx("dd",{children:udp.available?"可切换":udp.reason}),Q.jsx("dt",{children:"发布"}),Q.jsx("dd",{children:node.published?"已发布":node.publication_enabled?"发布待就绪":"未发布"}),Q.jsx("dt",{children:"运行"}),Q.jsx("dd",{children:node.runtime_observed?`在线用户 ${node.online}`:"未知"}),Q.jsx("dt",{children:"流量"}),Q.jsx("dd",{children:`累计 ${XseRc2FormatBytes(traffic.lifetime)} · 本期 ${traffic.observed==null?"冲突":XseRc2FormatBytes(traffic.observed)}`}),Q.jsx("dt",{children:"上限"}),Q.jsx("dd",{children:traffic.limit==="0"?"不限":XseRc2FormatBytes(traffic.limit)})]}),Q.jsx(ftt,{children:Q.jsx(Lf,{onClick:onClose,children:"关闭"})})]})});
}
function XseRc2NodeUdpRelay({node,onDone,onClose}){
    const contract=XseRc2NodeActionContract(),view=contract.udpRelayView(node),[enabled,setEnabled]=H.useState(view.requested),[busy,setBusy]=H.useState(false);
    async function submit(){
        if(busy||!view.canToggle||enabled===view.requested)return;
        setBusy(true);
        try{
            const plan=contract.udpRelay(node,enabled),result=await window.xseRc2NodeActionRequest(plan.path,plan.data);
            contract.response(result,node,"udp",undefined,enabled);
            gE.success(result.udp_relay_active===true?"UDP 中继请求已保存并生效":"UDP 中继请求已保存，等待节点生效");
            await onDone?.();onClose();
        }catch(error){XseRc2NodeActionNotice(error?.message||"UDP 中继设置失败，请刷新后重试")}
        finally{setBusy(false)}
    }
    const status=view.requested?(view.active?"请求开启 · 已生效":"请求开启 · 待生效"):"请求关闭 · 未生效";
    return Q.jsx(htt,{open:true,onOpenChange:onClose,children:Q.jsxs(ptt,{className:"max-w-md",children:[Q.jsxs(mtt,{children:[Q.jsx(_tt,{children:"UDP 中继高级设置"}),Q.jsx(vtt,{children:"只适用于托管 Snell V4/V5（可带 HTTP 混淆）及 plain V6；Shadow-TLS、解绑、历史和退役节点不支持。"})]}),Q.jsxs("div",{className:"space-y-3 p-4",children:[
        Q.jsxs("div",{className:"flex items-center justify-between gap-3",children:[Q.jsxs("div",{className:"min-w-0",children:[Q.jsx("p",{className:"text-sm font-medium",children:"允许 UDP 中继"}),Q.jsx("p",{className:"text-xs text-muted-foreground",children:view.canToggle?"请求状态与实际生效状态分开显示。":view.reason})]}),Q.jsx(oZt,{"aria-label":"允许 UDP 中继","data-xse-udp-switch":"true","aria-checked":enabled,checked:enabled,onCheckedChange:setEnabled,disabled:busy||!view.canToggle})]}),
        Q.jsxs("p",{"data-xse-udp-relay-status":"true",className:"text-xs text-muted-foreground",children:["当前：",status," · 能力：",view.available?"可切换":"不可用"]}),
        Q.jsx(ftt,{children:Q.jsxs(Q.Fragment,{children:[Q.jsx(Lf,{type:"button",variant:"outline",onClick:onClose,disabled:busy,children:"取消"}),Q.jsx(Lf,{type:"button",onClick:submit,disabled:busy||!view.canToggle||enabled===view.requested,children:busy?"保存中…":"保存"})]})})
    ]})]})});
}
function XseRc2NodeMetadata({node,onDone,onClose}){
    const [name,setName]=H.useState(node.name??""),[tags,setTags]=H.useState((node.tags??[]).join("\n")),[busy,setBusy]=H.useState(false);
    async function submit(event){event.preventDefault();if(busy)return;setBusy(true);try{const plan=XseRc2NodeActionContract().metadata(node,{name,tags:tags.split(/\n|,/).map(x=>x.trim()).filter(Boolean)});const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);XseRc2NodeActionContract().response(result,node,"metadata");gE.success("节点名称及标签已更新");onDone()}catch(error){XseRc2NodeActionNotice(error?.message||"节点元数据更新失败")}finally{setBusy(false)}}
    return Q.jsx(htt,{open:true,onOpenChange:onClose,children:Q.jsxs(ptt,{className:"max-w-md",children:[Q.jsxs(mtt,{children:[Q.jsx(_tt,{children:"编辑节点名称及标签"}),Q.jsx(vtt,{children:"已使用节点只能修改元数据；端点、倍率和协议不在此变更。"})]}),Q.jsxs("form",{onSubmit:submit,className:"space-y-3 p-4",children:[Q.jsx(u8e,{name:"name",value:name,onChange:e=>setName(e.target.value),required:true}),Q.jsx(aZt,{name:"tags",value:tags,onChange:e=>setTags(e.target.value),placeholder:"每行一个标签"}),Q.jsx(ftt,{children:Q.jsx(Lf,{type:"submit",disabled:busy,children:"保存"})})]})]})});
}
function XseRc2NodeCopy({node,onDone,onClose}){
    const [context,setContext]=H.useState(null),[loadError,setLoadError]=H.useState(""),[scope,setScope]=H.useState(""),[name,setName]=H.useState((node.name??"")+" copy"),[host,setHost]=H.useState(node.host??""),[port,setPort]=H.useState(String(node.port??"")),[busy,setBusy]=H.useState(false);
    H.useEffect(()=>{let live=true;const load=window.xseRc2NodeResources;if(typeof load!=="function")setLoadError("Snell 服务器目录桥尚未就绪");else load().then(value=>{if(live){setContext(value);setLoadError("")}}).catch(error=>{if(live)setLoadError(error?.message||"服务器目录加载失败")});return()=>{live=false}},[]);
    const selection=H.useMemo(()=>{try{const machines=Array.isArray(context?.machines)?context.machines:[],scopes=Array.isArray(context?.scopes)?context.scopes:[],eligible=XseRc2NodeContract().eligible(machines,scopes);return {targets:eligible.map(choice=>scopes.find(item=>Number(item.id)===Number(choice.scope_id))).filter(Boolean),error:""}}catch(error){return {targets:[],error:error?.message||"服务器目录无效"}}},[context]),targets=selection.targets,error=loadError||selection.error;
    async function submit(event){event.preventDefault();if(busy)return;setBusy(true);try{const target=targets.find(x=>String(x.id)===scope);const plan=XseRc2NodeActionContract().copy(node,target,{name,host,port});const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);XseRc2NodeActionContract().response(result,node,"copy",undefined,undefined,plan.data.scope_id);gE.success("已创建新的未启用草稿");onDone()}catch(error){XseRc2NodeActionNotice(error?.message||"复制失败，请刷新后重试")}finally{setBusy(false)}}
    return Q.jsx(htt,{open:true,onOpenChange:onClose,children:Q.jsxs(ptt,{className:"max-w-md",children:[Q.jsxs(mtt,{children:[Q.jsx(_tt,{children:"复制 Snell 节点"}),Q.jsx(vtt,{children:"只复制协议配置；不会复制凭证、流量、授权或发布状态。"})]}),Q.jsxs("form",{onSubmit:submit,className:"space-y-3 p-4",children:[error&&Q.jsx("p",{role:"alert",className:"text-sm text-destructive",children:error}),Q.jsxs("label",{children:["目标 Machine",Q.jsxs(yzt,{value:scope,onValueChange:setScope,disabled:Boolean(error)||!context,children:[Q.jsx(Czt,{children:Q.jsx(wzt,{placeholder:context?"请选择目标 Machine":"正在加载服务器目录"})}),Q.jsx(Nzt,{children:targets.map(x=>Q.jsx(Lzt,{value:String(x.id),children:`${x.name??"Machine"} · SID:${x.native_machine_id}`},x.id))})]})]}),Q.jsx(u8e,{name:"name",value:name,onChange:e=>setName(e.target.value),required:true}),Q.jsx(u8e,{name:"host",value:host,onChange:e=>setHost(e.target.value),required:true}),Q.jsx(u8e,{name:"port",type:"number",min:"1024",max:"65535",value:port,onChange:e=>setPort(e.target.value),required:true}),Q.jsx(ftt,{children:Q.jsx(Lf,{type:"submit",disabled:busy||!scope||Boolean(error),children:"创建草稿"})})]})]})});
}
function XseRc2NodeAction({node,refetch,inventoryFailed=false}){
    const [detail,setDetail]=H.useState(false),[metadata,setMetadata]=H.useState(false),[copy,setCopy]=H.useState(false),[udp,setUdp]=H.useState(false),[busy,setBusy]=H.useState(false),[confirmation,setConfirmation]=H.useState(null);
    const [rebindTarget,setRebindTarget]=H.useState(null),rebindLock=H.useRef(false);
    const {setEditingServer,setServerType,setIsOpen}=u4t();
    const contract=XseRc2NodeActionContract(),managed=node&&node.xseSnellManaged===true;
    if(!managed)return null;
    const refresh=()=>{window.xseRc2RefreshNodeResources?.()};
    const mutate=async action=>{if(busy)return;setBusy(true);try{const plan=contract.state(node,action);const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);contract.response(result,node,"state",undefined,action);gE.success(action==="enable"?"Snell 节点已启用":action==="stop"?"Snell 节点已停止":"Snell 节点已退役");refresh()}catch(error){XseRc2NodeActionNotice(error?.message||"节点状态操作失败，请刷新后重试")}finally{setBusy(false)}};
    const reset=async()=>{if(busy)return;setBusy(true);try{const sequence=Number(node.usage_reset_sequence??0),plan=contract.reset(node,sequence);const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);contract.response(result,node,"reset",sequence);gE.success("本期流量已重置；累计流量和用户账单未清零");refresh()}catch(error){XseRc2NodeActionNotice(error?.message||"本期流量重置失败，请刷新后重试")}finally{setBusy(false)}};
    const remove=async()=>{if(busy)return;setBusy(true);try{const plan=contract.delete(node);const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);contract.response(result,node,"state",undefined,"delete");gE.success("Snell 节点已删除，账单与历史记录已保留");refresh()}catch(error){XseRc2NodeActionNotice(error?.message||"节点删除失败，请刷新后重试")}finally{setBusy(false)}};
    async function rebind(){
        if(!rebindTarget||rebindLock.current||busy||inventoryFailed)return;
        rebindLock.current=true;setBusy(true);setRebindTarget(null);
        try{
            const {path,data}=contract.rebind(node,rebindTarget);
            const result=await window.xseRc2NodeActionRequest(path,data);
            contract.response(result,data,"rebind");
            gE.success("已重新绑定原服务器，节点保持停用且未发布");
        }catch(error){XseRc2NodeActionNotice(error?.message||"重新绑定失败，请刷新后重试")}
        finally{
            try{await refetch()}finally{rebindLock.current=false;setBusy(false)}
        }
    }
    const items=contract.menuState(node,{inventoryFailed}),callbacks={detail:()=>setDetail(true),edit:()=>{setServerType("snell");setEditingServer(XseRc2NormalizeNodeEditing(node));setIsOpen(true)},metadata:()=>setMetadata(true),copy:()=>setCopy(true),udp:()=>setUdp(true),reset:()=>setConfirmation("reset"),delete:()=>setConfirmation("delete"),stop:()=>setConfirmation("stop"),enable:()=>setConfirmation("enable"),retire:()=>setConfirmation("retire"),rebind:()=>setRebindTarget(node)};
    const labels={detail:"详情",edit:"编辑",metadata:"名称及标签",copy:"复制",udp:"UDP 中继",reset:"重置流量",delete:"删除",stop:"停止",enable:"启用",retire:"退役",rebind:"重新绑定原服务器"};
    const icons={detail:Wat,edit:olt,metadata:olt,copy:Mat,udp:clt,reset:ult,delete:Nlt,stop:clt,enable:clt,retire:Nlt,rebind:Jat};
    return Q.jsxs(Q.Fragment,{children:[
        Q.jsx("div",{className:"flex justify-center",children:Q.jsxs(Vst,{modal:false,children:[
            Q.jsx(Wst,{asChild:true,children:Q.jsx(Lf,{variant:"ghost",className:"h-8 w-8 p-0 hover:bg-muted","aria-label":"节点操作","data-xse-node-actions":"true",disabled:busy,children:Q.jsx(Fat,{className:"size-4"})})}),
            Q.jsx(Ust,{align:"end",className:"min-w-48",children:items.map(item=>item.key==="separator"?Q.jsx(Zst,{},"separator"+items.indexOf(item)):Q.jsx(XseRc2NodeMenuItem,{label:labels[item.key],icon:icons[item.key],danger:["stop","retire","delete"].includes(item.key),disabled:busy||item.disabled,onSelect:item.disabled?undefined:callbacks[item.key],reason:item.reason},item.key))})
        ]})}),
        confirmation&&Q.jsx(XseRc2NodeConfirm,{action:confirmation,onClose:()=>setConfirmation(null),onConfirm:()=>{const selected=confirmation;setConfirmation(null);selected==="reset"?reset():selected==="delete"?remove():mutate(selected)}}),
        rebindTarget&&Q.jsx(XseRc2NodeConfirm,{action:"rebind",onClose:()=>setRebindTarget(null),onConfirm:rebind}),
        detail&&Q.jsx(XseRc2NodeDetails,{node,onClose:()=>setDetail(false)}),udp&&Q.jsx(XseRc2NodeUdpRelay,{node,onClose:()=>setUdp(false),onDone:async()=>{setUdp(false);try{await refetch?.()}finally{refresh()}}}),metadata&&Q.jsx(XseRc2NodeMetadata,{node,onDone:()=>{setMetadata(false);refresh()},onClose:()=>setMetadata(false)}),copy&&Q.jsx(XseRc2NodeCopy,{node,onDone:()=>{setCopy(false);refresh()},onClose:()=>setCopy(false)})
    ]});
}

function XseRc2NodeVisibility({node,refetch,inventoryFailed=false}){
    const [pending,setPending]=H.useState(null),[busy,setBusy]=H.useState(false);
    const active=H.useRef(false),descriptionId=H.useId(),contract=XseRc2NodeActionContract(),view=contract.publicationView(node);
    const label=inventoryFailed?"数据不可确认":view.label;
    async function submit(){
        const selected=pending;setPending(null);
        if(!selected||active.current||inventoryFailed)return;
        active.current=true;setBusy(true);
        try{
            const plan=contract.publication(selected.node,selected.action);
            const result=await window.xseRc2NodeActionRequest(plan.path,plan.data);
            contract.response(result,selected.node,"publication",undefined,selected.action);
            gE.success(selected.action==="publish"?"发布意图已保存，等待最新授权就绪":"已取消订阅发布");
        }catch(error){XseRc2NodeActionNotice(error?.message||"发布状态操作失败，请刷新后重试")}
        finally{
            try{await refetch()}catch(error){XseRc2NodeActionNotice("发布状态刷新失败，请重试")}
            active.current=false;setBusy(false);
        }
    }
    return Q.jsxs("div",{className:"flex items-center",title:(busy?"处理中":label)+" · "+(inventoryFailed?"请先刷新 Snell 节点目录":view.reason),children:[
        Q.jsx(oZt,{checked:view.checked,disabled:busy||inventoryFailed||!view.canToggle,"aria-label":"订阅显隐","aria-describedby":descriptionId,"data-xse-publication-switch":"true",
            style:{backgroundColor:view.checked?sqt.snell:void 0},onCheckedChange:next=>{
                if(active.current||busy||inventoryFailed||!view.canToggle||next===view.checked)return;
                setPending({node,action:next?"publish":"unpublish"});
            }}),
        Q.jsx("span",{id:descriptionId,className:"sr-only","data-xse-publication-status":"true",children:busy?"处理中":label}),
        pending&&Q.jsx(XseRc2NodeConfirm,{action:pending.action,onClose:()=>setPending(null),onConfirm:submit})
    ]});
}
