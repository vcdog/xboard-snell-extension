// P04.3.2: native node form additions.  The native form and qL path remain
// intact for every protocol except the explicitly selected Snell option.
function XseRc2NodeSchema(){
    return py({id:dy().optional().nullable(),xse_state:cy().default("new"),version:cy().default("6"),mode:cy().default("default"),
        shadowtls_enabled:uy().default(false),sni:cy().default(""),handshake_port:cy().default("")});
}
function XseRc2SnellFields({form:t}){
    const version=String(t.watch("version")||"6"),tls=Boolean(t.watch("shadowtls_enabled")),state=t.watch("xse_state")||"new",
        policyEditable=state==="new"||state==="draft",transportEditable=Boolean(t.watch("id"))&&state==="draft";
    return Q.jsxs("div",{"data-xse-snell-protocol-fields":"true",className:"space-y-4 rounded-lg border border-primary/20 bg-primary/5 p-4",children:[
        Q.jsxs("div",{className:"grid grid-cols-2 gap-3",children:[
            Q.jsx($y,{control:t.control,name:"version",render:({field:e})=>Q.jsxs(Gy,{children:[
                Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"Snell 版本"}),
                Q.jsx(Yy,{children:Q.jsxs(yzt,{value:String(e.value||"6"),disabled:!policyEditable,onValueChange:n=>{e.onChange(n);if(n==="5"&&t.getValues("mode")==="unshaped")t.setValue("mode","default")},children:[
                    Q.jsx(Czt,{"data-xse-snell-version":"true",className:"h-8 font-mono text-xs",children:Q.jsx(wzt,{placeholder:"V6"})}),
                    Q.jsxs(Nzt,{children:[Q.jsx(Lzt,{value:"5",children:"V5"}),Q.jsx(Lzt,{value:"6",children:"V6"})]})
                ]})})
            ]})}),
            Q.jsx($y,{control:t.control,name:"mode",render:({field:e})=>Q.jsxs(Gy,{children:[
                Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"流量模式"}),
                Q.jsx(Yy,{children:Q.jsxs(yzt,{value:String(e.value||"default"),disabled:!policyEditable,onValueChange:e.onChange,children:[
                    Q.jsx(Czt,{"data-xse-snell-mode":"true",className:"h-8 font-mono text-xs",children:Q.jsx(wzt,{placeholder:"默认"})}),
                    Q.jsxs(Nzt,{children:[Q.jsx(Lzt,{value:"default",children:"默认"}),Q.jsx(Lzt,{value:"unshaped",disabled:version==="5",children:"Unshaped（仅 V6）"})]})
                ]})})
            ]})})
        ]}),
        Q.jsx($y,{control:t.control,name:"shadowtls_enabled",render:({field:e})=>Q.jsxs(Gy,{children:[
            Q.jsxs("div",{className:"flex items-center justify-between",children:[
                Q.jsxs("div",{children:[Q.jsx(Zy,{className:"font-mono text-[11px] text-foreground/80",children:"Shadow-TLS"}),
                    Q.jsx("div",{className:"font-mono text-[10px] text-muted-foreground",children:"仅对托管网络草稿通过独立传输接口修改"})]}),
                Q.jsx(oZt,{checked:Boolean(e.value),onCheckedChange:e.onChange,disabled:!transportEditable,className:"scale-90"})
            ]}),
            tls&&transportEditable&&Q.jsxs("div",{className:"grid grid-cols-2 gap-3",children:[
                Q.jsx($y,{control:t.control,name:"handshake_port",render:({field:e})=>Q.jsxs(Gy,{children:[Q.jsx(Zy,{className:"font-mono text-[11px]",children:"握手端口"}),Q.jsx(Yy,{children:Q.jsx(u8e,{type:"number",min:"1024",max:"65535",className:"h-8 font-mono text-xs",...e})})]})}),
                Q.jsx($y,{control:t.control,name:"sni",render:({field:e})=>Q.jsxs(Gy,{children:[Q.jsx(Zy,{className:"font-mono text-[11px]",children:"TLS 后端域名"}),Q.jsx(Yy,{children:Q.jsx(u8e,{placeholder:"tls.example.com",className:"h-8 font-mono text-xs",...e})})]})})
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
        settings.shadowtls_enabled=Boolean(row.shadowtls&&row.shadowtls.enabled);
        settings.handshake_port=row.shadowtls?.handshake_port==null?"":String(row.shadowtls.handshake_port);
        settings.sni=row.shadowtls?.sni??"";
    }
    return {...row,id:managed?row.node_id:(row.id??null),type:managed?"snell":row.type,
        machine_id:managed?(row.native_machine_id??null):(row.machine_id??null),
        port:managed?String(row.port??""):row.port,server_port:managed?String(row.public_port??row.port??""):row.server_port,
        group_ids:managed?(row.group_ids||[]).map(String):row.group_ids,rate:managed?String(row.rate):row.rate,protocol_settings:settings};
}
function XseRc2NodeValue(values){
    const p=values.protocol_settings&&typeof values.protocol_settings==="object"?values.protocol_settings:{};
    const gb=String(values.transfer_enable_gb||"0");
    return {...values,version:p.version??"6",mode:p.mode??"default",shadowtls_enabled:Boolean(p.shadowtls_enabled),sni:p.sni??"",handshake_port:p.handshake_port??"",transfer_enable:gb==="0"?"0":XseRc2NodeContract().gibToBytes(gb)};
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
            const plan=contract.editDraft(values,context,row,{node_id:row.node_id,scope_id:row.scope_id,revision:row.revision});
            response=XseRc2NodeResponse(await window.xseRc2NodeRequest(plan.path,plan.data),row,"draft");
            if(XseRc2TransportChanged(values,row)){
                const transport=contract.transport(values,{...row,revision:response.revision??row.revision},{node_id:row.node_id,scope_id:row.scope_id,revision:response.revision??row.revision});
                response=XseRc2NodeResponse(await window.xseRc2NodeRequest(transport.path,transport.data),row,"draft");
            }
        }else if(["enabled","stopped"].includes(row.state)){
            const plan=contract.metadata(values,row,{node_id:row.node_id,scope_id:row.scope_id,revision:row.revision});
            response=XseRc2NodeResponse(await window.xseRc2NodeRequest(plan.path,plan.data),row);
            if(response.metadata_only!==true)throw Error("Snell 元数据响应格式无效");
        }else throw Error("节点状态不允许编辑");
        close();gE.success(translate("form.success"));refetch();window.xseRc2RefreshNodeResources?.();
    }catch(error){XseRc2NodeError(error)}finally{form.__xseBusy=false}
}
if(typeof module!=="undefined"&&module.exports)module.exports={
    XseRc2TransferGiB,XseRc2NormalizeNodeEditing,XseRc2NodeValue,
    XseRc2TransportChanged,XseRc2NodeResponse,XseRc2NodeSubmit
};
