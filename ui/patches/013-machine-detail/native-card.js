function XseRc2MachineCard({machineId,machineName,open,onNavigate,nativeLoad,t,onRetired}){
    const host=H.useRef(null),navigate=H.useRef(onNavigate);navigate.current=onNavigate;
    const [revision,refresh]=H.useReducer(n=>n+1,0);
    const [detail,setDetail]=H.useState();
    XseRc2Attach(()=>{
        if(!open){setDetail(undefined);return}
        if(host.current)return window.xseRc2MountMachine(host.current,machineId,path=>navigate.current(path),setDetail,nativeLoad);
    },[machineId,open,nativeLoad?.updated_at,revision]);
    return Q.jsxs(Q.Fragment,{children:[
        open&&detail?.scope_id&&detail.machine_id===Number(machineId)?Q.jsx(XseRc2SnellInstall,{detail,refresh},detail.scope_id):null,
        Q.jsx("div",{ref:host}),
        Q.jsx(M3t,{machineId,machineName,open,t,onNavigate,detail,onRetired,refreshDetail:()=>{setDetail(undefined);refresh()}})
    ]});
}
function XseRc2CanForceRetire(detail,machineId,nativeNodes,nativeError,now=Math.floor(Date.now()/1000)){
    const nativeSeen=detail?.native_last_seen_at,snellSeen=detail?.snell_last_seen_at;
    return !!detail&&detail.machine_id===Number(machineId)&&Number.isSafeInteger(detail.scope_id)&&detail.scope_id>0&&
        detail.snell_enabled===false&&Number.isSafeInteger(nativeSeen)&&nativeSeen>=0&&Number.isSafeInteger(snellSeen)&&snellSeen>0&&
        Math.max(nativeSeen,snellSeen)<now-300&&detail.maintenance===null&&Array.isArray(detail.nodes)&&detail.nodes.length===0&&
        !nativeError&&Array.isArray(nativeNodes)&&nativeNodes.length===0;
}
function XseRc2ForceRetire({detail,machineName,onRetired,refreshDetail}){
    const [open,setOpen]=H.useState(false),[name,setName]=H.useState(""),[busy,setBusy]=H.useState(false),lock=H.useRef(false);
    const matches=Boolean(machineName)&&name===machineName;
    function toggle(next){
        if(lock.current)return;
        setName("");setOpen(next);
    }
    async function submit(){
        if(!matches||lock.current)return;
        lock.current=true;setBusy(true);
        try{
            const result=await window.xseRc2ForceRetireMachine(detail.machine_id,detail.scope_id,name);
            if(result?.machine_id!==detail.machine_id||result.scope_id!==detail.scope_id||result.deleted!==true)
                throw Error("无法确认服务器已删除，请刷新状态");
        }catch(error){
            gE.error(error?.message||"强制退役失败，请刷新后重试");
            setOpen(false);refreshDetail();return;
        }finally{
            lock.current=false;setBusy(false);
        }
        setOpen(false);gE.success("服务器已强制退役并删除，历史账本已保留");onRetired();
    }
    return Q.jsxs(iQt,{open,onOpenChange:toggle,children:[
        Q.jsx(rQt,{asChild:true,children:Q.jsx(Lf,{type:"button",size:"sm",variant:"destructive",children:"强制退役并删除"})}),
        Q.jsxs(sQt,{className:"sm:max-w-[425px]",children:[
            Q.jsxs(oQt,{children:[
                Q.jsx(lQt,{children:"强制退役并删除服务器？"}),
                Q.jsx(cQt,{children:"未收到排空证明，无法确认服务器本地是否仍有未上报流量。历史账本将保留。此操作不可逆。"})
            ]}),
            Q.jsxs("label",{className:"space-y-2 px-4 text-sm sm:px-0",children:[
                Q.jsx("span",{className:"block break-all",children:"请输入服务器名「"+machineName+"」确认"}),
                Q.jsx(u8e,{value:name,onChange:event=>setName(event.target.value),autoComplete:"off",disabled:busy})
            ]}),
            Q.jsxs(aQt,{children:[
                Q.jsx(uQt,{disabled:busy,children:"取消"}),
                Q.jsx(Lf,{type:"button",variant:"destructive",className:"w-full sm:w-auto",disabled:busy||!matches,onClick:submit,children:"确认强制退役并删除"})
            ]})
        ]})
    ]});
}
function XseRc2SnellInstall({detail,refresh}){
    const [token,setToken]=H.useState(null),[busy,setBusy]=H.useState(false),[error,setError]=H.useState("");
    const [options,setOptions]=H.useState(XseRc2DefaultInstallOptions),pending=H.useRef(null);
    const ready=detail.credential_available&&detail.admission_available&&!detail.maintenance;
    const unused=detail.credential_storage_ready&&detail.bootstrap_rotation_available&&!detail.credential_available&&detail.admission_available&&!detail.maintenance;
    async function replaceUnused(){
        if(!unused||busy)return;
        setBusy(true);setError("");
        try{
            const result=await window.xseRc2ReplaceMissingBootstrap(detail.machine_id,detail.scope_id);
            if(result.machine_id!==detail.machine_id||result.scope_id!==detail.scope_id)throw Error();
            gE.success("已重新签发，请查看新的 Snell Token");
        }catch(_){gE.error("无法确认签发结果，请刷新组件状态")}
        finally{setBusy(false);refresh()}
    }
    const clear=H.useCallback(()=>{
        pending.current?.abort();pending.current=null;setToken(null);setBusy(false);setError("");
    },[]);
    H.useEffect(()=>{
        const visibility=()=>{if(document.hidden)clear()};
        document.addEventListener("visibilitychange",visibility);window.addEventListener("pagehide",clear);
        return ()=>{pending.current?.abort();document.removeEventListener("visibilitychange",visibility);window.removeEventListener("pagehide",clear)};
    },[clear]);
    H.useEffect(()=>{if(!ready)clear()},[ready,clear]);
    H.useEffect(()=>{if(token){const timer=setTimeout(clear,180000);return ()=>clearTimeout(timer)}},[token,clear]);
    async function reveal(){
        if(!ready||pending.current||document.hidden)return;
        const ctrl=new AbortController();pending.current=ctrl;setBusy(true);setError("");
        try{
            const result=await window.xseRc2MachineCredential(detail.machine_id,detail.scope_id,ctrl.signal);
            if(ctrl.signal.aborted||document.hidden)return;
            if(result.machine_id!==detail.machine_id||result.scope_id!==detail.scope_id||result.snell_enabled!==true||
                typeof result.token!=="string"||!/^[a-f0-9]{64}$/.test(result.token))throw Error();
            setToken(result.token);
        }catch(_){if(!ctrl.signal.aborted)setError("无法读取 Snell Token，请刷新组件状态后重试。")}
        finally{if(pending.current===ctrl){pending.current=null;setBusy(false)}}
    }
    const copy=async value=>{try{await navigator.clipboard.writeText(value);gE.success("已复制")}catch(_){gE.error("复制失败，请手动复制")}};
    const message=detail.maintenance?"维护期间暂停查看凭证。":!detail.admission_available?"请先启用服务器及 Snell 接入。":
        !detail.credential_storage_ready?"请先升级面板并完成 Snell 凭证迁移。":
        unused?"旧凭证未保存可查看的副本。仅在确认从未部署且凭证已丢失时重新签发。":
        "暂无可查看的凭证。已部署的组件下次成功拉取节点清单后，请刷新。若原组件无法启动且凭证丢失，需按维护流程轮换。";
    const visible=ready&&token;
    let command=null;
    if(visible)try{command=window.xseRc2InstallCommand({...detail,token},window.xseRc2PrepareInstall(options))}catch(_){}
    const block=value=>Q.jsx("code",{className:"block whitespace-pre-wrap break-all rounded-lg border bg-muted/50 p-3 font-mono text-xs",children:value});
    const button=(label,action)=>Q.jsx(Lf,{type:"button",size:"sm",variant:"outline",onClick:action,children:label});
    return Q.jsxs(s8e,{"data-xse-snell-install":true,children:[
        Q.jsx(o8e,{className:"pb-2",children:Q.jsx(a8e,{className:"text-sm",children:"xboard-node-snell 服务器 Token"})}),
        Q.jsxs(c8e,{className:"space-y-3",children:[
            Q.jsx("p",{className:"text-xs text-muted-foreground",children:"SID "+detail.machine_id+" · Scope "+detail.scope_id+" · "+(ready?"仅供 Snell 组件使用。查看后 3 分钟自动隐藏，安装命令也包含凭证。":message)}),
            visible&&block(token),
            unused&&Q.jsx(hQt,{title:"重新签发未使用的 Snell Token？",description:"旧 Snell Token 将立即失效。仅适用于从未上报且没有节点记录的服务器，原生 Token 保持不变。",onConfirm:replaceUnused,
                children:Q.jsx(Lf,{type:"button",size:"sm",variant:"outline",disabled:busy,children:"重新签发未使用的 Snell Token"})}),
            ready&&Q.jsxs("div",{className:"flex flex-wrap gap-2",children:[
                visible?button("隐藏 Snell Token",clear):busy?button("取消读取",clear):button("查看 Snell Token",reveal),
                visible&&button("复制 Snell Token",()=>copy(token))
            ]}),
            error&&Q.jsx("p",{role:"alert",className:"text-sm text-destructive",children:error}),
            Q.jsx("h4",{className:"border-t pt-3 text-sm font-semibold",children:"安装 xboard-node-snell"}),
            visible?Q.jsxs(Q.Fragment,{children:[
                Q.jsxs("details",{children:[Q.jsx("summary",{className:"cursor-pointer text-xs",children:"监听地址与可选 Shadow-TLS 参数"}),Q.jsx(XseRc2InstallFields,{installOnly:true,enabled:true,options,onOptions:setOptions})]}),
                command?block(command):Q.jsx("p",{role:"alert",children:"无法生成命令，请检查监听地址、TLS 参数及当前环境的安装器配置。"}),
                command&&button("复制 Snell 安装命令",()=>copy(command))
            ]}):Q.jsx("p",{className:"text-xs text-muted-foreground",children:"查看 Snell Token 后可复制本服务器专用安装命令。"})
        ]})
    ]});
}
