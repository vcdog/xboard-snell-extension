// P04.3.2: native node form additions.  The native form and qL path remain
// intact for every protocol except the explicitly selected Snell option.
function XseRc2NodeSchema(){
    return py({id:dy().optional().nullable(),xse_state:cy().default("new"),version:cy().default("6"),mode:cy().default("default"),
        obfs:cy().default(""),obfs_host:cy().default(""),shadowtls_enabled:uy().default(false),sni:cy().default(""),handshake_port:cy().default(""),xse_node_port:cy().default(""),xse_transport_available:uy().default(false)});
}
function XseRc2SnellFields({form:t}){
    const v45=window.__xseRc2NodeContext?.v45===true,obfs=t.watch("obfs")||"",version=String(t.watch("version")||"6"),tls=Boolean(t.watch("shadowtls_enabled")),state=t.watch("xse_state")||"new",
        policyEditable=state==="new"||state==="draft",transportEditable=Boolean(t.watch("id"))&&state==="draft"&&t.watch("xse_transport_available")===true,
        listenPort=String(t.watch("xse_node_port")||""),handshake=String(t.watch("handshake_port")||""),collision=Boolean(listenPort&&handshake&&Number(listenPort)===Number(handshake));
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
                    Q.jsx("div",{className:"font-mono text-[10px] text-muted-foreground",children:state==="new"?"请先保存 Snell 草稿，再编辑启用 Shadow-TLS":transportEditable?"公网监听端口不变；同一 Machine/Scope 使用共同的本地 TLS 握手端口和 SNI":"当前节点不支持草稿传输修改；已使用节点须走维护流程"})]}),
                Q.jsx(oZt,{checked:Boolean(e.value),onCheckedChange:e.onChange,disabled:!transportEditable||version==="4"||obfs==="http",className:"scale-90"})
            ]}),
            tls&&transportEditable&&Q.jsxs("div",{className:"grid grid-cols-2 gap-3",children:[
                Q.jsx("p",{className:"col-span-2 text-[10px] text-muted-foreground",children:"节点公网监听："+listenPort+"；握手服务仅在服务器本地，必须与运行组件实际配置一致。"}),
                collision&&Q.jsx("p",{role:"alert",className:"col-span-2 text-xs text-destructive",children:"本地 TLS 握手端口不能与 Snell 节点监听端口相同。"}),
                Q.jsx($y,{control:t.control,name:"handshake_port",render:({field:e})=>Q.jsxs(Gy,{children:[Q.jsx(Zy,{className:"font-mono text-[11px]",children:"本地 TLS 握手端口"}),Q.jsx(Yy,{children:Q.jsx(u8e,{type:"number",min:"1024",max:"65535","aria-invalid":collision,className:"h-8 font-mono text-xs",...e})})]})}),
                Q.jsx($y,{control:t.control,name:"sni",render:({field:e})=>Q.jsxs(Gy,{children:[Q.jsx(Zy,{className:"font-mono text-[11px]",children:"TLS 证书域名（SNI）"}),Q.jsx(Yy,{children:Q.jsx(u8e,{placeholder:"tls.example.com",className:"h-8 font-mono text-xs",...e})})]})})
            ]})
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
        settings.handshake_port=row.shadowtls?.handshake_port==null?"":String(row.shadowtls.handshake_port);
        settings.sni=row.shadowtls?.sni??"";
        settings.xse_node_port=String(row.port??"");
        settings.xse_transport_available=row.state==="draft"&&row.network_mode===true&&row.native_machine_id!=null&&row.shadowtls_available===true;
    }
    return {...row,id:managed?row.node_id:(row.id??null),type:managed?"snell":row.type,
        machine_id:managed?(row.native_machine_id??null):(row.machine_id??null),
        port:managed?String(row.port??""):row.port,server_port:managed?String(row.public_port??row.port??""):row.server_port,
        group_ids:managed?(row.group_ids||[]).map(String):row.group_ids,rate:managed?String(row.rate):row.rate,protocol_settings:settings};
}
function XseRc2NodeValue(values){
    const p=values.protocol_settings&&typeof values.protocol_settings==="object"?values.protocol_settings:{};
    const gb=String(values.transfer_enable_gb||"0");
    return {...values,version:p.version??"6",mode:p.mode??"default",obfs:p.obfs??"",obfs_host:p.obfs_host??"",shadowtls_enabled:Boolean(p.shadowtls_enabled),sni:p.sni??"",handshake_port:p.handshake_port??"",transfer_enable:gb==="0"?"0":XseRc2NodeContract().gibToBytes(gb)};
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
async function XseRc2WaitMaintenance(scope,id,{poll=3000,timeout=120000,sleepFn}={}){
    const sleep=sleepFn||((ms)=>new Promise(resolve=>setTimeout(resolve,ms))),started=Date.now();
    for(;;){
        const result=await window.xseRc2NodeRequest("/maintenance/status?scope_id="+encodeURIComponent(scope));
        const op=XseRc2MaintenanceView(result,scope,id);
        if(op.state==="ready"&&op.proof_fresh===true)return op;
        if(Date.now()-started>=timeout)throw Error("等待真实节点 ACK 超时，请到配置维护查看任务并取消或继续");
        await sleep(Math.min(poll,Math.max(0,timeout-(Date.now()-started))));
    }
}
async function XseRc2ApplyUsedPolicy(row,values){
    if(typeof window.confirm!=="function"||!window.confirm("将暂停整台 Machine 上的全部 Snell 节点（原生服务不受影响）。只有真实节点 ACK、账单审计和维护状态就绪后才会应用策略；确认继续？"))return null;
    const begin={scope_id:Number(row.scope_id),action:"policy",source_node_id:Number(row.node_id),source_revision:Number(row.revision),
        rate:String(values.rate),rate_time_enable:Boolean(values.rate_time_enable),rate_time_ranges:values.rate_time_ranges||[],transfer_enable:String(values.transfer_enable)};
    let operation=null;
    try{
        const started=await window.xseRc2NodeRequest("/maintenance/begin",begin);
        operation=XseRc2MaintenanceView({maintenance:started},row.scope_id,started?.id);
        await XseRc2WaitMaintenance(row.scope_id,operation.id);
        const finished=await window.xseRc2NodeRequest("/maintenance/finish",{scope_id:Number(row.scope_id),id:Number(operation.id)});
        if(!finished||finished.state!=="completed"||Number(finished.node_id)!==Number(row.node_id)||Number(finished.id)!==Number(operation.id)||!Number.isSafeInteger(Number(finished.revision))||Number(finished.revision)!==Number(row.revision)+1)throw Error("维护完成响应版本无效");
        return finished;
    }catch(error){
        if(operation?.id){
            try{await window.xseRc2NodeRequest("/maintenance/cancel",{scope_id:Number(row.scope_id),id:Number(operation.id)})}catch(_){/* preserve the original failure */}
        }
        throw Error("Machine 策略维护未完成："+(error?.message||"请到配置维护查看任务并恢复接入"));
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
            // The native dialog is shared for every Snell state. Metadata is
            // independent, while rate/time/limit changes go through the
            // scope-wide Machine drain and real Node proof.
            const key={node_id:row.node_id,scope_id:row.scope_id,revision:row.revision};
            contract.metadata(values,row,key);
            if(String(values.host)!==String(row.host)||Number(values.port)!==Number(row.port)||Number(values.server_port)!==Number(row.public_port??row.port)||
                Number(values.machine_id)!==Number(row.native_machine_id)||Number(values.version)!==Number(row.version)||String(values.mode)!==String(row.mode)||String(values.obfs||"")!==String(row.obfs||"")||String(values.obfs_host||"")!==String(row.obfs_host||"")||
                JSON.stringify((values.group_ids||[]).map(String).sort())!==JSON.stringify((row.group_ids||[]).map(String).sort())||String(values.code||"")!==String(row.code||""))
                throw Error("已使用节点的服务器、端点、协议、权限组和代码不可修改");
            const changed=XseRc2PolicyChanged(values,row);
            let revision=Number(row.revision);
            if(changed){
                const finished=await XseRc2ApplyUsedPolicy(row,values);
                if(!finished)return;
                revision=Number(finished.revision);
            }
            const tags=Array.isArray(values.tags)?values.tags:[];
            const metadataChanged=String(values.name??"")!==String(row.name??"")||JSON.stringify(tags)!==JSON.stringify(row.tags||[]);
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
