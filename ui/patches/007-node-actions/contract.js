// P04.5: pure, revision-bound managed Snell action contracts.
function XseRc2NodeActionContract(){
    const fail=message=>{throw Error(message)};
    const id=(value,label)=>{const n=Number(value);if(!Number.isSafeInteger(n)||n<1)fail(label+" 无效");return n};
    const revision=row=>({scope_id:id(row?.scope_id,"Scope ID"),node_id:id(row?.node_id??row?.id,"节点 ID"),revision:id(row?.revision,"节点版本")});
    const identity=(row,expected)=>{
        const actual=revision(row),want=revision(expected??row);
        if(actual.scope_id!==want.scope_id||actual.node_id!==want.node_id||actual.revision!==want.revision)fail("节点身份或版本已变化，请刷新");
        if(!["draft","enabled","stopped"].includes(String(row.state)))fail("退役或未知状态不可操作");
        return actual;
    };
    const tags=values=>{
        if(!Array.isArray(values)||values.length>20)fail("标签无效");
        const out=values.map(value=>{if(typeof value!=="string"||value.trim()!==value||value.length>32||/[\x00-\x1f\x7f]/.test(value))fail("标签无效");return value});
        if(new Set(out).size!==out.length)fail("标签重复");return out;
    };
    const name=value=>{if(typeof value!=="string"||!value||value.trim()!==value||value.length>100||/[\x00-\x1f\x7f,=\[\]]/.test(value))fail("节点名称无效");return value};
    function metadata(row,values){
        const key=identity(row),label=name(values.name);
        return {path:"/metadata",data:{...key,name:label,tags:tags(values.tags)}};
    }
    function state(row,action){
        if(["draining","detached"].includes(row?.association_state))fail("正在取消关联或尚未关联服务器");
        const key=identity(row),current=String(row.state);
        if(!["enable","stop","retire","delete"].includes(action))fail("节点操作无效");
        if(action==="enable"&&current!=="stopped"&&current!=="draft")fail("启用前必须是草稿或已停止节点");
        if(action==="stop"&&current!=="enabled")fail("只有启用节点可以停止");
        if(action==="retire"&&!['draft','stopped'].includes(current))fail("退役前必须先停止节点");
        if(action==="delete"&&!['draft','enabled','stopped'].includes(current))fail("节点已删除或状态未知");
        return {path:"/state",data:{...key,action}};
    }
    const canRebind=row=>row?.association_state==="detached"&&["draft","stopped"].includes(row.state)&&
        row.published===false&&row.publication_enabled===false;
    const originalAvailable=row=>row?.native_machine_active!==false&&row?.scope_enabled!==false&&row?.machine_admission_enabled!==false;
    const udpCompatible=row=>{
        const version=Number(row?.version),obfs=String(row?.obfs??""),tls=row?.shadowtls?.enabled===true||row?.shadowtls_enabled===true;
        return !tls&&((version===4||version===5)?["","http"].includes(obfs):version===6&&obfs==="");
    };
    function udpRelayView(row){
        const requested=row?.udp_relay===true,active=row?.udp_relay_active===true;
        const state=String(row?.state??""),bound=row?.native_machine_id!==null&&row?.native_machine_id!==undefined;
        let reason="";
        if(!bound)reason="仅支持已绑定原生 Machine 的托管 Snell 节点";
        else if(state==="retired")reason="已退役节点不支持 UDP 中继";
        else if(["detached","draining"].includes(String(row?.association_state??"")))reason="未关联或正在取消关联的节点不支持 UDP 中继";
        else if(!["draft","enabled","stopped"].includes(state))reason="当前节点状态不支持 UDP 中继";
        else if(!udpCompatible(row))reason="仅支持 V4/V5（可带 HTTP 混淆）及 plain V6，Shadow-TLS 不支持";
        else if(row?.udp_relay_available!==true)reason="面板未开放 UDP 中继能力";
        const available=!reason;
        return {requested,active,available,canToggle:available,reason:reason||"可在此切换请求状态；生效状态以节点回报为准"};
    }
    function udpRelay(row,value,expected){
        const key=identity(row,expected);
        if(typeof value!=="boolean")fail("UDP 中继开关无效");
        const view=udpRelayView(row);
        if(!view.canToggle)fail(view.reason);
        if(value===view.requested)fail("UDP 中继请求未变化");
        return {path:"/udp",data:{...key,udp_relay:value}};
    }
    function rebind(row,expected){
        if(!canRebind(row))fail("仅已取消关联且未启用、未发布的节点可重新绑定");
        if(!originalAvailable(row))fail("原服务器不可用或 Snell 接入已关闭");
        return {path:"/rebind",data:identity(row,expected)};
    }
    function deleteNode(row){return state(row,"delete")}
    function reset(row,expected){
        const key=identity(row);
        if(!Number.isSafeInteger(Number(expected))||Number(expected)<0)fail("统计版本无效");
        return {path:"/usage/reset",data:{...key,kind:"traffic",expected_sequence:Number(expected)}};
    }
    function eligibleTarget(target){
        if(!target||target.kind!=="machine"||!target.native_machine_id||target.enabled!==true||target.machine_admission_enabled!==true)fail("目标服务器未启用 Snell 接入");
        return id(target.id,"目标 Scope");
    }
    function copy(row,target,values){
        const source=identity(row);
        if(row.state==="retired"||row.native_machine_id==null)fail("历史独立节点不可复制");
        const scope=eligibleTarget(target),label=name(values.name),host=values.host;
        if(typeof host!=="string"||!/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/.test(host))fail("复制地址无效");
        const port=id(values.port,"复制端口");if(port<1024||port>65535)fail("复制端口无效");
        return {path:"/copy",data:{source_scope_id:source.scope_id,source_node_id:source.node_id,source_revision:source.revision,scope_id:scope,name:label,host,port,relocate_draft:false}};
    }
    function detail(row){
        const key=revision(row);return {node_id:key.node_id,scope_id:key.scope_id,revision:key.revision,state:String(row.state),native_machine_id:row.native_machine_id==null?null:id(row.native_machine_id,"服务器 ID"),name:String(row.name??""),version:Number(row.version),mode:String(row.mode??""),published:Boolean(row.published),publication_enabled:Boolean(row.publication_enabled),runtime_observed:Boolean(row.runtime_observed),online:row.online??"—",lifetime:String(row.u??"0"),observed:String(row.usage_baseline_upload??"0")};
    }
    function response(response,expected,kind,expectedSequence,expectedAction,expectedTargetScope){
        if(!response)fail("Snell 操作响应为空");
        if(kind!=="copy"&&id(response.node_id,"响应节点 ID")!==id(expected.node_id,"期望节点 ID"))fail("Snell 操作响应身份不匹配");
        if(kind!=="copy"&&response.scope_id!==undefined&&id(response.scope_id,"响应 Scope ID")!==id(expected.scope_id,"期望 Scope ID"))fail("Snell 操作响应身份不匹配");
        if(kind!=="copy"){
            if(kind==="reset"&&response.revision!==undefined&&id(response.revision,"响应版本")!==id(expected.revision,"期望版本"))fail("统计重置响应版本无效");
            if(kind!=="reset"&&id(response.revision,"响应版本")!==id(expected.revision,"期望版本")+1)fail("Snell 操作响应版本无效");
        }
        if(kind==="reset"&&(response.display_only!==false||response.traffic_period_reset!==true||
            !Number.isSafeInteger(Number(response.usage_reset_sequence))||Number(response.usage_reset_sequence)!==Number(expectedSequence)+1||
            !Number.isSafeInteger(Number(response.traffic_period_sequence))||Number(response.traffic_period_sequence)!==Number(expectedSequence)+1))fail("流量周期重置响应无效");
        if(kind==="publication"&&(!["publish","unpublish"].includes(expectedAction)||response.publication_enabled!==(expectedAction==="publish")))fail("发布响应状态不匹配");
        if(kind==="metadata"&&response.metadata_only!==true)fail("元数据响应不是专用接口");
        if(kind==="udp"&&(response.scope_id===undefined||id(response.scope_id,"响应 Scope ID")!==id(expected.scope_id,"期望 Scope ID")||
            typeof response.udp_relay!=="boolean"||typeof response.udp_relay_active!=="boolean"||response.udp_relay!==expectedAction))fail("UDP 中继响应状态不匹配");
        if(kind==="rebind"&&(response.scope_id!==expected.scope_id||response.association_state!=="attached"))fail("重新绑定响应不匹配，请刷新");
        if(kind==="state"&&(!['enable','stop','retire','delete'].includes(expectedAction)||response.state!==({enable:'enabled',stop:'stopped',retire:'retired',delete:'retired'})[expectedAction]||response.published!==false||expectedAction==='delete'&&response.deleted!==true))fail("状态响应不安全");
        if(kind==="copy"&&(id(response.node_id,"响应节点 ID")===id(expected.node_id,"源节点 ID")||id(response.revision,"响应版本")!==1||response.state!=="draft"||response.enabled!==false||response.published!==false||id(response.scope_id,"目标 Scope ID")!==id(expectedTargetScope,"期望目标 Scope ID")||id(response.source_node_id,"源节点 ID")!==id(expected.node_id,"期望节点 ID")||response.source_retired!==false))fail("复制响应不安全");
        return response;
    }
    function publicationView(row){
        const valid=typeof row?.publication_enabled==="boolean"&&typeof row?.published==="boolean"&&(!row.published||row.publication_enabled);
        const checked=valid&&row.publication_enabled===true;
        const mutable=valid&&row.native_machine_id!=null&&row.state==="enabled"&&row.network_mode===true;
        const canToggle=mutable&&(checked||row.network_ready===true);
        const tls=row.shadowtls;
        const mismatch=tls?.enabled&&(Number(tls.handshake_port)===443
            ? !row.shadowtls_remote_sni||tls.sni!==row.shadowtls_remote_sni
            : Boolean(row.shadowtls_remote_sni));
        return {checked,canToggle,label:!valid?"状态未知":row.published?"已发布":checked?"待就绪":"未发布",
            reason:!valid?"发布状态不可确认":!mutable?"仅支持已启用的托管网络节点":!canToggle?(mismatch?"Shadow-TLS 握手配置与服务器上报不一致或已过期，请刷新并核对服务器配置":"节点最新授权尚未就绪"):checked?"取消订阅发布":"发布至订阅"};
    }
    function publication(row,action){
        const key=identity(row),view=publicationView(row);
        if(!view.canToggle||!["publish","unpublish"].includes(action)||(action==="publish")===view.checked)fail("发布状态或网络就绪条件不满足，请刷新");
        return {path:"/publication",data:{...key,action}};
    }
    function menu(row){
        // Keep the native primary order stable across draft/used states. The
        // state-specific controls follow the four primary entries as extras.
        const items=["edit","copy","reset","separator","delete","detail","udp"];
        if(row&&["draft","stopped"].includes(String(row.state)))items.push("enable");
        else if(row&&row.state==="enabled")items.push("stop");
        if(row?.association_state==="detached"&&row.state!=="retired")items.push("rebind");
        return items;
    }
    function menuState(row,{inventoryFailed=false}={}){
        const active=!["draining","detached"].includes(row?.association_state)&&Boolean(row)&&["draft","enabled","stopped"].includes(String(row.state));
        const historical=!row||row.native_machine_id==null||row.state==="retired"||!active;
        const unavailable=inventoryFailed?"Snell 节点目录读取失败，请先刷新":null;
        const udp=udpRelayView(row);
        const reasons={
            edit:unavailable||(historical?"历史或已删除节点只读":null),
            copy:unavailable||(historical?"历史独立节点不可复制":null),
            reset:unavailable||(historical?"历史或已删除节点只读":null),
            delete:unavailable||(historical?"节点已删除或状态未知":null),
            enable:unavailable||(historical?"历史或已删除节点只读":["draft","stopped"].includes(row.state)?null:"仅草稿或停止节点可启用"),
            stop:unavailable||(historical?"历史或已删除节点只读":row.state==="enabled"?null:"仅启用节点可停止"),
            rebind:unavailable||(!canRebind(row)?"节点须处于停用且未发布状态":!originalAvailable(row)?"原服务器不可用或 Snell 接入已关闭":null),
            udp:unavailable||(udp.canToggle?null:udp.reason),
            detail:null
        };
        return menu(row).map(key=>key==="separator"?{key}:({key,disabled:Boolean(reasons[key]),reason:reasons[key]||""}));
    }
    return {identity,metadata,state,rebind,delete:deleteNode,reset,copy,detail,response,eligibleTarget,menu,menuState,publicationView,publication,udpRelayView,udpRelay};
}
if(typeof module!=="undefined"&&module.exports)module.exports=XseRc2NodeActionContract;
if(typeof globalThis!=="undefined")globalThis.XseRc2NodeActionContract=XseRc2NodeActionContract;
