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
        if(![5,6].includes(version)||!["default","unshaped"].includes(mode)||version===5&&mode!=="default")throw Error("Snell 协议版本无效");
        if(!["draft","enabled","stopped","retired"].includes(row.state))throw Error("Snell 节点状态无效");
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
            port,server_port:publicPort,group_ids:ids,groups:ids.map(group=>gm.get(group)||{id:Number(group),name:"#"+group}),
            show:Boolean(row.published),enabled:row.state==="enabled",online:online==null?"—":Number(online),u:trafficUpload,d:trafficDownload,
            usage_baseline_upload:baselineUpload,usage_baseline_download:baselineDownload,transfer_enable:transfer,
            runtime_observed:Boolean(runtime),xseSnellManaged:true};
    });
}
function XseRc2BigTraffic(row){
    const lifetime=BigInt(XseRc2Counter(row.u))+BigInt(XseRc2Counter(row.d));
    const baseline=BigInt(XseRc2Counter(row.usage_baseline_upload))+BigInt(XseRc2Counter(row.usage_baseline_download));
    return {lifetime:String(lifetime),observed:lifetime>=baseline?String(lifetime-baseline):null,limit:XseRc2Counter(row.transfer_enable),conflict:lifetime<baseline};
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
function XseRc2NodeStateOptions(){return [{value:"draft",label:"草稿"},{value:"enabled",label:"启用"},{value:"stopped",label:"停止"},{value:"retired",label:"退役"}]}
function XseRc2NodeColumns(refetch,t,machines,inventoryFailed=false){
    const base=Z5t(refetch,t,machines).filter(column=>column.id!=="select"&&column.id!=="actions");
    const cols=base.map(column=>{
        const key=column.id??column.accessorKey;
        if(key==="show")return {...column,cell:({row})=>Q.jsx(XseRc2NodeVisibility,{node:row.original,refetch,inventoryFailed}),size:72};
        if(key==="name")return {...column,cell:({row})=>Q.jsxs("div",{className:"space-y-0.5",children:[Q.jsx("span",{className:"font-medium",children:row.original.name}),Q.jsxs("div",{className:"flex flex-wrap items-center gap-1",children:[
            Q.jsx(nKt,{variant:"outline",className:"px-1.5 py-0 text-[10px] font-medium",style:{borderColor:sqt.snell,color:sqt.snell},"data-xse-snell-version-label":"true",children:"Snell v"+row.original.version}),
            row.original.shadowtls?.enabled===true&&Q.jsx(nKt,{variant:"outline",className:"px-1.5 py-0 text-[10px] border-teal-600/50 text-teal-700 dark:text-teal-300","data-xse-stls-label":"true",children:"STLS"})
        ]}),Q.jsx("span",{className:"block text-[10px] text-muted-foreground",children:row.original.runtime_observed?"已上报运行状态":"运行状态未知"})]})};
        if(key==="online")return {...column,cell:({row})=>Q.jsx("span",{className:"font-mono",children:row.original.online})};
        if(key==="type")return {...column,cell:({row})=>Q.jsxs("span",{className:"font-mono text-xs",children:["Snell V",row.original.version," · ",row.original.mode]})};
        if(key==="traffic")return {...column,cell:({row})=>{const x=XseRc2BigTraffic(row.original);return Q.jsxs("div",{className:"font-mono text-[10px]",children:[Q.jsx("div",{children:"累计 "+XseRc2FormatBytes(x.lifetime)}),Q.jsx("div",{className:x.conflict?"text-destructive":"text-muted-foreground",children:x.conflict?"统计基线冲突":"本期 "+XseRc2FormatBytes(x.observed)}),x.limit!=="0"&&Q.jsx("div",{className:"text-muted-foreground",children:"上限 "+XseRc2FormatBytes(x.limit)})]})}};
        return column;
    });
    cols.push({accessorKey:"state",header:({column})=>Q.jsx(eQt,{column,title:"状态"}),cell:({row})=>Q.jsx("span",{className:"font-mono text-xs",children:XseRc2NodeStateOptions().find(x=>x.value===row.original.state)?.label??row.original.state}),filterFn:(row,id,value)=>!Array.isArray(value)||!value.length||value.includes(row.getValue(id)),enableSorting:false,size:90});
    cols.push({id:"actions",header:({column})=>Q.jsx(eQt,{className:"justify-end",column,title:"操作"}),cell:({row})=>Q.jsx(XseRc2NodeAction,{node:row.original}),enableSorting:false,size:50});
    return cols;
}
function XseRc2NodeSummary({rows}){
    const c=XseRc2NodeCounts(rows);
    return Q.jsxs("div",{className:"flex flex-wrap gap-2 text-xs text-muted-foreground",role:"status","data-xse-node-summary":"true",children:[Q.jsx("span",{children:"总数 "+c.total}),Q.jsx("span",{children:"草稿 "+c.draft}),Q.jsx("span",{children:"启用 "+c.enabled}),Q.jsx("span",{children:"停止 "+c.stopped}),Q.jsx("span",{children:"退役 "+c.retired}),Q.jsx("span",{children:"已发布 "+c.published}),Q.jsx("span",{children:"运行已上报 "+c.observed})]});
}
function XseRc2SnellToolbar({table,refetch,groups,machines,isLoading,isError,rows,machineId}){
    const filtered=table.getState().columnFilters.length>0;
    const machineOptions=[{label:"独立历史节点",value:"__standalone__"},...machines.map(m=>({label:`${m.name} · SID:${m.id}`,value:String(m.id)}))];
    return Q.jsxs("div",{className:"space-y-2",children:[Q.jsx(XseRc2NodeSummary,{rows}),isError&&Q.jsxs("div",{role:"alert",className:"flex items-center gap-2 rounded-lg border p-3 text-sm",children:[Q.jsx("span",{children:"Snell 节点读取失败，当前数据不可确认。"}),Q.jsx(Lf,{variant:"outline",size:"sm",onClick:refetch,children:"重试"})]}),Q.jsxs("div",{className:"flex flex-wrap items-center gap-2",children:[Q.jsx(v5t,{snellOnly:true,hideTrigger:Boolean(machineId)}),Q.jsx(u8e,{placeholder:"搜索 Snell 节点",value:table.getColumn("name")?.getFilterValue()??"",onChange:e=>table.getColumn("name")?.setFilterValue(e.target.value),className:"h-8 w-[180px]"}),table.getColumn("machine")&&Q.jsx(b5t,{column:table.getColumn("machine"),title:"服务器",options:machineOptions}),table.getColumn("group_ids")&&Q.jsx(b5t,{column:table.getColumn("group_ids"),title:"权限组",options:groups.map(g=>({label:g.name,value:String(g.id)}))}),table.getColumn("state")&&Q.jsx(b5t,{column:table.getColumn("state"),title:"状态",options:XseRc2NodeStateOptions()}),Q.jsx(Lf,{variant:"outline",size:"sm",onClick:refetch,disabled:isLoading,children:"刷新"}),filtered&&Q.jsx(Lf,{variant:"ghost",size:"sm",onClick:()=>table.resetColumnFilters(),children:"清除筛选"})]})]});
}
