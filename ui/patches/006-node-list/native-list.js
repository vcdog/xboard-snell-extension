// P04.4: reuse Xboard's native table shell while keeping managed Snell data,
// filters and controls isolated from every native mutation endpoint.
function XseRc2PositiveId(value,label="资源 ID"){
    const n=Number(value);
    if(!Number.isSafeInteger(n)||n<1)throw Error(label+" 无效");
    return n;
}
function XseRc2Counter(value,label="流量"){
    const text=String(value??"0");
    if(!/^(?:0|[1-9]\d*)$/.test(text))throw Error(label+"格式无效");
    return text;
}
function XseRc2NodeRows(rows,groups,machines){
    if(!Array.isArray(rows))throw Error("Snell 节点目录无效");
    const gm=new Map((Array.isArray(groups)?groups:[]).map(g=>[String(g.id),g]));
    const mm=new Map((Array.isArray(machines)?machines:[]).map(m=>[Number(m.id),m]));
    const seen=new Set();
    return rows.map(row=>{
        if(!row||typeof row!=="object")throw Error("Snell 节点目录无效");
        const id=XseRc2PositiveId(row.node_id,"节点 ID"),scope=XseRc2PositiveId(row.scope_id,"Scope ID"),revision=XseRc2PositiveId(row.revision,"节点版本");
        if(seen.has(id))throw Error("Snell 节点身份重复");seen.add(id);
        const version=Number(row.version),mode=String(row.mode??"");
        if(![4,5,6].includes(version)||!["default","unshaped"].includes(mode)||version!==6&&mode!=="default")throw Error("Snell 协议版本无效");
        if(!["draft","enabled","stopped","retired"].includes(row.state))throw Error("Snell 节点状态无效");
        for(const [value,label] of [[row.udp_relay,"UDP 中继请求"],[row.udp_relay_active,"UDP 中继生效状态"],[row.udp_relay_available,"UDP 中继能力"]])
            if(typeof value!=="boolean")throw Error(label+"格式无效");
        const machineId=row.native_machine_id==null?null:XseRc2PositiveId(row.native_machine_id,"服务器 ID");
        const port=XseRc2PositiveId(row.port,"节点端口"),publicPort=XseRc2PositiveId(row.public_port??row.port,"公开端口");
        if(port>65535||publicPort>65535)throw Error("Snell 节点端口无效");
        const ids=Array.isArray(row.group_ids)?row.group_ids.map(x=>String(XseRc2PositiveId(x,"权限组 ID"))):null;
        if(!ids||new Set(ids).size!==ids.length)throw Error("Snell 权限组目录无效");
        const trafficUpload=XseRc2Counter(row.traffic_upload,"上行流量"),trafficDownload=XseRc2Counter(row.traffic_download,"下行流量"),
            baselineUpload=XseRc2Counter(row.usage_baseline_upload,"上行基线"),baselineDownload=XseRc2Counter(row.usage_baseline_download,"下行基线"),
            transfer=XseRc2Counter(row.transfer_enable,"流量上限");
        const runtime=row.runtime&&typeof row.runtime==="object"?row.runtime:null;
        const online=runtime?.online_users;
        if(online!=null&&(!Number.isSafeInteger(Number(online))||Number(online)<0))throw Error("Snell 在线人数无效");
        return {...row,id,type:"snell",scope_id:scope,revision,version,mode,machine_id:machineId,machine:machineId===null?null:mm.get(machineId)||null,
            port,public_port:String(publicPort),server_port:publicPort,group_ids:ids,groups:ids.map(group=>gm.get(group)||{id:Number(group),name:"#"+group}),
            show:Boolean(row.published),enabled:row.state==="enabled",online:online==null?"—":Number(online),u:trafficUpload,d:trafficDownload,
            usage_baseline_upload:baselineUpload,usage_baseline_download:baselineDownload,transfer_enable:transfer,
            runtime_observed:Boolean(runtime),udp_relay:row.udp_relay,udp_relay_active:row.udp_relay_active,udp_relay_available:row.udp_relay_available,xseSnellManaged:true};
    });
}
function XseRc2NodeVisibleRows(rows,filters){
    const states=(filters||[]).find(f=>f.id==="state")?.value;
    return (rows||[]).filter(row=>row.state!=="retired"||Array.isArray(states)&&states.includes("retired"));
}
function XseRc2BigTraffic(row){
    const lifetime=BigInt(XseRc2Counter(row.u))+BigInt(XseRc2Counter(row.d));
    const baseline=BigInt(XseRc2Counter(row.usage_baseline_upload))+BigInt(XseRc2Counter(row.usage_baseline_download));
    const explicit=Object.hasOwn(row,"traffic_period_valid");
    const valid=explicit?row.traffic_period_valid===true:lifetime>=baseline;
    const observed=valid?(explicit?String(BigInt(XseRc2Counter(row.traffic_period_upload))+BigInt(XseRc2Counter(row.traffic_period_download))):String(lifetime-baseline)):null;
    return {lifetime:String(lifetime),observed,limit:XseRc2Counter(row.transfer_enable),conflict:!valid};
}
function XseRc2FormatBytes(value){
    let n=BigInt(XseRc2Counter(value)),unit=0,scale=1n;
    const units=["B","KB","MB","GB","TB","PB","EB"];
    while(unit<units.length-1&&n>=scale*1024n){scale*=1024n;unit++}
    if(unit===0)return n+" B";
    const tenths=(n*10n+scale/2n)/scale;
    return tenths/10n+(tenths%10n?"."+tenths%10n:"")+" "+units[unit];
}
function XseRc2NodeCounts(rows){
    const counts={total:0,draft:0,enabled:0,stopped:0,retired:0,published:0,observed:0};
    for(const row of rows){counts.total++;if(Object.hasOwn(counts,row.state))counts[row.state]++;if(row.published)counts.published++;if(row.runtime_observed)counts.observed++}
    return counts;
}
function XseRc2NodeStateOptions(){return [{value:"draft",label:"草稿"},{value:"enabled",label:"启用"},{value:"stopped",label:"停止"},{value:"retired",label:"已删除"}]}
function XseRc2SnellTransportBadge(node){
    const version=Number(node?.version),obfs=node?.obfs,tls=node?.shadowtls?.enabled;
    let label="未知",kind="unknown",title="传输状态未知";
    if([4,5,6].includes(version)&&(node.shadowtls==null||typeof tls==="boolean")){
        if(obfs==="http"&&version!==6&&!tls){label="HTTP 混淆";kind="http";title="HTTP 混淆"}
        else if(obfs===""&&!tls){label="无混淆";kind="none";title="未启用混淆"}
        else if((obfs===""||obfs==null)&&tls&&version!==4){label="STLS v3";kind="stls";title="Shadow-TLS v3"}
    }
    const tone=kind==="stls"?"border-teal-600/50 text-teal-700 dark:text-teal-300":kind==="http"?"border-primary/40 text-primary":"text-muted-foreground";
    return Q.jsx(nKt,{variant:"outline",title,className:"shrink-0 whitespace-nowrap px-1.5 py-0 text-[10px] font-medium "+tone,"data-xse-transport-label":kind,"data-xse-stls-label":kind==="stls"?"true":undefined,children:label});
}
function XseRc2UdpRelayBadge(node){
    const requested=node?.udp_relay===true,active=node?.udp_relay_active===true,available=node?.udp_relay_available===true;
    const label=!available?"UDP 不可用":requested?(active?"UDP 开/生效":"UDP 开/待生效"):"UDP 关/未生效";
    const tone=active?"border-teal-600/50 text-teal-700 dark:text-teal-300":requested?"border-amber-500/50 text-amber-700 dark:text-amber-300":"text-muted-foreground";
    return Q.jsx(nKt,{variant:"outline",title:`UDP 中继：请求${requested?"开启":"关闭"} · ${active?"已生效":"未生效"}`,className:"shrink-0 whitespace-nowrap px-1.5 py-0 text-[10px] font-medium "+tone,"data-xse-udp-relay-label":"true","data-xse-udp-relay-request":requested?"true":"false","data-xse-udp-relay-active":active?"true":"false",children:label});
}
function XseRc2DeploymentStatus(node,failed){
    if(failed)return "unknown";
    if(node.native_machine_active===false||node.machine_admission_enabled===false||
        node.snell_runtime_status==="credential_disabled")return "inactive";
    return ["online","offline","never_seen"].includes(node.snell_runtime_status)?node.snell_runtime_status:"unknown";
}
function XseRc2Deployment({node,t,failed}){
    const machine=node.machine;
    if(node.association_state==="detached")return Q.jsx("span",{className:"text-xs text-muted-foreground",children:"未关联服务器"});
    if(node.association_state==="draining")return Q.jsx("span",{className:"text-xs text-muted-foreground",children:"正在取消关联"});
    if(node.machine_id==null)return Q.jsx(G5t,{node,machine:null,t});
    const status=XseRc2DeploymentStatus(node,failed);
    const name=machine?.name||"SID:"+node.machine_id;
    if(status==="unknown"||status==="never_seen")return Q.jsxs("div",{className:"flex items-center gap-1.5 text-xs",children:[
        Q.jsx("span",{children:name}),Q.jsx(nKt,{variant:"outline",children:status==="never_seen"?"从未上报":"状态未知"})]});
    return Q.jsx(G5t,{node,machine:{name,xseSnellStatus:status},t});
}
function XseRc2NodeColumns(refetch,t,machines,inventoryFailed=false){
    const base=Z5t(refetch,t,machines).filter(column=>column.id!=="select"&&column.id!=="actions");
    const cols=base.map(column=>{
        const key=column.id??column.accessorKey;
        if(key==="machine")return {...column,cell:({row})=>Q.jsx(XseRc2Deployment,{node:row.original,t,failed:inventoryFailed})};
        if(key==="show")return {...column,cell:({row})=>Q.jsx(XseRc2NodeVisibility,{node:row.original,refetch,inventoryFailed}),size:50};
        if(key==="name")return {...column,size:330,cell:({row})=>Q.jsxs("div",{className:"flex items-center min-w-0 gap-1.5 outline-none","data-xse-node-name":"true",children:[Q.jsx(XseRc2NodeResourceIndicator,{node:row.original,inventoryFailed}),Q.jsx("span",{title:row.original.name,className:"min-w-0 truncate cursor-default whitespace-nowrap text-left font-medium transition-colors hover:text-primary",children:row.original.name}),Q.jsx(nKt,{variant:"outline",className:"shrink-0 px-1.5 py-0 text-[10px] font-medium",style:{borderColor:sqt.snell,color:sqt.snell},"data-xse-snell-version-label":"true",children:"Snell v"+row.original.version}),XseRc2SnellTransportBadge(row.original),XseRc2UdpRelayBadge(row.original)]})};
        if(key==="online")return {...column,cell:({row})=>Q.jsx("span",{className:"font-mono",children:row.original.online})};
        if(key==="type")return {...column,cell:({row})=>Q.jsxs("span",{className:"font-mono text-xs",children:["Snell V",row.original.version," · ",row.original.mode]})};
        if(key==="traffic")return {...column,cell:({row})=>{const x=XseRc2BigTraffic(row.original);return Q.jsxs("div",{className:"font-mono text-xs leading-5",children:[Q.jsx("div",{children:x.conflict?"统计基线冲突":XseRc2FormatBytes(x.observed)}),Q.jsxs("div",{className:x.conflict?"text-[10px] text-destructive":"text-[10px] text-muted-foreground",children:["累计 "+XseRc2FormatBytes(x.lifetime),x.limit!=="0"?" · 上限 "+XseRc2FormatBytes(x.limit):""]})]})}};
        return column;
    });
    cols.push({accessorKey:"state",header:({column})=>Q.jsx(eQt,{column,title:"状态"}),cell:({row})=>Q.jsx(nKt,{variant:"secondary","data-xse-node-state":"true",className:"font-normal",children:XseRc2NodeStateOptions().find(x=>x.value===row.original.state)?.label??row.original.state}),filterFn:(row,id,value)=>!Array.isArray(value)||!value.length||value.includes(row.getValue(id)),enableSorting:false,size:82});
    cols.push({id:"actions",header:({column})=>Q.jsx(eQt,{className:"justify-end",column,title:"操作"}),cell:({row})=>Q.jsx(XseRc2NodeAction,{node:row.original,refetch,inventoryFailed}),enableSorting:false,size:50});
    return cols;
}
function XseRc2NodeSummary({rows}){
    const c=XseRc2NodeCounts(rows);
    return Q.jsxs("div",{className:"ml-auto flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground",role:"status","data-xse-node-summary":"true",children:[Q.jsx("span",{children:"总数 "+c.total}),Q.jsx("span",{children:"草稿 "+c.draft}),Q.jsx("span",{children:"启用 "+c.enabled}),Q.jsx("span",{children:"停止 "+c.stopped}),Q.jsx("span",{children:"已删除 "+c.retired}),Q.jsx("span",{children:"已发布 "+c.published}),Q.jsx("span",{children:"运行已上报 "+c.observed})]});
}
function XseRc2SnellToolbar({table,refetch,groups,machines,isLoading,isError,rows,machineId}){
    const filtered=table.getState().columnFilters.length>0;
    const machineOptions=[{label:"独立历史节点",value:"__standalone__"},...machines.map(m=>({label:`${m.name} · SID:${m.id}`,value:String(m.id)}))];
    return Q.jsxs("div",{className:"space-y-2",children:[isError&&Q.jsxs("div",{role:"alert",className:"flex items-center gap-2 rounded-lg border p-3 text-sm",children:[Q.jsx("span",{children:"Snell 节点读取失败，当前数据不可确认。"}),Q.jsx(Lf,{variant:"outline",size:"sm",onClick:refetch,children:"重试"})]}),Q.jsxs("div",{className:"flex flex-wrap items-center gap-2","data-xse-node-toolbar":"true",children:[Q.jsx(v5t,{snellOnly:true,hideTrigger:Boolean(machineId)}),Q.jsx(u8e,{placeholder:"搜索 Snell 节点",value:table.getColumn("name")?.getFilterValue()??"",onChange:e=>table.getColumn("name")?.setFilterValue(e.target.value),className:"h-8 w-[240px]"}),table.getColumn("machine")&&Q.jsx(b5t,{column:table.getColumn("machine"),title:"服务器",options:machineOptions}),table.getColumn("group_ids")&&Q.jsx(b5t,{column:table.getColumn("group_ids"),title:"权限组",options:groups.map(g=>({label:g.name,value:String(g.id)}))}),table.getColumn("state")&&Q.jsx(b5t,{column:table.getColumn("state"),title:"状态",options:XseRc2NodeStateOptions()}),Q.jsx(Lf,{variant:"outline",size:"sm",onClick:refetch,disabled:isLoading,children:"刷新"}),filtered&&Q.jsx(Lf,{variant:"ghost",size:"sm",onClick:()=>table.resetColumnFilters(),children:"清除筛选"}),Q.jsx(XseRc2NodeSummary,{rows})]})]});
}

