// P04.3.2: native node form additions.  The native form and qL path remain
// intact for every protocol except the explicitly selected Snell option.
function XseRc2NodeSchema(){
    return py({id:dy().optional().nullable(),xse_state:cy().default("new"),version:cy().default("6"),mode:cy().default("default"),
        obfs:cy().default(""),obfs_host:cy().default(""),shadowtls_enabled:uy().default(false),udp_relay:uy().default(false),udp_relay_active:uy().default(false),udp_relay_available:uy().default(false),sni:cy().default(""),handshake_port:cy().default(""),xse_remote:uy().default(false),xse_node_port:cy().default(""),xse_transport_available:uy().default(false)});
}
function XseRc2SnellFields({form:t,xseMachine}){
    const scope=window.__xseRc2NodeContext?.scopes?.find(s=>xseMachine&&Number(s.native_machine_id)===Number(xseMachine));
    const inherited=scope?.shadowtls_remote_sni;
    const v45=window.__xseRc2NodeContext?.v45===true,obfs=t.watch("obfs")||"",version=String(t.watch("version")||"6"),tls=Boolean(t.watch("shadowtls_enabled")),state=t.watch("xse_state")||"new",
        policyEditable=state==="new"||state==="draft",used=state==="enabled"||state==="stopped",
        transportEditable=Boolean(t.watch("id"))&&(state==="draft"||used)&&t.watch("xse_transport_available")===true,
        transportBlocked=version==="4"?"Snell V4 不支持 Shadow-TLS v3，请使用 V5 或 V6。":
            obfs==="http"?"HTTP 混淆与 Shadow-TLS v3 不能同时启用。":
            state==="new"?(!xseMachine?"请先选择绑定服务器。":!inherited?"服务器未上报远端握手能力。请检查配置或保存草稿后配置本地 TLS。":""):
            !transportEditable?"当前托管网络未开放 Shadow-TLS v3。请检查面板开关和节点的 TLS 握手服务。":"",
        listenPort=String(t.watch("xse_node_port")||""),handshake=String(t.watch("handshake_port")||""),remote=state==="new"?Boolean(inherited):t.watch("xse_remote")===true,collision=Boolean(listenPort&&handshake&&Number(listenPort)===Number(handshake)),
        udpRequested=t.watch("udp_relay")===true,udpActive=t.watch("udp_relay_active")===true,udpAvailable=window.__xseRc2NodeContext?.udp_relay_available===true,
        udpEligible=XseRc2NodeContract().udpRelayEligible({version,obfs,shadowtls_enabled:tls},{udp_relay_available:true}),udpEditable=policyEditable&&!used,
        udpReason=!udpAvailable?"面板开关未开放 UDP 中继。":tls?"Shadow-TLS 不支持 UDP 中继。":!udpEligible?"仅支持 V4/V5（可带 HTTP 混淆）及 plain V6。":used?"已使用节点请从节点操作中切换。":"";
    const udpStatus=!udpAvailable||!udpEligible?"不可用":udpRequested?(udpActive?"请求开启 · 已生效":"请求开启 · 待生效"):"请求关闭 · 未生效";
    H.useEffect(()=>{
        if(state==="new"&&tls&&(transportBlocked||udpRequested||t.getValues("sni")!==inherited)){
            t.setValue("shadowtls_enabled",false);
            t.setValue("sni","");
            t.setValue("handshake_port","");
        }
    },[state,tls,transportBlocked,udpRequested,inherited,t]);
    return Q.jsxs("div",{"data-xse-snell-protocol-fields":"true",className:"space-y-4 rounded-lg border border-primary/20 bg-primary/5 p-4",children:[
        Q.jsxs("div",{className:"grid grid-cols-2 gap-3",children:[
            Q.jsx($y,{control:t.control,name:"version",render:({field:e})=>Q.jsxs(Gy,{children:[
                Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"Snell 版本"}),
                Q.jsx(Yy,{children:Q.jsxs(yzt,{value:String(e.value||"6"),disabled:!policyEditable,onValueChange:n=>{e.onChange(n);if(n!=="6"&&t.getValues("mode")==="unshaped")t.setValue("mode","default");if(n==="6"){t.setValue("obfs","");t.setValue("obfs_host","")}},children:[
                    Q.jsx(Czt,{"data-xse-snell-version":"true",className:"h-8 font-mono text-xs",children:Q.jsx(wzt,{placeholder:"V6"})}),
                    Q.jsxs(Nzt,{children:[Q.jsx(Lzt,{value:"4",disabled:!v45||tls,children:v45?"V4":"V4（未启用）"}),Q.jsx(Lzt,{value:"5",children:"V5"}),Q.jsx(Lzt,{value:"6",children:"V6"})]})
                ]})})
            ]})}),
            Q.jsx($y,{control:t.control,name:"mode",render:({field:e})=>Q.jsxs(Gy,{children:[
                Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"流量模式"}),
                Q.jsx(Yy,{children:Q.jsxs(yzt,{value:String(e.value||"default"),disabled:!policyEditable,onValueChange:e.onChange,children:[
                    Q.jsx(Czt,{"data-xse-snell-mode":"true",className:"h-8 font-mono text-xs",children:Q.jsx(wzt,{placeholder:"默认"})}),
                    Q.jsxs(Nzt,{children:[Q.jsx(Lzt,{value:"default",children:"默认"}),Q.jsx(Lzt,{value:"unshaped",disabled:version!=="6",children:"Unshaped（仅 V6）"})]})
                ]})})
            ]})})
        ]}),
        v45&&version!=="6"&&Q.jsxs("div",{className:"grid grid-cols-2 gap-3",children:[
            Q.jsx($y,{control:t.control,name:"obfs",render:({field:e})=>Q.jsxs(Gy,{children:[
                Q.jsx(Zy,{children:"HTTP 混淆"}),Q.jsx(oZt,{checked:e.value==="http",disabled:!policyEditable||tls,onCheckedChange:n=>{e.onChange(n?"http":"");if(!n)t.setValue("obfs_host","")}})
            ]})}),
            obfs==="http"&&Q.jsx($y,{control:t.control,name:"obfs_host",render:({field:e})=>Q.jsxs(Gy,{children:[
                Q.jsx(Zy,{children:"混淆 Host（可选）"}),Q.jsx(Yy,{children:Q.jsx(u8e,{placeholder:"host.example",disabled:!policyEditable,...e})})
            ]})})
        ]}),
        Q.jsx($y,{control:t.control,name:"shadowtls_enabled",render:({field:e})=>Q.jsxs(Gy,{children:[
            Q.jsxs("div",{className:"flex items-center justify-between",children:[
                Q.jsxs("div",{children:[Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"Shadow-TLS v3"}),
                    Q.jsx("div",{className:"text-xs text-muted-foreground",children:transportBlocked||(udpRequested?"请先关闭 UDP 中继。":used?"保存传输变更会暂停同一服务器的全部 Snell 节点。完成后需重新开启本节点的订阅显示。":remote?"已读取服务器指定的远端握手域名和端口。":"请填写节点已配置的本地 TLS 握手端口和证书域名。")})]}),
                Q.jsx(oZt,{"aria-label":"Shadow-TLS v3","data-xse-shadow-switch":"true",checked:Boolean(e.value),onCheckedChange:enabled=>{
                    if(state==="new"&&enabled){
                        t.setValue("handshake_port","443");
                        t.setValue("sni",inherited);
                    }
                    e.onChange(enabled);
                },disabled:Boolean(transportBlocked||(!tls&&udpRequested)),className:"scale-90"})
            ]}),
            tls&&!transportBlocked&&Q.jsxs("div",{className:"grid grid-cols-2 gap-3",children:[
                Q.jsx("p",{className:"col-span-2 text-xs text-muted-foreground",children:"节点公网端口"+(listenPort?" "+listenPort:"")+(remote?" 保持不变。远端握手配置由服务器上报。":" 保持不变。请使用服务器本地的握手服务。")}),
                collision&&Q.jsx("p",{role:"alert",className:"col-span-2 text-xs text-destructive",children:"本地 TLS 握手端口不能与 Snell 节点监听端口相同。"}),
                Q.jsx($y,{control:t.control,name:"handshake_port",render:({field:e})=>Q.jsxs(Gy,{children:[Q.jsx(Zy,{className:"font-mono text-[11px]",children:remote?"远端 TLS 握手端口":"本地 TLS 握手端口"}),Q.jsx(Yy,{children:Q.jsx(u8e,{type:"number",min:remote?"443":"1024",max:"65535",readOnly:remote,"aria-invalid":collision,className:"h-8 font-mono text-xs",...e})})]})}),
                Q.jsx($y,{control:t.control,name:"sni",render:({field:e})=>Q.jsxs(Gy,{children:[Q.jsx(Zy,{className:"font-mono text-[11px]",children:"TLS 证书域名（SNI）"}),Q.jsx(Yy,{children:Q.jsx(u8e,{placeholder:"tls.example.com",readOnly:remote,className:"h-8 font-mono text-xs",...e})})]})})
            ]})
        ]})}),
        Q.jsx($y,{control:t.control,name:"udp_relay",render:({field:e})=>Q.jsxs(Gy,{children:[
            Q.jsxs("div",{className:"flex items-center justify-between gap-3",children:[
                Q.jsxs("div",{className:"min-w-0",children:[Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"允许 UDP 中继"}),Q.jsx("p",{className:"text-xs text-muted-foreground",children:udpReason||"仅控制托管 Snell 的 UDP 中继请求；实际生效状态以节点回报为准。"})]}),
                Q.jsx(oZt,{"aria-label":"允许 UDP 中继","data-xse-udp-switch":"true","aria-describedby":"xse-udp-relay-status",checked:Boolean(e.value),onCheckedChange:e.onChange,disabled:!udpEditable||!udpAvailable||!udpEligible,className:"scale-90"})
            ]}),
            Q.jsxs("p",{id:"xse-udp-relay-status",className:"text-xs text-muted-foreground","data-xse-udp-relay-status":"true",children:["请求：",udpRequested?"开启":"关闭"," · 生效：",udpActive?"已生效":"未生效"," · ",udpStatus]})
        ]})})
    ]});
}
function XseRc2NodeMachines(){
    const context=window.__xseRc2NodeContext;
    if(!context)throw Error("Snell 服务器目录尚未加载");
    return XseRc2NodeContract().eligible(context.machines,context.scopes).map(row=>({id:row.machine_id,name:row.name,is_active:true,xse_scope_id:row.scope_id}));
}
function XseRc2TransferGiB(row,bytes){
    if(!(row&&row.node_id))return bytes?(Number(bytes)/1073741824).toFixed(2):"0";
    const value=BigInt(String(bytes||"0")),scale=1000000000n,unit=1073741824n;
    const fixed=((value*scale+unit/2n)/unit).toString().padStart(10,"0");
    const whole=fixed.slice(0,-9),fraction=fixed.slice(-9).replace(/0+$/,"");
    return fraction?whole+"."+fraction:whole;
}
function XseRc2NormalizeNodeEditing(row){
    let settings=typeof row.protocol_settings==="string"?JSON.parse(row.protocol_settings):{...(row.protocol_settings||{})};
    const managed=Boolean(row.node_id&&row.scope_id);
    if(managed){
        settings.id=row.node_id;settings.xse_state=row.state||"draft";
        if(row.version!=null)settings.version=String(row.version);
        if(row.mode!=null)settings.mode=String(row.mode);
        if(row.obfs)settings.obfs=String(row.obfs);
        if(row.obfs_host)settings.obfs_host=String(row.obfs_host);
        settings.shadowtls_enabled=Boolean(row.shadowtls&&row.shadowtls.enabled);
        settings.udp_relay=Boolean(row.udp_relay);
        settings.udp_relay_active=Boolean(row.udp_relay_active);
        settings.udp_relay_available=Boolean(row.udp_relay_available);
        settings.handshake_port=row.shadowtls?.handshake_port==null?"":String(row.shadowtls.handshake_port);
        settings.sni=row.shadowtls?.sni??"";
        if(!settings.shadowtls_enabled&&row.shadowtls_remote_sni){
            settings.handshake_port="443";
            settings.sni=row.shadowtls_remote_sni;
        }
        settings.xse_node_port=String(row.port??"");
        if(settings.handshake_port==="443")settings.xse_remote=true;
        settings.xse_transport_available=["draft","enabled","stopped"].includes(row.state)&&row.network_mode===true&&row.native_machine_id!=null&&row.shadowtls_available===true;
    }
    return {...row,id:managed?row.node_id:(row.id??null),type:managed?"snell":row.type,
        machine_id:managed?(row.native_machine_id??null):(row.machine_id??null),
        port:managed?String(row.port??""):row.port,server_port:managed?String(row.public_port??row.port??""):row.server_port,
        group_ids:managed?(row.group_ids||[]).map(String):row.group_ids,rate:managed?String(row.rate):row.rate,protocol_settings:settings};
}
function XseRc2NodeValue(values){
    const p=values.protocol_settings&&typeof values.protocol_settings==="object"?values.protocol_settings:{};
    const gb=String(values.transfer_enable_gb||"0");
    return {...values,version:p.version??"6",mode:p.mode??"default",obfs:p.obfs??"",obfs_host:p.obfs_host??"",shadowtls_enabled:Boolean(p.shadowtls_enabled),udp_relay:Boolean(p.udp_relay),udp_relay_active:Boolean(p.udp_relay_active),sni:p.sni??"",handshake_port:p.handshake_port??"",transfer_enable:gb==="0"?"0":XseRc2NodeContract().gibToBytes(gb)};
}
function XseRc2NodeError(error){
    const message=error&&typeof error.message==="string"?error.message:"节点保存失败";
    gE.error(message);
}
function XseRc2TransportChanged(values,row){
    const current=row.shadowtls||{},enabled=Boolean(values.shadowtls_enabled);
    if(enabled!==Boolean(current.enabled))return true;
    return enabled&&(Number(values.handshake_port)!==Number(current.handshake_port)||values.sni!==current.sni);
}
function XseRc2PolicyChanged(values,row){
    const ranges=(values.rate_time_ranges||[]).map(x=>({start:String(x.start||""),end:String(x.end||""),rate:Number(x.rate||0)}));
    const previous=(row.rate_time_ranges||[]).map(x=>({start:String(x.start||""),end:String(x.end||""),rate:Number(x.rate||0)}));
    return Number(values.rate)!==Number(row.rate)||String(values.transfer_enable)!==String(row.transfer_enable??"0")||
        Boolean(values.rate_time_enable)!==Boolean(row.rate_time_enable)||JSON.stringify(ranges)!==JSON.stringify(previous);
}
function XseRc2MaintenanceId(value){
    const n=Number(value);if(!Number.isSafeInteger(n)||n<1)throw Error("维护任务身份无效");return n;
}
function XseRc2MaintenanceView(value,scope,id){
    if(!value||!value.maintenance)throw Error("维护状态响应无效");
    const op=value.maintenance;
    if(Number(op.scope_id)!==Number(scope)||XseRc2MaintenanceId(op.id)!==XseRc2MaintenanceId(id))throw Error("维护任务身份不匹配");
    if(!["draining","ready"].includes(String(op.state)))throw Error("维护任务状态不可继续");
    return op;
}
function XseRc2VerifyTransport(op,plan){
    const after=op.transport_after;
    if(op.action!=="transport"||op.source_node_id!==plan.source_node_id||op.source_revision!==plan.source_revision||
       after?.network_transport!==true||after.enabled!==plan.shadowtls_enabled||after.rotate_password!==false||
       after.handshake_port!==(plan.handshake_port??null)||after.sni!==(plan.sni??null)||after.target_port!==null)
        throw Error("传输维护目标或配置已变化，请刷新核对");
}
async function XseRc2WaitMaintenance(scope,id,{poll=3000,timeout=120000,sleepFn,transport}={}){
    const sleep=sleepFn||((ms)=>new Promise(resolve=>setTimeout(resolve,ms))),started=Date.now();
    for(;;){
        const result=await window.xseRc2NodeRequest("/maintenance/status?scope_id="+encodeURIComponent(scope));
        const op=XseRc2MaintenanceView(result,scope,id);
        if(transport)XseRc2VerifyTransport(op,transport);
        if(op.state==="ready"&&op.proof_fresh===true)return op;
        if(Date.now()-started>=timeout)throw Error("等待真实节点 ACK 超时，请到配置维护查看任务并取消或继续");
        await sleep(Math.min(poll,Math.max(0,timeout-(Date.now()-started))));
    }
}
async function XseRc2ApplyUsedPolicy(row,values){
    const begin={scope_id:Number(row.scope_id),action:"policy",source_node_id:Number(row.node_id),source_revision:Number(row.revision),
        rate:String(values.rate),rate_time_enable:Boolean(values.rate_time_enable),rate_time_ranges:values.rate_time_ranges||[],transfer_enable:String(values.transfer_enable)};
    return XseRc2RunNodeMaintenance(row,begin);
}
async function XseRc2RunNodeMaintenance(row,begin){
    const transport=begin.action==="transport"?begin:null;
    const prompt=transport?"确认修改「"+row.name+"」的 Shadow-TLS v3 配置？这将暂停本服务器的所有 Snell 节点，等待节点排空和账本核对。完成后该节点会从订阅中隐藏，请验证连接后重新发布。":
        "将暂停整台 Machine 上的全部 Snell 节点（原生服务不受影响）。只有真实节点 ACK、账单审计和维护状态就绪后才会应用策略；确认继续？";
    if(typeof window.confirm!=="function"||!window.confirm(prompt))return null;
    let operation=null;
    try{
        const started=await window.xseRc2NodeRequest("/maintenance/begin",begin);
        const validated=XseRc2MaintenanceView({maintenance:started},row.scope_id,started?.id);
        if(transport)XseRc2VerifyTransport(validated,transport);
        operation=validated;
        await XseRc2WaitMaintenance(row.scope_id,operation.id,{transport});
        const finished=await window.xseRc2NodeRequest("/maintenance/finish",{scope_id:Number(row.scope_id),id:Number(operation.id)});
        if(!finished||finished.state!=="completed"||Number(finished.node_id)!==Number(row.node_id)||Number(finished.id)!==Number(operation.id)||!Number.isSafeInteger(Number(finished.revision))||Number(finished.revision)!==Number(row.revision)+1)throw Error("维护完成响应版本无效");
        if(transport&&(finished.shadowtls?.enabled!==transport.shadowtls_enabled||
           finished.shadowtls.handshake_port!==(transport.handshake_port??null)||finished.shadowtls.sni!==(transport.sni??null)))
            throw Error("传输维护结果未确认，请刷新核对");
        return finished;
    }catch(error){
        if(operation?.id){
            try{await window.xseRc2NodeRequest("/maintenance/cancel",{scope_id:Number(row.scope_id),id:Number(operation.id)})}catch(_){/* preserve the original failure */}
        }
        throw Error((transport?"Shadow-TLS 维护未完成，请核对维护状态。":"Machine 策略维护未完成：")+(error?.message||"请到配置维护查看任务并恢复接入"));
    }
}
function XseRc2NodeResponse(response,row,state){
    if(!response||!Number.isSafeInteger(Number(response.node_id))||Number(response.node_id)<1||
       !Number.isSafeInteger(Number(response.revision))||Number(response.revision)<1)throw Error("Snell 节点响应格式无效");
    if(row&&Number(response.node_id)!==Number(row.node_id))throw Error("Snell 节点响应身份不匹配");
    if(state&&response.state!==state)throw Error("Snell 节点响应状态无效");
    return response;
}
async function XseRc2NodeSubmit({form,serverType,editing,close,refetch,translate}){
    if(form.__xseBusy)return;form.__xseBusy=true;
    try{
        if(!serverType){gE.error(translate("form.type.select_error"));return}
        const raw=form.getValues(),edit=editing?XseRc2NormalizeNodeEditing(editing):null;
        const contract=XseRc2NodeContract();
        const row=edit&&edit.node_id&&edit.scope_id?edit:null;
        contract.route(serverType,edit);
        if(serverType!=="snell"){
            const n=parseFloat(raw.transfer_enable_gb||"0"),i=n>0?Math.round(1024*n*1024*1024):0;
            const {transfer_enable_gb:_,...ordinary}=raw;
            const response=await qL({...ordinary,type:serverType,transfer_enable:i});
            if(response.data){close();gE.success(translate("form.success"));refetch()}
            return;
        }
        const context=window.__xseRc2NodeContext;
        if(!context)throw Error("Snell 服务器目录尚未加载，请稍后重试");
        const values=XseRc2NodeValue(raw);
        let response;
        if(!row){
            const plan=contract.create(values,context);
            response=XseRc2NodeResponse(await window.xseRc2NodeRequest(plan.path,plan.data),null,"draft");
            if(plan.data.inherit_shadowtls_sni&&response.shadowtls_inherited!==true){
                close();refetch();window.xseRc2RefreshNodeResources?.();
                throw Error("面板未确认远端握手，请核对草稿并升级面板，勿重复创建");
            }
        }else if(["draft"].includes(row.state)){
            const expected={node_id:row.node_id,scope_id:row.scope_id,revision:row.revision};
            const plan=contract.editDraft(values,context,row,expected);
            const changed=XseRc2TransportChanged(values,row);
            // Validate locally before ANY write; the server additionally checks
            // native/Snell port reservations and the shared TLS service policy.
            if(changed)contract.transport(values,{...row,port:Number(values.port)},expected);
            response=XseRc2NodeResponse(await window.xseRc2NodeRequest(plan.path,plan.data),row,"draft");
            if(Number(response.revision)!==Number(row.revision)+1){
                close();refetch();window.xseRc2RefreshNodeResources?.();
                throw Error("草稿保存响应版本异常，请刷新后核对实际状态");
            }
            if(changed){
                try{
                    const next={...row,host:values.host,port:Number(values.port),public_port:String(values.server_port),revision:Number(response.revision)};
                    const transport=contract.transport(values,next,{node_id:row.node_id,scope_id:row.scope_id,revision:next.revision});
                    response=XseRc2NodeResponse(await window.xseRc2NodeRequest(transport.path,transport.data),next,"draft");
                    if(Number(response.revision)!==next.revision+1)throw Error("传输响应版本异常");
                }catch(error){
                    close();refetch();window.xseRc2RefreshNodeResources?.();
                    throw Error("基础草稿已保存，Shadow-TLS 配置未确认；请刷新后重新编辑。"+(error?.message||""));
                }
            }
        }else if(["enabled","stopped"].includes(row.state)){
            // Transport is a separate scope-wide drain. Never combine it with a
            // billing or metadata write, or silently restore publication.
            const key={node_id:row.node_id,scope_id:row.scope_id,revision:row.revision};
            contract.metadata(values,row,key);
            if(String(values.host)!==String(row.host)||Number(values.port)!==Number(row.port)||Number(values.server_port)!==Number(row.public_port??row.port)||
                Number(values.machine_id)!==Number(row.native_machine_id)||Number(values.version)!==Number(row.version)||String(values.mode)!==String(row.mode)||String(values.obfs||"")!==String(row.obfs||"")||String(values.obfs_host||"")!==String(row.obfs_host||"")||
                JSON.stringify((values.group_ids||[]).map(String).sort())!==JSON.stringify((row.group_ids||[]).map(String).sort())||String(values.code||"")!==String(row.code||""))
                throw Error("已使用节点的服务器、端点、协议、权限组和代码不可修改");
            const changed=XseRc2PolicyChanged(values,row);
            const tags=Array.isArray(values.tags)?values.tags:[];
            const metadataChanged=String(values.name??"")!==String(row.name??"")||JSON.stringify(tags)!==JSON.stringify(row.tags||[]);
            if(XseRc2TransportChanged(values,row)){
                if(changed||metadataChanged)throw Error("请单独保存 Shadow-TLS 变更，勿同时修改名称、标签或计费策略");
                const begin=contract.usedTransport(values,row,key);
                if(!await XseRc2RunNodeMaintenance(row,begin))return;
                close();refetch();window.xseRc2RefreshNodeResources?.();
                gE.success("Shadow-TLS 已更新。请验证连接后重新开启本节点的订阅显示。");
                return;
            }
            let revision=Number(row.revision);
            if(changed){
                const finished=await XseRc2ApplyUsedPolicy(row,values);
                if(!finished)return;
                revision=Number(finished.revision);
            }
            if(metadataChanged){
                const plan=contract.metadata(values,{...row,revision},{node_id:row.node_id,scope_id:row.scope_id,revision});
                try{
                    response=XseRc2NodeResponse(await window.xseRc2NodeRequest(plan.path,plan.data),row);
                    if(response.metadata_only!==true||Number(response.revision)!==revision+1)throw Error("Snell 元数据响应格式无效");
                }catch(error){
                    if(changed){close();refetch();window.xseRc2RefreshNodeResources?.();throw Error("策略已更新，名称及标签未确认；请刷新后重新编辑。"+(error?.message||""))}
                    throw error;
                }
            }else if(!changed){
                throw Error("未检测到可保存的变化");
            }
        }else throw Error("节点状态不允许编辑");
        close();gE.success(translate("form.success"));refetch();window.xseRc2RefreshNodeResources?.();
    }catch(error){XseRc2NodeError(error)}finally{form.__xseBusy=false}
}
if(typeof module!=="undefined"&&module.exports)module.exports={
    XseRc2TransferGiB,XseRc2NormalizeNodeEditing,XseRc2NodeValue,
    XseRc2TransportChanged,XseRc2PolicyChanged,XseRc2MaintenanceView,XseRc2WaitMaintenance,
    XseRc2ApplyUsedPolicy,XseRc2NodeResponse,XseRc2NodeSubmit
};
