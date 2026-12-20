// All visible native rows share one React Query request. Policy is never
// presented as proof of a running listener.
function XseNativeKernel({node,detail=false}){
    const id=Number(node.id),machine=Number(node.machine_id);
    const [pending,setPending]=H.useState(null),[busy,setBusy]=H.useState(false),[error,setError]=H.useState("");
    const enabled=node.type!=="snell"&&Number.isSafeInteger(machine)&&machine>0;
    const query=pC({queryKey:["xse-native-kernels"],enabled,staleTime:10000,refetchInterval:30000,retry:1,
        queryFn:async({signal})=>{
            const data=await window.xseNativeKernels(undefined,signal);
            if(!Array.isArray(data?.nodes))throw Error("内核运行状态不可用");
            return Object.fromEntries(data.nodes.map(row=>[row.node_id,row]));
        }});
    if(!enabled)return null;
    const row=query.isError?null:query.data?.[id];
    if(!row||row.machine_id!==machine)return Q.jsx("span",{className:"text-xs text-muted-foreground",
        children:query.isLoading?"读取中…":"内核未知"});
    const labels={auto:"自动选择",singbox:"强制 sing-box",xray:"强制 Xray"};
    const names={singbox:"sing-box",xray:"Xray"};
    const states={pending:"等待切换",unknown:"未上报",starting:"启动中",failed:"启动失败",disabled:"已停用",incompatible:"不兼容"};
    const running=row.state==="running"&&names[row.kernel];
    const warning=["failed","incompatible"].includes(row.state);
    const title="内核策略："+labels[row.mode]+(row.reported_at?" · 上报于 "+new Date(row.reported_at*1000).toLocaleString():"");
    const change=pending&&pending.revision===row.revision?pending.mode:null;
    async function apply(){
        if(!change||busy)return;
        setBusy(true);setError("");
        try{
            const saved=await window.xseNativeKernels({node_id:id,revision:row.revision,mode:change});
            if(saved?.mode!==change)throw Error();
        }catch{setError("保存未确认，请刷新重试")}
        finally{setPending(null);await query.refetch();setBusy(false)}
    }
    return Q.jsxs("div",{"data-xse-kernel":id,className:"flex items-center gap-1",onClick:e=>e.stopPropagation(),children:[
        Q.jsx(nKt,{variant:"outline",title,"aria-label":"运行内核 "+(running||states[row.state]||"未知"),
            className:"whitespace-nowrap font-mono text-[10px] "+(warning?"text-destructive":running?"text-foreground":"text-muted-foreground"),
            children:running||states[row.state]||"未知"}),
        !detail&&Q.jsxs("div",{className:"flex flex-col items-start gap-1",children:[
            Q.jsx("select",{"aria-label":"节点 "+id+" 内核策略",title,disabled:busy,value:change||row.mode,
                className:"rounded border bg-background text-xs text-foreground",style:{padding:"3px 1px",fontSize:"11px",width:"91px",maxWidth:"100%"},
                onChange:e=>{setError("");setPending(e.target.value===row.mode?null:{revision:row.revision,mode:e.target.value})},
                children:Object.entries(labels).map(([mode,label])=>Q.jsx("option",{value:mode,disabled:!row.allowed.includes(mode),children:label},mode))}),
            change&&Q.jsxs("div",{className:"space-y-1 text-xs",children:[
                Q.jsx("div",{className:"text-muted-foreground",children:"切换可能中断该节点连接"}),
                Q.jsxs("div",{className:"flex gap-1",children:[
                    Q.jsx(Lf,{type:"button",size:"sm",className:"h-7 px-2",disabled:busy,onClick:apply,children:busy?"保存中":"确认"}),
                    Q.jsx(Lf,{type:"button",size:"sm",variant:"outline",className:"h-7 px-2",disabled:busy,onClick:()=>setPending(null),children:"取消"})
                ]})
            ]}),
            error&&Q.jsx("span",{role:"alert",className:"text-xs text-destructive",children:error})
        ]})
    ]});
}
