// Native add form helpers: no secret persistence, no alternate Machine identity.
function XseRc2DefaultInstallOptions(){return {ip:"0.0.0.0",port:"",sni:""}}
// Reset only on a closed -> open transition, not in a post-render effect.
function XseRc2MachineOpenChange(current,next,only,setOpen,setEnabled,setOptions){
    if(next&&!current){setEnabled(only);setOptions(XseRc2DefaultInstallOptions())}
    setOpen(next);
}
function XseRc2PrepareInstall(values,options){
    if(!values.is_active)throw Error("启用 Snell 需要启用服务器");
    if(typeof window.xseRc2PrepareInstall!=="function")throw Error("Snell 安装入口尚未就绪");
    return window.xseRc2PrepareInstall(options);
}
function XseRc2CaptureCredential(result,id,install){
    if(!result||result.machine_id!==Number(id)||result.snell_enabled!==true)throw Error("Snell 服务器响应不匹配");
    if(result.token==null)return null;
    if(!/^[a-f0-9]{64}$/.test(result.token)||!Number.isSafeInteger(result.scope_id)||result.scope_id<=0)throw Error("Snell 凭证响应无效");
    let command=null;
    try{command=window.xseRc2InstallCommand(result,install)}catch(_){}
    return {token:result.token,command,machineId:result.machine_id,scopeId:result.scope_id};
}
function XseRc2InstallFields({enabled,onEnabled,locked=false,options,onOptions,busy=false,installOnly=false}){
    const field=(key,label,placeholder)=>Q.jsxs("label",{className:"block space-y-1 text-xs",children:[
        Q.jsx("span",{children:label}),
        Q.jsx(u8e,{name:"xse_"+key,value:options[key],placeholder,disabled:busy,onChange:e=>onOptions({...options,[key]:e.target.value})})
    ]},key);
    const toggle=()=>{if(!locked&&!busy)onEnabled(!enabled)};
    return Q.jsxs("div",{className:"space-y-3 rounded-lg border p-3",children:[
        !installOnly&&Q.jsxs("div",{className:"flex items-center justify-between gap-2",children:[
            Q.jsxs("div",{children:[Q.jsx("label",{className:"text-sm font-medium",children:"启用 Snell 扩展"}),Q.jsx("p",{className:"text-xs text-muted-foreground",children:"复用 Machine SID；独立部署 xboard-node-snell，不替换 xboard-node。"})]}),
            // This local option is intentionally not a Radix form control: no
            // hidden checkbox, synthetic bubbling click, or form registration.
            Q.jsx("button",{type:"button",role:"switch","aria-label":"启用 Snell 扩展","aria-checked":enabled,"data-xse-snell-switch":"true","data-state":enabled?"checked":"unchecked",disabled:locked||busy,
                className:"peer inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:bg-primary data-[state=unchecked]:bg-input",
                // Blurring the required name field can insert its validation
                // message above this control. Suppress mouse focus before the
                // dialog can move; the single activation stays in onClick so
                // mouse and keyboard paths share one toggle.
                onPointerDownCapture:e=>{if(e.pointerType==="mouse"&&e.button===0)e.preventDefault()},
                onClick:toggle,
                children:Q.jsx("span",{"aria-hidden":true,"data-state":enabled?"checked":"unchecked",className:"pointer-events-none block h-4 w-4 rounded-full bg-background shadow-lg ring-0 transition-transform data-[state=checked]:translate-x-4 data-[state=unchecked]:translate-x-0"})})
        ]}),
        enabled&&Q.jsxs(Q.Fragment,{children:[
            field("ip","监听 IPv4（候选安装器）","0.0.0.0"),
            field("port","Shadow-TLS 握手端口（可选）","443 远端 / 1024–65535 本地"),
            field("sni","TLS 证书域名（SNI）","例如 www.amazon.com"),
            Q.jsx("p",{className:"text-xs text-muted-foreground",children:"请确认防火墙及出口策略。原生组件安装命令与 Snell 命令独立，仅按需要执行。"})
        ]})
    ]});
}
function XseRc2CredentialDialog({credential,onClose}){
    H.useEffect(()=>{const clear=()=>{if(document.hidden)onClose()};if(credential)document.addEventListener("visibilitychange",clear);return()=>document.removeEventListener("visibilitychange",clear)},[credential,onClose]);
    if(!credential)return null;
    const copy=async value=>{try{await navigator.clipboard.writeText(value);gE.success("已复制")}catch(_){gE.error("复制失败，请手动复制")}};
    return Q.jsx(htt,{open:true,onOpenChange:open=>{if(!open)onClose()},children:Q.jsxs(ptt,{className:"max-w-lg",children:[
        Q.jsxs(mtt,{children:[Q.jsx(_tt,{children:"Snell 独立接入凭证"}),Q.jsx(vtt,{children:"SID "+credential.machineId+" · Scope "+credential.scopeId+"。请妥善保管，不要转发。"})]}),
        Q.jsx("code",{className:"break-all text-xs",children:credential.token}),
        Q.jsx(Lf,{type:"button",variant:"outline",onClick:()=>copy(credential.token),children:"复制 Snell 凭证"}),
        credential.command?Q.jsxs(Q.Fragment,{children:[Q.jsx("textarea",{readOnly:true,rows:5,className:"w-full rounded border bg-background p-2 font-mono text-xs",value:credential.command,"aria-label":"Snell 安装命令"}),Q.jsx(Lf,{type:"button",variant:"outline",onClick:()=>copy(credential.command),children:"复制 Snell 安装命令"})]}):Q.jsx("p",{role:"alert",children:"安装命令无法生成，请先安全保存本次凭证，不要重复创建服务器。"}),
        Q.jsx(ftt,{children:Q.jsx(Lf,{type:"button",onClick:onClose,children:"关闭并清除凭证"})})
    ]})});
}
