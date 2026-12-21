// F3t/j3t/HGt/r3t/h3t are the original native list, cards, table and toolbar.
function XseRc2SnellLoad(sample){
    if(!sample||!Number.isFinite(sample.cpu_basis_points)||sample.cpu_basis_points<0||sample.cpu_basis_points>10000)return null;
    for(const key of ["mem_used","mem_total","disk_used","disk_total","observed_at"])
        if(!Number.isFinite(sample[key])||sample[key]<0)return null;
    if(sample.mem_total<=0||sample.disk_total<=0||sample.mem_used>sample.mem_total||sample.disk_used>sample.disk_total||sample.observed_at<=0)return null;
    return {cpu:sample.cpu_basis_points/100,mem:{used:sample.mem_used,total:sample.mem_total},disk:{used:sample.disk_used,total:sample.disk_total},updated_at:sample.observed_at};
}
function XseRc2JoinMachines(native,catalog){
    if(!Array.isArray(native)||!Array.isArray(catalog))throw Error("服务器目录无效");
    const byId=new Map();
    for(const item of catalog){
        if(!Number.isSafeInteger(item.machine_id)||item.machine_id<=0||byId.has(item.machine_id)||typeof item.snell_enabled!=="boolean"||!Number.isSafeInteger(item.snell_nodes_count)||item.snell_nodes_count<0)throw Error("Snell 服务器目录不完整");
        byId.set(item.machine_id,item);
    }
    const rows=[],available=[],combined=[],seen=new Set();
    for(const machine of native){
        const id=Number(machine.id),item=byId.get(id);
        if(!Number.isSafeInteger(id)||!item||seen.has(id))throw Error("服务器目录变更，请刷新");
        seen.add(id);
        if(!item.snell_enabled){
            combined.push(machine);
            if(machine.is_active&&item.machine_active)available.push(machine);
            continue;
        }
        if(!Number.isSafeInteger(item.scope_id)||item.scope_id<=0||!["online","offline","never_seen","credential_disabled"].includes(item.snell_runtime_status))throw Error("Snell 服务器状态无效");
        const status=!machine.is_active||!item.machine_active||item.snell_runtime_status==="credential_disabled"?"inactive":
            item.snell_runtime_status==="never_seen"?"never":item.snell_runtime_status;
        rows.push({...machine,servers_count:item.snell_nodes_count,last_seen_at:item.snell_last_seen_at,
            load_status:XseRc2SnellLoad(item.snell_load),xseSnellStatus:status,xseScopeId:item.scope_id});
        combined.push(XseRc2CombinedMachine(machine,rows[rows.length-1]));
    }
    if(seen.size!==byId.size)throw Error("服务器目录变更，请刷新");
    return {rows,available,combined};
}
function XseRc2CombinedMachine(machine,snell,now=Math.floor(Date.now()/1000)){
    const nativeSeen=Number(machine.last_seen_at)||0,nativeOnline=nativeSeen>0&&now-nativeSeen<300;
    const snellOnline=snell.xseSnellStatus==="online";
    const active=machine.is_active&&snell.xseSnellStatus!=="inactive";
    if(!active)return machine;
    const last=Math.max(nativeSeen,snell.last_seen_at||0);
    const useSnell=snellOnline!==nativeOnline?snellOnline:
        (snell.load_status?.updated_at||0)>(machine.load_status?.updated_at||0);
    const load=useSnell?snell.load_status:machine.load_status;
    return {...machine,last_seen_at:last,load_status:load,
        xseNativeSeen:nativeSeen,xseNativeLoad:machine.load_status??null,
        xseLoadSource:useSnell?"xboard-node-snell":"xboard-node",
        xseSnellStatus:nativeOnline||snellOnline?"online":last?"offline":"never"};
}
async function XseRc2ServerInventory(only=true){
    const {data}=await DT();
    try{return XseRc2JoinMachines(data??[],await window.xseRc2MachineCatalog())}
    catch(error){
        if(only)throw error;
        return {combined:data??[],catalogFailed:true};
    }
}
function XseRc2ServerColumns(refetch,t,detail,navigate){
    return h3t(refetch,t,detail).map(column=>column.id!=="actions"?column:{
        ...column,size:164,cell:({row})=>Q.jsx(XseRc2ServerActions,{machine:row.original,refetch,detail,navigate})
    });
}
function XseRc2ServerActions({machine,refetch,detail,navigate}){
    const [busy,setBusy]=H.useState(false);
    const lock=H.useRef(false);
    async function disable(){
        if(lock.current)return;lock.current=true;setBusy(true);
        try{
            const result=await window.xseRc2MachineCapability(machine.id,false);
            if(result.machine_id!==Number(machine.id)||result.snell_enabled!==false)throw Error("状态响应不匹配");
            gE.success("已停用 Snell 接入，原生服务器及节点保留");
            refetch();window.xseRc2RefreshMachineResources?.();
        }catch(_){gE.error("停用失败，请刷新状态")}finally{lock.current=false;setBusy(false)}
    }
    // Use the native Machine table's buttons, tooltips and edit dialog.
    // The last control only toggles Snell capability. It never calls Machine deletion.
    const icon=(label,Icon,props={})=>Q.jsx(Lf,{type:"button",variant:"ghost",size:"icon",
        className:"h-8 w-8 shrink-0","aria-label":label,...props,
        children:Q.jsx(Icon,{className:"h-4 w-4","aria-hidden":true})});
    const tip=(label,trigger)=>Q.jsxs(Yot,{children:[
        Q.jsx(Xot,{asChild:true,children:trigger}),
        Q.jsx(Qot,{side:"bottom",children:label})
    ]});
    const editLabel="编辑服务器",stopLabel="停用 Snell 接入";
    return Q.jsx(Zot,{delayDuration:300,children:Q.jsxs("div",{
        "data-xse-machine-actions":machine.id,className:"flex items-center justify-end gap-1",
        children:[
            tip("服务器详情",icon("服务器详情",Bat,{onClick:()=>detail(machine)})),
            tip("Snell 节点",icon("Snell 节点",ilt,{onClick:()=>navigate("/server/snell?tab=nodes&machine="+machine.id)})),
            tip(editLabel,Q.jsx("span",{children:Q.jsx(n3t,{type:"edit",defaultValues:machine,refetch,
                dialogTrigger:icon(editLabel,tet)})})),
            // The native responsive footer supplies its own buttons on mobile.
            tip(stopLabel,Q.jsx("span",{children:Q.jsxs(iQt,{children:[
                Q.jsx(rQt,{asChild:true,children:icon(stopLabel,clt,{disabled:busy,"data-xse-disable-snell":true,
                    className:"h-8 w-8 shrink-0 text-destructive hover:text-destructive"})}),
                Q.jsxs(sQt,{className:"sm:max-w-[425px]",children:[
                    Q.jsxs(oQt,{children:[
                        Q.jsx(lQt,{children:"停用 Snell 接入？"}),
                        Q.jsx(cQt,{children:"将停用「"+machine.name+"」（SID: "+machine.id+"）的 Snell 接入，可能中断该服务器上的 Snell 节点服务。原生协议不受影响，服务器、节点和结算记录均会保留。"})
                    ]}),
                    Q.jsxs(aQt,{children:[
                        Q.jsx(uQt,{children:"取消"}),
                        Q.jsx(dQt,{className:ytt({variant:"destructive"}),onClick:disable,children:"确认停用"})
                    ]})
                ]})
            ]})}))
        ]
    })});
}
function XseRc2ExistingMachine({machines,refetch}){
    const [open,setOpen]=H.useState(false),[selected,setSelected]=H.useState(""),[options,setOptions]=H.useState(XseRc2DefaultInstallOptions),[busy,setBusy]=H.useState(false),[credential,setCredential]=H.useState(null);
    const lock=H.useRef(false);
    const toggle=value=>{if(lock.current)return;setOpen(value);if(value){setSelected("");setOptions(XseRc2DefaultInstallOptions())}};
    const submit=async e=>{
        e.preventDefault();if(lock.current)return;
        const m=machines.find(m=>String(m.id)===selected);if(!m){gE.error("请选择可用服务器");return}
        lock.current=true;setBusy(true);
        try{
            const install=XseRc2PrepareInstall(m,options);
            const result=await window.xseRc2MachineCapability(m.id,true);
            setCredential(XseRc2CaptureCredential(result,m.id,install));
            setOpen(false);gE.success("已启用 Snell 扩展，复用原生 SID");
            refetch();window.xseRc2RefreshMachineResources?.();
        }catch(_){gE.error("启用失败，请检查环境或刷新后重试")}finally{lock.current=false;setBusy(false)}
    };
    return Q.jsxs(Q.Fragment,{children:[
        Q.jsxs(htt,{open,onOpenChange:toggle,children:[
            Q.jsx(gtt,{asChild:true,children:Q.jsx(Lf,{size:"sm",variant:"outline",children:"启用已有服务器"})}),
            Q.jsxs(ptt,{className:"max-w-md",children:[
                Q.jsxs(mtt,{children:[Q.jsx(_tt,{children:"启用已有服务器的 Snell 扩展"}),Q.jsx(vtt,{children:"不新建 Machine，不改变原有节点和服务器信息。"})]}),
                Q.jsxs("form",{onSubmit:submit,className:"space-y-3",children:[
                    Q.jsxs("label",{className:"block space-y-1 text-sm",children:["原生服务器",Q.jsxs("select",{required:true,value:selected,onChange:e=>setSelected(e.target.value),className:"w-full rounded border bg-background p-2","aria-label":"已有原生服务器",disabled:busy,children:[Q.jsx("option",{value:"",children:"请选择"}),...machines.map(m=>Q.jsx("option",{value:String(m.id),children:m.name+" · SID:"+m.id},m.id))]})]}),
                    Q.jsx(XseRc2InstallFields,{enabled:true,locked:true,options,onOptions:setOptions,busy}),
                    Q.jsx(ftt,{children:Q.jsx(Lf,{type:"submit",disabled:busy||!selected,children:"确认启用 Snell"})})
                ]})
            ]})
        ]}),
        Q.jsx(XseRc2CredentialDialog,{credential,onClose:()=>setCredential(null)})
    ]});
}
