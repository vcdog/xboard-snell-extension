// Separate API and controlled switch, outside the native settings form model.
function XseRc2WatchSettings(){
    const [state,setState]=H.useState(null),[busy,setBusy]=H.useState(false);
    const [error,setError]=H.useState(""),pending=H.useRef(null);
    async function sync(enabled){
        if(pending.current)return;
        const ctrl=new AbortController();
        pending.current=ctrl;
        const timeout=setTimeout(()=>ctrl.abort(),10000);
        if(enabled!==undefined)setBusy(true);
        try{
            const data=await window.xseRc2WatchSettings(enabled,ctrl.signal);
            if(pending.current!==ctrl)return;
            if(typeof data?.enabled!=="boolean"||typeof data.available!=="boolean"||
                typeof data.worker_ready!=="boolean"||
                (data.worker_ready&&(!Number.isInteger(data.connected_nodes)||data.connected_nodes<0))||
                (enabled!==undefined&&data.enabled!==enabled))throw Error();
            setState(data);setError("");
        }catch{
            if(pending.current===ctrl){
                setError(enabled===undefined?"读取失败，请刷新重试。":"保存未确认，请刷新核对。");
                setState(null);
            }
        }finally{
            clearTimeout(timeout);
            if(pending.current===ctrl){pending.current=null;setBusy(false)}
        }
    }
    H.useEffect(()=>{
        sync();
        const timer=setInterval(()=>{if(!document.hidden)sync()},15000);
        return ()=>{clearInterval(timer);pending.current?.abort();pending.current=null};
    },[]);
    const status=!state?"正在读取…":!state.available?"服务未配置，请先启用 Snell Watch":
        !state.worker_ready?"Watch 服务未就绪，节点使用 HTTPS 轮询":
        !state.enabled?"已关闭，节点使用 HTTPS 轮询":
        state.connected_nodes?"WSS 已连接 "+state.connected_nodes+" 个节点":"已开启，等待节点连接";
    return Q.jsxs("div",{className:"flex flex-row items-center justify-between gap-3 rounded-lg border p-4",children:[
        Q.jsxs("div",{className:"space-y-0.5",children:[
            Q.jsx("label",{htmlFor:"xse-watch-switch",className:"text-base font-medium",children:"Snell WSS 实时通知"}),
            Q.jsx("p",{className:"text-sm text-muted-foreground",children:"仅用于 xboard-node-snell。节点自动发现变更通知服务，授权、配置和账单仍通过 HTTPS 同步。"}),
            Q.jsx("p",{id:"xse-watch-status",role:error?"alert":"status",className:error?"text-sm text-destructive":"text-sm text-muted-foreground",children:error||(busy?"正在保存…":status)}),
            error&&Q.jsx(Lf,{type:"button",size:"sm",variant:"outline",onClick:()=>sync(),children:"刷新状态"})
        ]}),
        Q.jsx(oZt,{id:"xse-watch-switch","aria-describedby":"xse-watch-status","aria-label":"Snell WSS 实时通知",
            checked:state?.enabled??false,disabled:busy||!state?.available||(!state.enabled&&!state.worker_ready),
            onCheckedChange:sync})
    ]});
}
