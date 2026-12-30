'use strict';
// P04.3.1: pure request planning only; no fetch or mutation. Never send a Snell ID to native qL.
function XseRc2NodeContract(){
    const fail=message=>{throw new Error(message)};
    function id(value){
        if(typeof value!=="number"&&!(typeof value==="string"&&/^[1-9]\d*$/.test(value)))fail("无效资源 ID");
        const n=Number(value);if(!Number.isSafeInteger(n)||n<1)fail("无效资源 ID");return n;
    }
    function port(value){const n=id(value);if(n<1024||n>65535)fail("端口须为 1024–65535");return n;}
    function string(value,max,pattern){
        if(typeof value!=="string"||!value||value.trim()!==value||Array.from(value).length>max||pattern.test(value))fail("文本字段无效");return value;
    }
    function name(value){return string(value,100,/[\x00-\x1f\x7f,=\[\]]/u);}
    function tags(value){
        if(!Array.isArray(value)||value.length>20)fail("标签无效");
        const result=value.map(x=>string(x,32,/[\x00-\x1f\x7f]/u));
        if(new Set(result).size!==result.length)fail("标签重复");return result;
    }
    function rate(value){
        const s=String(value);if(!/^\d{1,3}(?:\.\d{1,2})?$/.test(s)||Number(s)<0.01||Number(s)>100)fail("倍率须为 0.01–100，最多两位小数");return s;
    }
    function groups(values){
        if(!Array.isArray(values)||values.length<1||values.length>50)fail("请选择权限组");
        const g=values.map(id);if(new Set(g).size!==g.length)fail("权限组重复");return g;
    }
    function bytes(value){
        if(typeof value!=="string"||!/^(0|[1-9]\d*)$/.test(value)||BigInt(value)>9223372036854775807n)fail("流量上限字节数无效");return value;
    }
    function gibToBytes(value){
        if(typeof value!=="string"||!/^\d{1,10}(?:\.\d{1,9})?$/.test(value))fail("流量上限 GB 无效");
        const [whole,fraction=""]=value.split("."),d=10n**BigInt(fraction.length);
        const result=((BigInt(whole)*d+BigInt(fraction||"0"))*1073741824n+d/2n)/d;
        return bytes(String(result));
    }
    function protocol(values,context){
        const v=id(values.version),mode=values.mode,obfs=values.obfs??"",host=values.obfs_host??"";
        const v45=context?.v45===true;
        if(![4,5,6].includes(v)||!["default","unshaped"].includes(mode)||v!==6&&mode!=="default")fail("协议版本或模式无效");
        if((v===4||obfs||host)&&!v45)fail("托管 V4/HTTP 混淆未启用");
        if(!["","http"].includes(obfs)||obfs&&(v===6||values.shadowtls_enabled))fail("HTTP 混淆仅支持 V4/V5，不能与 Shadow-TLS 同用");
        if(v===4&&values.shadowtls_enabled)fail("此版本不支持 V4 + Shadow-TLS");
        if(typeof host!=="string"||host&&(obfs!=="http"||host.length>253||!host.split(".").every(x=>/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i.test(x))))fail("HTTP 混淆 Host 无效");
        return {version:v,mode,...(v45?{obfs:obfs||null,obfs_host:host?host.toLowerCase():null}:{})};
    }
    function udpRelayEligible(values,context){
        const version=Number(values?.version),obfs=String(values?.obfs??""),tls=values?.shadowtls_enabled===true;
        const compatible=!tls&&((version===4||version===5)?["","http"].includes(obfs):version===6&&obfs==="");
        return compatible&&context?.udp_relay_available===true;
    }
    function udpRelay(values,context){
        const enabled=values?.udp_relay===undefined?false:values.udp_relay;
        if(typeof enabled!=="boolean")fail("UDP 中继开关无效");
        if(enabled&&!udpRelayEligible(values,context))fail("当前版本或传输方式不支持 UDP 中继");
        return enabled;
    }
    function policy(values){
        const code=values.code===""||values.code===null?null:string(values.code,64,/[^A-Za-z0-9_.-]/);
        if(typeof values.rate_time_enable!=="boolean"||!Array.isArray(values.rate_time_ranges)||values.rate_time_ranges.length>48)fail("分时倍率无效");
        const enabled=values.rate_time_enable;
        if(enabled!==Boolean(values.rate_time_ranges.length))fail("分时倍率开关与时间段不一致");
        const ranges=values.rate_time_ranges.map(r=>{
            const {start,end}=r;
            if(!/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(start)||!/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(end)||start>end)fail("分时区间无效");
            return {start,end,rate:rate(r.rate)};
        }).sort((a,b)=>a.start.localeCompare(b.start));
        for(let i=1;i<ranges.length;i++)if(ranges[i].start<=ranges[i-1].end)fail("分时区间重叠");
        return {code,tags:tags(values.tags),transfer_enable:bytes(values.transfer_enable),rate_time_enable:enabled,rate_time_ranges:ranges};
    }
    function eligible(machines,scopes){
        if(!Array.isArray(machines)||!Array.isArray(scopes))fail("服务器目录无效");
        const native=new Map(),scopeIds=new Set(),bound=new Set(),out=[];
        for(const m of machines){
            const mid=id(m.id);if(native.has(mid)||typeof m.is_active!=="boolean")fail("原生服务器目录不一致");
            native.set(mid,m);
        }
        for(const s of scopes){
            const sid=id(s.id);if(scopeIds.has(sid))fail("授权范围重复");scopeIds.add(sid);
            if(s.kind!=="machine")continue;
            const mid=id(s.native_machine_id);
            if(bound.has(mid)||typeof s.enabled!=="boolean"||typeof s.machine_admission_enabled!=="boolean")fail("服务器授权范围不一致");
            bound.add(mid);
            if(s.enabled&&s.machine_admission_enabled&&native.get(mid)?.is_active===true)out.push({machine_id:mid,scope_id:sid,name:native.get(mid).name});
        }
        return out;
    }
    function scopeFor(values,context){
        const mid=id(values.machine_id);
        const choice=eligible(context.machines,context.scopes).find(x=>x.machine_id===mid);
        if(!choice)fail("服务器未启用 Snell 接入");
        return choice.scope_id;
    }
    function assertOrdinaryFields(values){
        if(values.parent_id!==undefined&&values.parent_id!==null&&String(values.parent_id)!=="0")fail("Snell 不支持原生父节点");
        for(const k of ["route_ids","custom_outbounds","custom_routes","ips","excludes"]){
            if(values[k]!==undefined&&(!Array.isArray(values[k])||values[k].length))fail("Snell 不支持此原生协议字段："+k);
        }
        if(values.listen_address)fail("Snell 监听地址由独立运行组件配置");
    }
    function identity(row,expected){
        if(!row||!expected||id(row.node_id)!==id(expected.node_id)||id(row.scope_id)!==id(expected.scope_id)||id(row.revision)!==id(expected.revision))fail("节点身份或版本已变化，请刷新");
        if(!["draft","enabled","stopped"].includes(row.state))fail("节点已退役或状态未知");
        return {scope_id:id(row.scope_id),node_id:id(row.node_id),revision:id(row.revision)};
    }
    function common(values,context){
        assertOrdinaryFields(values);
        const transport=protocol(values,context);
        return {name:name(values.name),rate:rate(values.rate),group_ids:groups(values.group_ids),...transport,...policy(values),udp_relay:udpRelay(values,context)};
    }
    function endpoint(values){
        const host=string(values.host,253,/[^A-Za-z0-9.-]/);
        if(!/^[A-Za-z0-9]/.test(host)||port(values.port)!==port(values.server_port))fail("Snell 要求有效地址及相同的内外端口");
        return {host,port:port(values.port)};
    }
    function create(values,context){
        if(values.id!==undefined&&values.id!==null)fail("不能将已有节点转换为 Snell");
        const scope_id=scopeFor(values,context);
        const data={scope_id,...common(values,context),...endpoint(values),network_mode:true,ingress_preview:false};
        if(values.shadowtls_enabled){
            const sni=context.scopes.find(s=>Number(s.id)===scope_id)?.shadowtls_remote_sni;
            if(!sni||values.sni!==sni||String(values.handshake_port)!=="443")fail("服务器握手配置已变化，请重新选择并确认");
            transportFields(values,{network_mode:true,shadowtls_available:true,native_machine_id:values.machine_id,port:values.port,shadowtls_remote_sni:sni});
            data.inherit_shadowtls_sni=sni;
        }
        return {path:"/create",data};
    }
    function editDraft(values,context,row,expected){
        const key=identity(row,expected);
        if(row.state!=="draft")fail("已使用节点只能编辑元数据或进入独立维护流程");
        if(scopeFor(values,context)!==key.scope_id||id(values.machine_id)!==id(row.native_machine_id))fail("禁止修改节点服务器绑定");
        if(values.id!=null&&id(values.id)!==key.node_id)fail("节点身份不匹配");
        const ep=endpoint(values);
        const fields=common(values,context);
        if(row.shadowtls?.enabled&&(fields.version!==row.version||fields.mode!==row.mode||fields.obfs))fail("请先通过独立传输流程处理 Shadow-TLS");
        // Draft endpoint edits are still revision-bound and are validated by
        // the backend against native port reservations.  Keep the transport
        // follow-up as a separate second write when STLS also changes.
        return {path:"/edit",data:{...key,...fields,...ep}};
    }
    function metadata(values,row,expected){
        const key=identity(row,expected);
        return {path:"/metadata",data:{...key,name:name(values.name),tags:tags(values.tags)}};
    }
    function transportFields(values,row){
        if(row.network_mode!==true||row.shadowtls_available!==true||row.native_machine_id==null)fail("当前服务器未开放托管网络 Shadow-TLS");
        if(typeof values.shadowtls_enabled!=="boolean")fail("传输开关无效");
        if(!values.shadowtls_enabled)return {shadowtls_enabled:false,network_transport:true};
        if(![5,6].includes(Number(values.version??row.version))||(values.obfs??row.obfs??"")!=="")fail("Shadow-TLS v3 仅支持未启用 HTTP 混淆的 V5 或 V6");
        const sni=string(values.sni,253,/[^a-z0-9.-]/);
        if(!/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(sni)||/^[0-9.]+$/.test(sni))fail("TLS 后端证书域名无效");
        const p=id(values.handshake_port);
        if(p===443){
            if(row.shadowtls_remote_sni!==sni)fail("请刷新并使用服务器上报的远端握手域名");
        }else{
            port(p);
            if(row.shadowtls_remote_sni)fail("此服务器已指定远端 TLS 握手服务");
        }
        if(p===port(row.port))fail("握手端口必须与 Snell 监听端口不同");
        return {shadowtls_enabled:true,network_transport:true,handshake_port:p,sni};
    }
    function transport(values,row,expected){
        const key=identity(row,expected);
        if(row.state!=="draft")fail("已使用节点须走维护流程");
        return {path:"/transport/draft",data:{...key,...transportFields(values,row)}};
    }
    function usedTransport(values,row,expected){
        const key=identity(row,expected);
        if(!["enabled","stopped"].includes(row.state)||![5,6].includes(Number(row.version))||row.obfs||
           Number(values.version)!==Number(row.version)||values.obfs)fail("此节点不允许变更 Shadow-TLS");
        return {scope_id:key.scope_id,action:"transport",source_node_id:key.node_id,source_revision:key.revision,...transportFields(values,row)};
    }
    function route(selected,editing){
        if(typeof selected!=="string"||!selected)fail("请选择协议");
        if(editing&&(editing.type==="snell")!==(selected==="snell"))fail("禁止跨原生协议与 Snell 转换");
        return selected==="snell"?"snell":"native";
    }
    return {eligible,create,editDraft,metadata,transport,usedTransport,route,gibToBytes,udpRelayEligible,udpRelay};
}
if(typeof module!=='undefined'&&module.exports)module.exports=XseRc2NodeContract;
if(typeof globalThis!=='undefined')globalThis.XseRc2NodeContract=XseRc2NodeContract;