// P04.7.5: host resource samples and node runtime are distinct, and neither
// is substituted by native xboard-node metrics or zero-filled when missing.
function XseRc2MetricFresh(sample,now){
    return Boolean(sample&&Number.isSafeInteger(sample.observed_at)&&sample.observed_at>0&&Number.isSafeInteger(sample.cache_ttl)&&sample.cache_ttl>0&&sample.cache_ttl<=1800&&now>=sample.observed_at&&now-sample.observed_at<sample.cache_ttl);
}
function XseRc2ResourceView(node,status,now){
    const unknown={host:null,runtime:null};
    if(!node||node.native_machine_id==null||!status||Number(status.machine_id)!==Number(node.native_machine_id)||Number(status.scope_id)!==Number(node.scope_id))return unknown;
    const sample=status.snell_load,metric=n=>Number.isSafeInteger(n)&&n>=0;
    let host=null,runtime=null;
    if(status.snell_runtime_status==="online"&&XseRc2MetricFresh(sample,now)&&metric(sample.mem_used)&&metric(sample.mem_total)&&sample.mem_total>0&&sample.mem_used<=sample.mem_total&&metric(sample.disk_used)&&metric(sample.disk_total)&&sample.disk_total>0&&sample.disk_used<=sample.disk_total){
        const percent=(used,total)=>Math.round(1000*used/total)/10;
        const cpu=metric(sample.cpu_basis_points)&&sample.cpu_basis_points<=10000?sample.cpu_basis_points/100:null;
        host={cpu,memory:percent(sample.mem_used,sample.mem_total),disk:percent(sample.disk_used,sample.disk_total),mem_used:sample.mem_used,mem_total:sample.mem_total,disk_used:sample.disk_used,disk_total:sample.disk_total,observed_at:sample.observed_at};
    }
    const found=Array.isArray(status.nodes)?status.nodes.filter(x=>Number(x.id)===Number(node.node_id)&&Number(x.revision)===Number(node.revision)):[],r=found.length===1&&found[0].activated===true?found[0].runtime:null;
    if(node.state==="enabled"&&XseRc2MetricFresh(r,now)&&metric(r.online_users)&&r.online_users<=2000&&metric(r.connections)&&r.connections>=r.online_users&&r.connections<=1000000){
        runtime={quality:XseShadowQuality(node,r,now),online:r.online_users,connections:r.connections,kernel:typeof r.metrics?.kernel_status==="boolean"?r.metrics.kernel_status:null,observed_at:r.observed_at};
    }
    return {host,runtime};
}
function XseRc2ResourceBar({label,value,detail}){
    return Q.jsxs("div",{className:"space-y-1",children:[
        Q.jsxs("div",{className:"flex items-center justify-between gap-2 text-[11px]",children:[Q.jsx("span",{className:"font-semibold",children:label}),Q.jsx("span",{className:"font-mono",children:value===null?"—":value+"%"})]}),
        detail&&Q.jsx("div",{className:"text-[10px] opacity-80",children:detail}),
        value!==null&&Q.jsx("div",{className:"h-1 overflow-hidden rounded-full bg-neutral-500/30",children:Q.jsx("div",{className:value>=90?"h-full bg-red-500":value>=70?"h-full bg-yellow-500":"h-full bg-emerald-500",style:{width:value+"%"}})})
    ]});
}
function XseRc2NodeResourceIndicator({node,inventoryFailed}){
    const [open,setOpen]=H.useState(false),[status,setStatus]=H.useState(null),[error,setError]=H.useState(""),[now,setNow]=H.useState(()=>Math.floor(Date.now()/1000));
    H.useEffect(()=>{
        if(!open||inventoryFailed||node.native_machine_id==null)return;
        let live=true;setStatus(null);setError("");setNow(Math.floor(Date.now()/1000));
        const get=window.xseRc2NodeMachineStatus;
        if(typeof get!=="function"){setError("监控接口尚未就绪");return}
        const load=()=>get(node.native_machine_id,node.scope_id).then(data=>{if(live){setStatus(data);setError("");setNow(Math.floor(Date.now()/1000))}}).catch(()=>{if(live){setStatus(null);setError("服务器监控读取失败")}});
        load();
        const timer=setInterval(()=>{if(live)setNow(Math.floor(Date.now()/1000))},3000);
        return()=>{live=false;clearInterval(timer)};
    },[open,node.native_machine_id,node.scope_id,inventoryFailed]);
    const {host,runtime}=XseRc2ResourceView(node,inventoryFailed?null:status,now);
    const fresh=XseRc2MetricFresh(node.runtime,Math.floor(Date.now()/1000));
    const dot=node.state!=="enabled"?"bg-muted-foreground/40":fresh&&node.runtime.metrics?.kernel_status===true?"bg-emerald-500/80 shadow-sm shadow-emerald-500/50":fresh&&node.runtime.metrics?.kernel_status===false?"bg-destructive/80 shadow-sm shadow-destructive/50":"bg-yellow-500/80 shadow-sm shadow-yellow-500/50";
    const bytes=(u,t)=>XseRc2FormatBytes(String(u))+" / "+XseRc2FormatBytes(String(t));
    return Q.jsx(Zot,{delayDuration:150,children:Q.jsxs(Yot,{open,onOpenChange:setOpen,children:[
        Q.jsx(Xot,{asChild:true,children:Q.jsx("button",{type:"button",className:"inline-flex size-2.5 shrink-0 cursor-pointer items-center justify-center rounded-full transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring","aria-label":"节点资源状态","data-xse-node-resource":"true",children:Q.jsx("span",{className:"size-2.5 rounded-full "+dot})})}),
        Q.jsx(Qot,{side:"top",align:"center",sideOffset:10,className:"w-[260px] p-3",children:Q.jsxs("div",{"data-xse-resource-card":"true",className:"space-y-3",children:[
            Q.jsxs("div",{className:"space-y-1",children:[
                Q.jsxs("div",{className:"flex flex-wrap items-center gap-1.5",children:[Q.jsx(nKt,{variant:"outline",className:"px-1.5 py-0 text-[10px] font-medium",style:{borderColor:sqt.snell,color:sqt.snell},"data-xse-snell-version-label":"true",children:"Snell v"+node.version}),XseRc2SnellTransportBadge(node),XseRc2UdpRelayBadge(node)]}),
                Q.jsx("p",{className:"text-[10px] opacity-80",children:node.runtime_observed?"已上报运行状态":"运行状态未知"})
            ]}),
            Q.jsx("p",{className:"font-medium",children:"所属服务器资源"}),
            inventoryFailed?Q.jsx("p",{children:"节点目录不可确认，请先刷新"}):node.native_machine_id==null?Q.jsx("p",{children:"历史独立节点，无托管服务器资源"}):error?Q.jsx("p",{children:error}):!status?Q.jsx("p",{children:"正在读取监控…"}):!host?Q.jsx("p",{children:"服务器资源未上报或已过期"}):Q.jsxs(Q.Fragment,{children:[
                Q.jsx(XseRc2ResourceBar,{label:"CPU 使用率",value:host.cpu}),
                Q.jsx(XseRc2ResourceBar,{label:"内存使用",value:host.memory,detail:bytes(host.mem_used,host.mem_total)}),
                Q.jsx(XseRc2ResourceBar,{label:"磁盘使用",value:host.disk,detail:bytes(host.disk_used,host.disk_total)}),
                Q.jsx("p",{className:"text-[10px] opacity-80",children:"服务器上报："+new Date(host.observed_at*1000).toLocaleString()})
            ]}),
            Q.jsxs("div",{className:"space-y-1 border-t border-current/20 pt-2 text-[11px]",children:[
                Q.jsx("p",{className:"font-medium",children:"Snell 节点运行"}),
                Q.jsx("p",{children:"运行状态："+(runtime?.kernel===true?"正常":runtime?.kernel===false?"异常":"未知")}),
                Q.jsx("p",{children:"在线用户："+(runtime?runtime.online:"—")}),
                Q.jsx("p",{children:"连接数："+(runtime?runtime.connections:"—")}),
                runtime?.quality?.stats&&Q.jsx("p",{className:"leading-relaxed",children:"Shadow-TLS v3 · "+runtime.quality.stats.map(([k,v])=>k+" "+v).join(" · ")}),
                Q.jsx("p",{className:"text-[10px] opacity-80",children:runtime?"节点上报："+new Date(runtime.observed_at*1000).toLocaleString():"未上报或版本/采样已过期"})
            ]})
        ]})})
    ]})});
}
