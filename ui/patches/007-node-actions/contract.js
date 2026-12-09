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
        const key=identity(row),current=String(row.state);
        if(!["enable","stop","retire"].includes(action))fail("节点操作无效");
        if(action==="enable"&&current!=="stopped"&&current!=="draft")fail("启用前必须是草稿或已停止节点");
        if(action==="stop"&&current!=="enabled")fail("只有启用节点可以停止");
        if(action==="retire"&&!['draft','stopped'].includes(current))fail("退役前必须先停止节点");
        return {path:"/state",data:{...key,action}};
    }
    function reset(row,expected){
        const key=identity(row);
        if(!Number.isSafeInteger(Number(expected))||Number(expected)<0)fail("统计版本无效");
        return {path:"/usage/reset",data:{...key,expected_sequence:Number(expected)}};
    }
    function eligibleTarget(target){
        if(!target||target.kind!=="machine"||!target.native_machine_id||target.enabled!==true||target.machine_admission_enabled!==true)fail("目标服务器未启用 Snell 接入");
        return id(target.id,"目标 Scope");
    }
    function copy(row,target,values){
        const source=identity(row);
        if(row.state==="retired"||row.native_machine_id==null)fail("历史独立节点不可复制");
        if(row.shadowtls?.enabled)fail("请先停用 Shadow-TLS 再复制");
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
        if(kind==="reset"&&(response.display_only!==true||!Number.isSafeInteger(Number(response.usage_reset_sequence))||Number(response.usage_reset_sequence)!==Number(expectedSequence)+1))fail("统计重置响应不是下一展示基线");
        if(kind==="publication"&&(!["publish","unpublish"].includes(expectedAction)||response.publication_enabled!==(expectedAction==="publish")))fail("发布响应状态不匹配");
        if(kind==="metadata"&&response.metadata_only!==true)fail("元数据响应不是专用接口");
        if(kind==="state"&&(!['enable','stop','retire'].includes(expectedAction)||response.state!==({enable:'enabled',stop:'stopped',retire:'retired'})[expectedAction]||response.published!==false))fail("状态响应不安全");
        if(kind==="copy"&&(id(response.node_id,"响应节点 ID")===id(expected.node_id,"源节点 ID")||id(response.revision,"响应版本")!==1||response.state!=="draft"||response.enabled!==false||response.published!==false||id(response.scope_id,"目标 Scope ID")!==id(expectedTargetScope,"期望目标 Scope ID")||id(response.source_node_id,"源节点 ID")!==id(expected.node_id,"期望节点 ID")||response.source_retired!==false))fail("复制响应不安全");
        return response;
    }
    function publicationView(row){
        const valid=typeof row?.publication_enabled==="boolean"&&typeof row?.published==="boolean"&&(!row.published||row.publication_enabled);
        const checked=valid&&row.publication_enabled===true;
        const mutable=valid&&row.native_machine_id!=null&&row.state==="enabled"&&row.network_mode===true;
        const canToggle=mutable&&(checked||row.network_ready===true);
        return {checked,canToggle,label:!valid?"状态未知":row.published?"已发布":checked?"待就绪":"未发布",
            reason:!valid?"发布状态不可确认":!mutable?"仅支持已启用的托管网络节点":!canToggle?"节点最新授权尚未就绪":checked?"取消订阅发布":"发布至订阅"};
    }
    function publication(row,action){
        const key=identity(row),view=publicationView(row);
        if(!view.canToggle||!["publish","unpublish"].includes(action)||(action==="publish")===view.checked)fail("发布状态或网络就绪条件不满足，请刷新");
        return {path:"/publication",data:{...key,action}};
    }
    function menu(row){
        const items=["detail"];
        if(!row||row.state==="retired"||row.native_machine_id==null||!["draft","enabled","stopped"].includes(row.state))return items;
        items.push(row.state==="draft"?"edit":"metadata");
        if(!row.shadowtls?.enabled)items.push("copy");
        if(Number.isSafeInteger(Number(row.usage_reset_sequence))&&Number(row.usage_reset_sequence)>=0)items.push("reset");
        items.push("separator");
        if(row.state==="enabled")items.push("stop");else items.push("enable","retire");
        return items;
    }
    return {identity,metadata,state,reset,copy,detail,response,eligibleTarget,menu,publicationView,publication};
}
if(typeof module!=="undefined"&&module.exports)module.exports=XseRc2NodeActionContract;
if(typeof globalThis!=="undefined")globalThis.XseRc2NodeActionContract=XseRc2NodeActionContract;
