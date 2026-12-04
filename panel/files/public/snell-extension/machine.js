'use strict';
/* Source-owned UAT workspace, not a modification of upstream React internals. */
(function(){
    const ORIGIN='https://cloud-test.ijeko.com';
    const NATIVE_ROUTE='#/server/machine?xse-native=1';
    const SNELL_INSTALL='https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';
    const isPreview=(origin,hash)=>origin===ORIGIN&&/^#\/server\/machine\/?(?:\?xse-preview=1)?$/.test(hash);
    function positive(value){
        const n=Number(value);
        if(!Number.isSafeInteger(n)||n<=0)throw Error('资源 ID 无效');
        return n;
    }
    function basePath(path){
        if(!/^\/api\/v2\/[A-Za-z0-9_-]+$/.test(path))throw Error('管理 API 路径无效');
        return path;
    }
    function adminToken(storage,now=Date.now()){
        let entry;
        try{entry=JSON.parse(storage.getItem('XBOARD_ACCESS_TOKEN')||'null');}
        catch(_){throw Error('管理员登录已失效，请重新登录');}
        if(!entry||typeof entry.value!=='string'||!/^Bearer [^\s]+$/.test(entry.value)||
            (entry.expire!=null&&(!Number.isFinite(Number(entry.expire))||Number(entry.expire)<=now)))
            throw Error('管理员登录已失效，请重新登录');
        return entry.value;
    }
    function nativeCommand(command,machineId,origin){
        if(origin!==ORIGIN||typeof command!=='string')throw Error('仅允许 UAT 安装命令');
        const m=/^curl -fsSL https:\/\/raw\.githubusercontent\.com\/cedar2025\/xboard-node\/dev\/install\.sh \| sudo bash -s -- --mode machine --panel 'https:\/\/cloud-test\.ijeko\.com' --token '[A-Za-z0-9]{32}' --machine-id ([1-9][0-9]*)$/.exec(command);
        if(!m||positive(m[1])!==positive(machineId))throw Error('原生安装命令与 UAT 面板或 Machine 不匹配，请检查原生 app_url；未显示凭证');
        return command;
    }
    function snellCommand(state,machineId,origin){
        if(origin!==ORIGIN||state.installer_url!==SNELL_INSTALL||positive(state.machine_id)!==positive(machineId)||
            !/^[a-f0-9]{64}$/.test(state.token||''))throw Error('Snell 安装凭证或面板版本不匹配');
        return "curl -fsSL '"+SNELL_INSTALL+"' | sudo bash -s -- --panel '"+ORIGIN+"' --token '"+state.token+
            "' --scope-id "+positive(state.scope_id)+" --machine-id "+positive(machineId);
    }
    function number(value){
        if(value==null||value===''||typeof value==='boolean')return null;
        const n=Number(value);return Number.isFinite(n)&&n>=0?n:null;
    }
    function percent(v,t){v=number(v);t=number(t);return v===null||t===null||t===0?null:Math.min(100,100*v/t);}
    function bytes(v){
        let n=number(v);if(n===null)return '—';
        const units=['B','KB','MB','GB','TB'];let i=0;
        while(n>=1024&&i<units.length-1){n/=1024;i++;}
        return n.toFixed(i?2:0)+' '+units[i];
    }
    function loadMetrics(load){
        const cpu=number(load?.cpu);
        return {cpu:cpu===null?null:Math.min(100,cpu),mem:percent(load?.mem?.used,load?.mem?.total),disk:percent(load?.disk?.used,load?.disk?.total),
            memText:number(load?.mem?.total)>0?bytes(load.mem.used)+' / '+bytes(load.mem.total):'—',
            diskText:number(load?.disk?.total)>0?bytes(load.disk.used)+' / '+bytes(load.disk.total):'—',
            netText:number(load?.net?.in_speed)!==null&&number(load?.net?.out_speed)!==null?'↓'+bytes(load.net.in_speed)+'/s  ↑'+bytes(load.net.out_speed)+'/s':'—',
            updated:number(load?.updated_at)};
    }
    function historySeries(rows,hours,now=Date.now()/1000){
        if(![1,6,12,24].includes(hours)||!Array.isArray(rows)||rows.length>1440)throw Error('负载历史格式无效');
        const start=now-hours*3600;
        return rows.map(r=>({time:number(r.recorded_at),cpu:number(r.cpu),mem:percent(r.mem_used,r.mem_total),disk:percent(r.disk_used,r.disk_total)}))
            .filter(r=>r.time!==null&&r.time>=start&&r.time<=now+5).sort((a,b)=>a.time-b.time)
            .map(r=>({...r,x:Math.max(0,Math.min(1,(r.time-start)/(hours*3600))),cpu:r.cpu===null?null:Math.min(100,r.cpu)}));
    }
    function snellHistorySeries(data,machine,hours){
        if(!data||positive(data.machine_id)!==machine||data.range_hours!==hours||data.retention_hours!==24||
            data.resolution_seconds!==60||!Number.isSafeInteger(data.server_now)||data.server_now<=0||
            !Array.isArray(data.samples)||data.samples.length>1440)throw Error('Snell 历史格式无效');
        const start=data.server_now-hours*3600;
        const bp=v=>Number.isInteger(v)&&v>=0&&v<=10000?v/100:null;
        return data.samples.map(r=>({time:number(r.recorded_at),cpu:bp(r.cpu_basis_points),mem:percent(r.mem_used,r.mem_total),
            disk:percent(r.disk_used,r.disk_total),component:bp(r.component_cpu_basis_points),
            rss:number(r.component_rss_bytes)===null?null:r.component_rss_bytes/1048576,
            nativeCPU:bp(r.native_cpu_basis_points),nativeRSS:number(r.native_rss_bytes)===null?null:r.native_rss_bytes/1048576,
            nativeProcesses:number(r.native_processes),generation:number(r.runtime_generation),interval:number(r.report_interval)}))
            .filter(r=>r.time!==null&&r.time>start&&r.time<=data.server_now)
            .sort((a,b)=>a.time-b.time)
            .map(r=>({...r,x:(r.time-start)/(hours*3600)}));
    }
    // Preview conventions, not assertions about unpublished React thresholds.
    const nativeFresh=(timestamp,now)=>number(timestamp)>0&&now-Number(timestamp)>=-5&&now-Number(timestamp)<=120;
    function snellFresh(sample,now){
        if(!sample||!Number.isInteger(sample.report_interval)||sample.report_interval<10||sample.report_interval>600||
            sample.cache_ttl!==Math.max(300,sample.report_interval*3)||!(number(sample.observed_at)>0))return false;
        const age=now-Number(sample.observed_at);
        return age>=-5&&age<sample.cache_ttl&&age<=Math.max(120,sample.report_interval*2);
    }
    function relative(timestamp,now=Date.now()/1000){
        if(!(number(timestamp)>0))return '-';
        const age=Math.max(0,now-Number(timestamp));
        if(age<60)return Math.floor(age)+'s';
        if(age<3600)return Math.floor(age/60)+'m';
        if(age<86400)return Math.floor(age/3600)+'h';
        return Math.floor(age/86400)+'d';
    }
    function snellHostLoad(sample){
        if(!sample||number(sample.observed_at)===null)return null;
        return {cpu:number(sample.cpu_basis_points)===null?null:sample.cpu_basis_points/100,
            mem:{used:sample.mem_used,total:sample.mem_total},disk:{used:sample.disk_used,total:sample.disk_total},
            updated_at:sample.observed_at};
    }
    function machineView(m,s,now=Date.now()/1000){
        const mid=positive(m.id);
        if(!s||positive(s.machine_id)!==mid)throw Error('服务器目录身份不一致，请刷新');
        const active=!!m.is_active,snellLoad=snellHostLoad(s.snell_load),useSnell=!nativeFresh(m.load_status?.updated_at,now)&&snellLoad&&snellFresh(s.snell_load,now);
        const load=loadMetrics(useSnell?snellLoad:m.load_status);
        const nativeOnline=active&&nativeFresh(m.last_seen_at,now);
        const snellOnline=active&&s.admission_available===true&&s.snell_runtime_status==='online'&&number(s.snell_last_seen_at)>0&&now-Number(s.snell_last_seen_at)>=-5&&now-Number(s.snell_last_seen_at)<=60;
        const last=Math.max(number(m.last_seen_at)??0,number(s.snell_last_seen_at)??0);
        const state=!active?'disabled':nativeOnline||snellOnline?'online':last?'offline':'never';
        const nativeCount=number(m.servers_count),extensionCount=number(s.snell_nodes_count);
        if(nativeCount===null||extensionCount===null||!Number.isSafeInteger(nativeCount)||!Number.isSafeInteger(extensionCount))throw Error('节点统计格式无效');
        const high=state==='online'&&(useSnell?snellFresh(s.snell_load,now):nativeFresh(load.updated,now))&&[load.cpu,load.mem,load.disk].some(v=>v!==null&&v>=80);
        return {id:mid,name:String(m.name??''),notes:String(m.notes??''),state,nativeOnline,snellOnline,snellEnabled:s.snell_enabled===true,scope:s.scope_id,
            last,load,high,loadSource:useSnell?'snell':'native',snellLoad:s.snell_load??null,nativeCount,extensionCount,count:nativeCount+extensionCount,machine:m};
    }
    function summary(rows){return {total:rows.length,online:rows.filter(r=>r.state==='online').length,offline:rows.filter(r=>r.state!=='online').length,high:rows.filter(r=>r.high).length,nodes:rows.reduce((sum,r)=>sum+r.count,0)};}
    function filterMachines(rows,query){
        const search=String(query.search??'').trim().toLowerCase();
        return rows.filter(r=>(!search||[r.id,r.name,r.notes].some(v=>String(v).toLowerCase().includes(search)))&&
            (!query.state||(query.state==='high'?r.high:r.state===query.state))&&
            (!query.nodes||(query.nodes==='with'?r.count>0:query.nodes==='empty'?r.count===0:r.extensionCount>0)));
    }
    function mergeNodes(native,snell){
        if(!Array.isArray(native)||!Array.isArray(snell))throw Error('关联节点格式无效');
        const seen=new Set(),out=[];
        for(const [rows,extension] of [[native,false],[snell,true]]){
            for(const n of rows){
                const id=positive(n.id);
                if(seen.has(id)||(!extension&&n.type==='snell')||(extension&&n.type!=='snell'))throw Error('关联节点边界冲突');
                seen.add(id);
                out.push({id,name:String(n.name??''),type:extension?'Snell':String(n.type??''),
                    address:String(n.host??'')+':'+String(n.port??''),
                    activated:extension?!!n.activated:!!n.enabled,extension,revision:n.revision,runtime:extension?n.runtime:null,shadowtls:extension?n.shadowtls:null,
                    state:extension?(n.activated?'已激活':'草稿 / 已停止'):(n.enabled?'已启用':'已禁用')});
            }
        }
        return out;
    }
    if(typeof module!=='undefined'&&module.exports){module.exports={isPreview,positive,basePath,adminToken,nativeCommand,snellCommand,mergeNodes,loadMetrics,historySeries,snellHistorySeries,machineView,summary,filterMachines,relative};return;}
    const dialog=document.getElementById('xse-machine-preview');
    if(!dialog||location.origin!==ORIGIN)return;
    const $=name=>document.getElementById('xsem-'+name);
    const form=$('form');
    let epoch=0,busy=false,controller=null,machines=[],selected=null,editing=null,editInitial=null,detailState=null,historyHours=6,candidates=[],catalog=new Map(),page=1,sortKey='',sortDirection=1;
    const notice=message=>{$('notice').textContent=message;};
    const live=()=>dialog.open&&isPreview(location.origin,location.hash);
    function clearSecret(){
        for(const key of ['native','snell']){
            $(key+'-value').value='';$(key+'-secret').hidden=true;
        }
        $('native-token').value='';$('native-token-box').hidden=true;
        $('rotation-token').value='';$('rotation-secret').hidden=true;$('rotation-command').textContent='';
        $('secrets').hidden=true;
    }
    function secret(kind,command){
        if(!live()||document.hidden)return;
        $(kind+'-value').value=command;$(kind+'-secret').hidden=false;$('secrets').hidden=false;
    }
    function resetEditor(){
        editing=null;editInitial=null;form.reset();$('editor').hidden=true;
    }
    function resetDetail(){
        selected=null;detailState=null;clearSecret();$('maintenance').hidden=true;$('snell-load-card').hidden=true;$('nodes').replaceChildren();$('detail').hidden=true;
        $('bootstrap').disabled=true;$('native-command').disabled=true;$('view-native-token').disabled=true;$('reset-native-token').disabled=true;
        $('associate-box').hidden=true;$('associate-select').replaceChildren();candidates=[];
        $('history-chart').replaceChildren();$('history-status').textContent='';$('history-legend').hidden=true;clearSnellHistory('');historyHours=6;
    }
    function disconnect(){
        epoch++;controller?.abort();controller=null;busy=false;dialog.removeAttribute('aria-busy');
        machines=[];catalog.clear();page=1;sortKey='';sortDirection=1;resetEditor();resetDetail();$('list').replaceChildren();$('count').textContent='';
        for(const k of ['total','online-count','offline-count','high-count','total-nodes'])$(k).textContent='—';
        $('summary-online').textContent='';$('summary-high').textContent='';$('search').value='';$('filter-state').value='';$('filter-nodes').value='';notice('');
    }
    function leave(){
        if(isPreview(location.origin,location.hash))location.hash=NATIVE_ROUTE;
        if(dialog.open)dialog.close();
        disconnect();
    }
    async function request(route,data){
        if(!live())throw Error('管理窗口已关闭');
        const current=epoch;
        const token=adminToken(window.localStorage);
        const response=await fetch(basePath(dialog.dataset.adminBase)+route,{
            method:data===undefined?'GET':'POST',headers:{Authorization:token,Accept:'application/json','Content-Type':'application/json'},
            body:data===undefined?undefined:JSON.stringify(data),cache:'no-store',credentials:'same-origin',
            redirect:'error',referrerPolicy:'no-referrer',signal:controller.signal
        });
        if(current!==epoch||!live())throw Error('管理窗口已关闭');
        if(response.status===401||response.status===403){
            clearSecret();resetEditor();resetDetail();machines=[];catalog.clear();renderList();
            throw Error('管理员登录已失效或权限不足');
        }
        if(!response.ok)throw Error(response.status===409?'状态冲突，请刷新后确认':response.status===422?'参数校验失败':response.status===404?'接口未启用或资源不存在':'请求失败 HTTP '+response.status);
        const result=await response.json();
        if(current!==epoch||!live())throw Error('管理窗口已关闭');
        return result;
    }
    async function native(route,data){
        const result=await request('/server/machine/'+route,data);
        if(result.status!=='success'||!Object.prototype.hasOwnProperty.call(result,'data'))throw Error('原生接口返回异常');
        return result.data;
    }
    const snell=(route,data)=>request('/snell/product/machine/'+route,data);
    async function manage(route,data){
        const r=await request('/server/manage/'+route,data);
        if(r.status!=='success'||!Object.prototype.hasOwnProperty.call(r,'data'))throw Error('原生节点接口返回异常');
        return r.data;
    }
    function showNativeToken(token){
        if(!/^[A-Za-z0-9]{32}$/.test(token||''))throw Error('原生 Token 格式异常');
        if(!live()||document.hidden)return;
        $('native-token').value=token;$('native-token-box').hidden=false;$('secrets').hidden=false;
    }
    function renderLoad(load,online){
        const v=loadMetrics(load);
        for(const [key,txt] of [['cpu',v.cpu===null?'—':v.cpu.toFixed(1)+'%'],['mem',v.memText],['disk',v.diskText]]){
            $(key).textContent=txt;const bar=$(key+'-bar');bar.hidden=v[key]===null;bar.value=v[key]??0;
        }
        $('net').textContent=v.netText;$('cpu-badge').textContent=v.cpu===null?'CPU —':'CPU '+v.cpu.toFixed(1)+'%';
        $('load-freshness').textContent=v.updated?'最近采样：'+date(v.updated)+(online?'':'（历史采样，当前离线）'):'暂无负载数据';
    }
    function drawGraph(target,points,hours,series,max,unit,label,gap){
        target.replaceChildren();
        if(!points.some(p=>series.some(([k])=>p[k]!==null)))return false;
        const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');
        svg.setAttribute('viewBox','0 0 560 190');svg.setAttribute('role','img');svg.setAttribute('aria-label',label);
        const el=(name,attrs,label)=>{const e=document.createElementNS(ns,name);for(const [k,v] of Object.entries(attrs))e.setAttribute(k,String(v));if(label!==undefined)e.textContent=label;svg.append(e);};
        for(const fraction of [0,.25,.5,.75,1]){const y=158-fraction*142,v=max*fraction;
            el('line',{x1:48,x2:548,y1:y,y2:y,stroke:'currentColor','stroke-opacity':.15});
            el('text',{x:43,y:y+4,'text-anchor':'end',fill:'currentColor','font-size':10},Number(v.toFixed(2))+unit);}
        for(const [key,color] of series){
            let seg=[],previous=null;
            const flush=()=>{if(seg.length>1)el('polyline',{points:seg.join(' '),fill:'none',stroke:color,'stroke-width':1.8});else if(seg.length===1){const [cx,cy]=seg[0].split(',');el('circle',{cx,cy,r:2.5,fill:color});}seg=[];};
            for(const p of points){if(p[key]===null||(previous&&gap(previous,p)))flush();if(p[key]!==null)seg.push((48+p.x*500)+','+(158-p[key]/max*142));previous=p;}flush();
        }
        el('text',{x:48,y:178,fill:'currentColor','font-size':10},'-'+hours+'h');el('text',{x:548,y:178,'text-anchor':'end',fill:'currentColor','font-size':10},'现在');
        target.append(svg);return true;
    }
    const hostSeries=[['cpu','#2563eb'],['mem','#0d9488'],['disk','#d97706']];
    function drawHistory(rows,hours){
        const points=historySeries(rows,hours);
        const ok=drawGraph($('history-chart'),points,hours,hostSeries,100,'%','原生 CPU、内存和磁盘占用率历史',(a,b)=>b.time-a.time>Math.max(300,hours*120));
        $('history-legend').hidden=!ok;$('history-status').textContent=ok?points.length+' 个采样点 · 最近 '+hours+' 小时':'暂无历史负载数据';
    }
    function clearSnellHistory(message){
        for(const id of ['snell-host-chart','snell-cpu-chart','snell-rss-chart','native-cpu-chart','native-rss-chart'])$(id).replaceChildren();
        $('snell-history-status').textContent=message;
    }
    function drawSnellHistory(data,machine,hours){
        const points=snellHistorySeries(data,machine,hours);
        clearSnellHistory(points.length?points.length+' 个采样点 · 最近 '+hours+' 小时':'暂无 Snell 历史负载数据');
        // Do not interpolate over a missed report or a maintenance epoch.
        const gap=(a,b)=>a.generation!==b.generation||b.time-a.time>Math.max(120,(a.interval??60)*2,(b.interval??60)*2);
        drawGraph($('snell-host-chart'),points,hours,hostSeries,100,'%','Snell 主机历史',gap);
        drawGraph($('snell-cpu-chart'),points,hours,[['component','#2563eb']],100,'%','Snell 组件 CPU 历史',gap);
        const peak=Math.max(1,...points.map(p=>p.rss??0)),max=Math.ceil(peak/Math.pow(10,Math.floor(Math.log10(peak))))*Math.pow(10,Math.floor(Math.log10(peak)));
        drawGraph($('snell-rss-chart'),points,hours,[['rss','#0d9488']],max,'','Snell 组件 RSS 历史（MiB）',gap);
        const nativeGap=(a,b)=>gap(a,b)||a.nativeProcesses!==b.nativeProcesses;
        const np=Math.max(1,...points.map(p=>p.nativeRSS??0)),nm=Math.ceil(np/Math.pow(10,Math.floor(Math.log10(np))))*Math.pow(10,Math.floor(Math.log10(np)));
        drawGraph($('native-cpu-chart'),points,hours,[['nativeCPU','#2563eb']],100,'%','原生组件 CPU 历史',nativeGap);
        drawGraph($('native-rss-chart'),points,hours,[['nativeRSS','#0d9488']],nm,'','原生组件 RSS 历史（MiB）',nativeGap);
    }
    async function loadHistory(hours=historyHours){
        if(!selected||![1,6,12,24].includes(hours))return;
        const machine=selected,current=epoch;
        historyHours=hours;
        for(const b of $('history-ranges').querySelectorAll('button'))b.setAttribute('aria-pressed',String(Number(b.dataset.hours)===hours));
        $('history-chart').replaceChildren();$('history-legend').hidden=true;$('history-status').textContent='正在读取历史负载…';
        clearSnellHistory(detailState?.scope_id?'正在读取 Snell 历史负载…':'');
        const valid=()=>selected===machine&&epoch===current&&live()&&historyHours===hours;
        await Promise.all([
            (async()=>{try{const rows=await native('history?machine_id='+machine+'&range_hours='+hours+'&limit=1440');if(valid())drawHistory(rows,hours);}
            catch(e){if(valid())$('history-status').textContent='负载历史读取失败，请重试';}})(),
            (async()=>{if(!detailState?.scope_id)return;try{const r=await snell('history?machine_id='+machine+'&range_hours='+hours);if(valid())drawSnellHistory(r,machine,hours);}
            catch(e){if(valid())clearSnellHistory('Snell 历史读取失败，请重试');}})()
        ]);
    }
    async function reloadDetail(){const id=selected,hours=historyHours;if(!id)return;await refresh();await showDetail(id,null,hours);}
    async function nodeMutation(n,detach=false){
        if(!selected||!detailState)throw Error('请刷新服务器详情');
        if(!window.confirm((detach?'解除关联':n.activated?'停用':'激活')+'节点 #'+n.id+'？'))return;
        if(n.extension){
            if(detach)throw Error('Snell 关联迁移需要独立结算流程');
            await request('/snell/product/state',{scope_id:positive(detailState.scope_id),node_id:n.id,revision:positive(n.revision),action:n.activated?'stop':'enable'});
        }else{
            const current=await native('nodes?machine_id='+selected);
            const row=current.find(x=>Number(x.id)===n.id&&x.type!=='snell');
            if(!row||!!row.enabled!==n.activated)throw Error('节点关联或激活状态已变化，请刷新');
            if(detach)await snell('link-native',{machine_id:selected,node_id:n.id,action:'detach',expected_enabled:n.activated});
            else await manage('update',{id:n.id,enabled:!n.activated});
        }
        await reloadDetail();notice('节点配置已更新');
    }
    function attachable(rows){
        if(!Array.isArray(rows)||rows.length>10000)throw Error('节点目录格式或规模超出范围');
        return rows.filter(n=>n.type!=='snell'&&(n.machine_id===null||n.machine_id===0)&&!n.parent_id)
            .map(n=>({id:positive(n.id),name:String(n.name??''),type:String(n.type??''),port:n.server_port,enabled:!!n.enabled}));
    }
    async function chooseExisting(){
        if(!selected||!detailState)throw Error('请刷新服务器详情');
        candidates=attachable(await manage('getNodes'));
        const select=$('associate-select');select.replaceChildren();
        for(const n of candidates){const o=document.createElement('option');o.value=String(n.id);o.textContent='#'+n.id+' '+n.name+' · '+n.type;select.append(o);}
        $('associate-save').disabled=candidates.length===0;$('associate-box').hidden=false;
        if(!candidates.length)notice('暂无可关联的未绑定原生节点');
    }
    const date=value=>Number(value)>0?new Date(Number(value)*1000).toLocaleString():'尚未连接';
    function cell(tr,value){const td=document.createElement('td');td.textContent=String(value??'');tr.append(td);return td;}
    function action(td,label,fn){
        const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',()=>task(fn));td.append(b);
    }
    const stateLabel={online:'在线',offline:'离线',never:'从未上报',disabled:'禁用'};
    function detailLine(parent,text,cls=''){
        const small=document.createElement('small');small.textContent=text;if(cls)small.className=cls;parent.append(small);return small;
    }
    function listRows(){
        const all=machines.filter(m=>catalog.has(Number(m.id))).map(m=>machineView(m,catalog.get(Number(m.id))));
        const filtered=filterMachines(all,{search:$('search').value,state:$('filter-state').value,nodes:$('filter-nodes').value});
        if(sortKey){
            const cmp=(a,b)=>sortKey==='name'?a.name.localeCompare(b.name,'zh-CN'):sortKey==='state'?stateLabel[a.state].localeCompare(stateLabel[b.state],'zh-CN'):a.last-b.last;
            filtered.sort((a,b)=>sortDirection*cmp(a,b)||a.id-b.id);
        }
        const size=Number($('size').value),pages=Math.max(1,Math.ceil(filtered.length/size));
        page=Math.min(pages,Math.max(1,page));return {all,filtered,pages,shown:filtered.slice((page-1)*size,page*size)};
    }
    function renderList(){
        const {all,filtered,pages,shown}=listRows(),totals=summary(all),body=$('list');body.replaceChildren();
        for(const [k,v] of [['total',totals.total],['online-count',totals.online],['offline-count',totals.offline],['high-count',totals.high],['total-nodes',totals.nodes]])$(k).textContent=String(v);
        $('summary-online').textContent='在线: '+totals.online+'/'+totals.total;$('summary-high').textContent='高负载: '+totals.high;
        for(const r of shown){
            const tr=document.createElement('tr'),name=cell(tr,'');
            const strong=document.createElement('strong');strong.textContent=r.name;name.append(strong);
            detailLine(name,'SID:'+r.id+' · '+stateLabel[r.state]+' · 最后心跳: '+relative(r.last)+' · 节点数: '+r.count);
            if(r.notes)detailLine(name,r.notes,'xsem-notes-preview');
            const health=cell(tr,stateLabel[r.state]);health.dataset.state=r.state;
            detailLine(health,'原生: '+(r.nativeOnline?'在线':r.machine.last_seen_at?'离线':'从未上报'));
            if(r.scope!=null)detailLine(health,'Snell: '+(!r.snellEnabled?'扩展关闭':r.snellOnline?'在线':catalog.get(r.id).snell_runtime_status==='never_seen'?'从未上报':'离线/不可用'));
            if(r.high)detailLine(health,'高负载','xsem-high');
            const load=cell(tr,'');
            if([r.load.cpu,r.load.mem,r.load.disk].every(v=>v===null))detailLine(load,'暂无负载数据');
            else {for(const [key,value] of [['CPU',r.load.cpu],['MEM',r.load.mem]]){
                detailLine(load,key+' '+(value===null?'—':Math.round(value)+'%'));
                if(value!==null){const bar=document.createElement('progress');bar.max=100;bar.value=value;bar.className='xsem-list-bar';load.append(bar);}
            }detailLine(load,'DISK '+r.load.diskText);detailLine(load,r.loadSource==='snell'?'主机采样：Snell':'主机采样：原生');}
            if(r.snellLoad)detailLine(load,'Snell RSS '+(r.snellLoad.component_rss_bytes===null?'—':bytes(r.snellLoad.component_rss_bytes))+' · 子进程 '+r.snellLoad.child_processes);
            const nodes=cell(tr,r.count);detailLine(nodes,r.count?'已承载节点':'暂无承载');if(r.extensionCount)detailLine(nodes,'原生 '+r.nativeCount+' · Snell '+r.extensionCount);
            action(nodes,'服务器详情',()=>showDetail(r.id));
            const heartbeat=cell(tr,relative(r.last));if(r.last)heartbeat.title=date(r.last);
            detailLine(heartbeat,r.load.updated?'负载上报: '+relative(r.load.updated):'暂无负载数据');
            const ops=cell(tr,'');action(ops,'详情',()=>showDetail(r.id));action(ops,'编辑',()=>showEditor(r.machine));
            const drop=document.createElement('button');drop.type='button';drop.textContent='删除';
            drop.disabled=r.count!==0||catalog.get(r.id).unused_scope!==true;
            drop.title=drop.disabled?'存在关联节点或已使用 Snell Scope，需先完成安全退役':'仅删除空服务器；未使用的 Snell 凭证将失效';
            drop.addEventListener('click',()=>task(async()=>{
                if(!window.confirm('删除空服务器 #'+r.id+' '+r.name+'？未使用的 Snell 凭证将失效。'))return;
                await native('drop',{id:r.id,xse_safe_delete:true});
                await refresh();notice('空服务器已删除');
            }));
            ops.append(drop);body.append(tr);
        }
        $('count').textContent='共 '+filtered.length+' 项';$('page-input').value=String(page);$('page').textContent='页，共 '+pages+' 页';
        $('first').disabled=$('prev').disabled=page===1;$('next').disabled=$('last').disabled=page===pages;
    }
    async function readCatalog(){
        let after=0,result=new Map();
        for(let i=0;i<10;i++){
            const data=await snell('catalog?after='+after+'&limit=100');
            if(!Array.isArray(data.items))throw Error('服务器扩展目录格式无效');
            for(const row of data.items){const mid=positive(row.machine_id);if(result.has(mid)||mid<=after)throw Error('重复或无序服务器 ID');result.set(mid,row);}
            if(data.next_after===null)return result;
            const next=positive(data.next_after);if(next<=after)throw Error('服务器扩展目录游标无效');after=next;
        }
        throw Error('服务器扩展目录超过安全加载范围');
    }
    async function refresh(){
        const [rows,supplement]=await Promise.all([native('fetch'),readCatalog()]);
        if(!Array.isArray(rows)||rows.length>1000)throw Error('服务器列表超过安全加载范围或格式无效');
        const ids=new Set();
        for(const row of rows){const mid=positive(row.id);if(ids.has(mid)||!supplement.has(mid))throw Error('服务器目录发生变化，请刷新');ids.add(mid);machineView(row,supplement.get(mid));}
        if(ids.size!==supplement.size)throw Error('服务器目录发生变化，请刷新');
        machines=rows;catalog=supplement;renderList();
    }
    async function showEditor(machine=null){
        resetDetail();resetEditor();
        let s=null;
        if(machine)s=await snell('status?machine_id='+positive(machine.id));
        if(s&&positive(s.machine_id)!==positive(machine.id))throw Error('服务器状态不匹配');
        editing=machine?positive(machine.id):null;
        editInitial=machine?{active:!!machine.is_active,snell:!!s.snell_enabled}:null;
        form.elements.name.value=machine?.name??'';
        form.elements.notes.value=machine?.notes??'';
        form.elements.is_active.checked=machine?!!machine.is_active:true;
        form.elements.snell_enabled.checked=machine?!!s.snell_enabled:false;
        $('editor-title').textContent=machine?'编辑服务器 #'+editing:'新建服务器';
        $('editor').hidden=false;form.elements.name.focus();
    }
    function renderDetail(m,s,nodes){
        $('detail-title').textContent=String(m.name);$('sid').textContent='SID:'+positive(m.id);
        const unified=!!document.getElementById('xse-node-preview');
        $('add-node').href=unified?'#/server/manage?xse-preview=1&machine='+positive(m.id)+'&create=1':'#/server/machine?xse-native=1';
        $('manage-nodes').href=unified?'#/server/manage?xse-preview=1&machine='+positive(m.id):'#/server/manage';
        $('add-node-note').textContent=unified?'新增节点时已选定当前服务器；原生协议仍使用原生表单。':'新增节点暂返回原生页面，请选择当前 SID 的服务器。';
        const view=machineView({...m,servers_count:nodes.filter(n=>!n.extension).length,last_seen_at:s.native_last_seen_at},{...s,snell_nodes_count:nodes.filter(n=>n.extension).length});
        const online=view.nativeOnline;
        $('online').textContent=stateLabel[view.state];$('online').dataset.state=view.state;
        $('detail-state').title='原生心跳: '+(view.nativeOnline?'在线':'离线')+' · Snell 心跳: '+(view.snellOnline?'在线':'离线/未启用');
        $('detail-state').textContent='服务器 '+(s.machine_active?'启用':'禁用')+' · Snell 扩展 '+(s.snell_enabled?'启用':'关闭');
        $('native-state').textContent='最后心跳：'+date(view.last)+' · 原生心跳：'+date(s.native_last_seen_at)+' · 节点数：'+nodes.length;
        $('notes').textContent=m.notes?'备注：'+m.notes:'';renderLoad(view.loadSource==='snell'?snellHostLoad(s.snell_load):m.load_status,view.loadSource==='snell'?view.snellOnline:online);
        $('load-freshness').textContent+=' · 来源：'+(view.loadSource==='snell'?'Snell 主机采样':'原生主机采样');renderSnellLoad(s);
        const state={not_configured:'未配置',credential_disabled:'认证已禁用',never_seen:'尚未连接',online:'心跳在线',offline:'心跳离线'};
        $('snell-state').textContent=(state[s.snell_runtime_status]??'未知')+' · 最近心跳：'+date(s.snell_last_seen_at);
        $('scope').textContent='Scope：'+(s.scope_id??'未创建')+' · 接入：'+(s.admission_available?'允许':'关闭');
        $('bootstrap').disabled=s.bootstrap_rotation_available!==true;renderMaintenance(s);
        $('native-command').disabled=false;$('view-native-token').disabled=false;$('reset-native-token').disabled=false;
        $('node-count').textContent=nodes.length+' 个节点';$('active-count').textContent=nodes.filter(n=>n.activated).length+' 个已激活';
        $('nodes').replaceChildren();
        for(const n of nodes){
            const tr=document.createElement('tr');for(const v of ['#'+n.id+' '+n.name,n.type,n.address])cell(tr,v);if(n.extension){
                    if(n.shadowtls?.enabled){const obs=n.runtime?.metrics?.applied_transport;const fresh=obs?.mode==='shadowtls-v3'&&obs.generation===n.shadowtls.generation&&n.runtime.metrics.kernel_status;detailLine(tr.children[0],fresh?'Shadow-TLS V3 已监听 · G'+obs.generation:'Shadow-TLS V3 已配置 · 监听待确认');if(fresh&&obs.outer){const o=obs.outer;detailLine(tr.children[0],'外层连接 '+o.active+' · 握手中 '+o.pending+' · 成功 '+o.handshake_completed_total+' · 未完成 '+o.handshake_failed_total+' · 维护取消 '+o.handshake_canceled_total+' · 拒绝 '+o.admission_rejected_total+'（本次监听累计）');}}
                    detailLine(tr.children[0],n.runtime?n.runtime.online_users+' 位在线 · '+n.runtime.connections+' 个连接':'在线会话：未获得有效上报');
                    if(n.runtime?.metrics)detailLine(tr.children[0],'活跃 IP 用户 '+n.runtime.metrics.active_users+' / 授权 '+n.runtime.metrics.total_users+' · 内核 '+(n.runtime.metrics.kernel_status?'运行':'未监听')+' · '+(n.runtime.transport==='websocket'?'WS':'HTTP'));
                }
            const td=document.createElement('td'),toggle=document.createElement('input');toggle.type='checkbox';toggle.setAttribute('role','switch');
            toggle.setAttribute('aria-label','激活节点 '+n.name);toggle.checked=n.activated;toggle.disabled=n.extension&&(!!s.maintenance||!n.activated&&!s.admission_available);
            toggle.addEventListener('change',()=>{toggle.checked=n.activated;task(()=>nodeMutation(n));});td.append(toggle);tr.append(td);
            const ops=document.createElement('td');
            if(!n.extension)action(ops,'解除关联',()=>nodeMutation(n,true));else ops.textContent='独立 Scope';
            tr.append(ops);$('nodes').append(tr);
        }
        $('detail').hidden=false;
    }
    function renderSnellLoad(s){
        $('snell-load-card').hidden=s.scope_id==null;
        const v=s.snell_load,host=snellHostLoad(v),fresh=snellFresh(v,Date.now()/1000);
        $('snell-host').textContent=host?'主机 CPU '+(host.cpu===null?'—':host.cpu.toFixed(2)+'%')+' · MEM '+bytes(v.mem_used)+' / '+bytes(v.mem_total)+' · 状态文件系统 '+bytes(v.disk_used)+' / '+bytes(v.disk_total):'暂无有效 Snell 主机负载上报';
        $('snell-component').textContent=v?'Snell 组件 CPU '+(v.component_cpu_basis_points===null?'—':(v.component_cpu_basis_points/100).toFixed(2)+'%')+' · RSS '+(v.component_rss_bytes===null?'—':bytes(v.component_rss_bytes))+' · 子进程 '+v.child_processes:'组件负载未知';
        const n=v?.native_component;
        $('native-component').textContent=n?'原生组件 CPU '+(n.cpu_basis_points===null?'—':(n.cpu_basis_points/100).toFixed(2)+'%')+' · RSS '+bytes(n.rss_bytes)+' · 进程 '+n.processes:'原生组件负载未知（无有效只读采样）';
        $('snell-load-freshness').textContent=v?'采样 '+date(v.observed_at)+' · 上报周期 '+v.report_interval+'s'+(fresh?'':' · 采样已过期，仅供参考')+(v.history_available===false?' · 历史写入失败':''):'';
    }
    function renderMaintenance(s){
        const op=s.maintenance??null;$('maintenance').hidden=s.scope_id==null;
        $('maint-rotate').disabled=!!op||s.snell_runtime_status==='credential_disabled';
        $('maint-retire').disabled=!!op||s.snell_runtime_status==='credential_disabled';
        $('maint-cancel').hidden=!op||op.state==='rotated';
        $('maint-reissue').hidden=!op||op.state!=='rotated'||!!op.new_token_seen_at;
        $('maint-finish').disabled=!op||!(op.state==='ready'&&op.proof_fresh||op.state==='rotated'&&op.new_token_seen_at);
        $('maint-finish').textContent=op?.action==='transport'?'确认应用新传输配置':op?.action==='policy'?'确认应用新计费策略':op?.action==='migrate'?'确认迁移并激活目标':op?.state==='rotated'?'恢复原接入状态':'完成维护';
        $('maintenance-state').textContent=!op?'无待处理任务':({draining:'等待节点排空',ready:op.proof_fresh?'节点证据就绪':'证据过期，等待重新确认',rotated:'等待新 Token 认证'}[op.state]??op.state);
        $('maintenance-note').textContent=op?'任务 #'+op.id+' · '+op.action+' · 历史账本 '+op.node_ids.length+' 个'+(op.target_node_id?' · 目标节点 #'+op.target_node_id:''):'安全维护在真实节点确认与面板账单审计通过后才允许完成。';
        if(op?.action==='transport'&&op.transport_before&&op.transport_after){
            const describe=p=>p.enabled?'Shadow-TLS V3 · '+p.sni+' · TLS '+p.handshake_port+' / Echo '+p.target_port:'普通 Snell';
            $('maintenance-note').textContent+=' · 节点 #'+op.source_node_id+'；原传输：'+describe(op.transport_before)+'；新传输：'+describe(op.transport_after)+(op.transport_after.rotate_password?' · 轮换外层密码':'');
        }
        if(op?.action==='policy'&&op.policy_before&&op.policy_after){
            const describe=p=>'倍率 '+p.rate+' / 流量上限 '+p.transfer_enable+' 字节 / 分时 '+(p.rate_time_enable?p.rate_time_ranges.map(r=>r.start+'-'+r.end+':'+r.rate).join('，'):'关闭');
            $('maintenance-note').textContent+=' · 节点 #'+op.source_node_id+'；原策略：'+describe(op.policy_before)+'；新策略：'+describe(op.policy_after);
        }
    }
    async function beginMaintenance(action){
        if(!detailState?.scope_id||detailState.maintenance)throw Error('请刷新维护状态');
        if(!window.confirm((action==='rotate'?'轮换已使用的 Snell Token':'退役 Snell 扩展')+'？将暂停本机全部 Snell 接入，原生服务不受影响。'))return;
        await request('/snell/product/maintenance/begin',{scope_id:positive(detailState.scope_id),action});
        await reloadDetail();notice('维护已启动，等待节点端排空确认');
    }
    async function finishMaintenance(reissue=false){
        const s=detailState,op=s?.maintenance;
        if(!op||!selected)throw Error('请刷新维护任务');
        if(!window.confirm(reissue?'补发将使刚签发但未认证的 Token 失效，继续？':op.action==='migrate'?'确认旧节点账本排空后退役并激活目标？':op.action==='policy'?'确认账本审计通过后应用新倍率/流量上限并恢复原接入？':op.action==='transport'?'确认排空审计通过后应用传输配置并恢复原接入？':'确认完成维护？'))return;
        const mid=selected,hours=historyHours;
        const r=await request('/snell/product/maintenance/finish',{scope_id:positive(s.scope_id),id:positive(op.id),reissue,activate_target:op.action==='migrate'});
        if(r.state==='rotated'){
            if(!/^[a-f0-9]{64}$/.test(r.token||'')||positive(r.scope_id)!==positive(s.scope_id))throw Error('新凭证返回异常');
            if(live()&&!document.hidden){
                $('rotation-token').value=r.token;$('rotation-secret').hidden=false;$('secrets').hidden=false;
                $('rotation-command').textContent='sudo xbctl-snell bind rotate-token --scope-id '+positive(s.scope_id)+' --machine-id '+mid+' --token-file /root/snell-new-token --yes';
            }
            detailState={...s,maintenance:{...op,state:'rotated',new_token_seen_at:0}};renderMaintenance(detailState);
            notice('新 Token 已签发，接入保持暂停，安装后刷新详情');
        }else{await refresh();await showDetail(mid,null,hours);notice('维护已完成，历史结算证据保留');}
    }
    async function showDetail(id,bootstrap=null,hours=6){
        id=positive(id);resetEditor();resetDetail();selected=id;
        const m=machines.find(row=>Number(row.id)===id);
        if(!m)throw Error('服务器不在当前列表，请刷新');
        // Retain a newly issued one-time command even if a subsequent read fails.
        if(bootstrap?.token){
            $('detail-title').textContent='#'+id+' · '+String(m.name);
            $('detail-state').textContent='服务器已保存，正在读取最新状态';
            $('native-state').textContent='待刷新';$('snell-state').textContent='待刷新';$('scope').textContent='';
            $('detail').hidden=false;
            secret('snell',snellCommand(bootstrap,id,location.origin));
        }
        const [s,nodes]=await Promise.all([snell('status?machine_id='+id),native('nodes?machine_id='+id)]);
        if(positive(s.machine_id)!==id)throw Error('服务器状态不匹配');
        detailState=s;renderDetail(m,s,mergeNodes(nodes,s.nodes));await loadHistory(hours);
    }
    async function task(fn){
        if(busy||!live())return;
        busy=true;const current=epoch;dialog.setAttribute('aria-busy','true');notice('');
        try{await fn();}
        catch(e){if(epoch===current&&live())notice(e instanceof Error&&e.name!=='AbortError'?e.message:'操作未完成');}
        finally{if(epoch===current){busy=false;dialog.removeAttribute('aria-busy');}}
    }
    form.addEventListener('submit',e=>{
        e.preventDefault();task(async()=>{
            const payload={name:form.elements.name.value.trim(),notes:form.elements.notes.value,
                is_active:form.elements.is_active.checked,snell_enabled:form.elements.snell_enabled.checked};
            if(!payload.name)throw Error('请输入服务器名称');
            if(editing!==null)payload.id=editing;
            if(payload.snell_enabled&&!payload.is_active&&(!editInitial||!editInitial.snell))throw Error('首次启用 Snell 时需要启用服务器');
            if(editInitial&&((editInitial.active&&!payload.is_active)||(editInitial.snell&&!payload.snell_enabled))&&
                !window.confirm('将停止相应服务的新接入授权，历史结算仍保留。确定保存？'))return;
            clearSecret();
            const saved=await native('save',payload);
            let id;
            try{id=positive(saved.id);if(editing!==null&&id!==editing)throw Error('ID');}
            catch(_){resetEditor();throw Error('保存接口已返回成功但身份无法确认，请刷新，不要重复提交');}
            const bootstrap=saved.snell;
            resetEditor();
            // Add the saved identity to local view before refreshing, so a transient
            // list failure cannot lose a newly issued bootstrap credential.
            machines=machines.filter(row=>Number(row.id)!==id);
            machines.push({id,name:payload.name,notes:payload.notes,is_active:payload.is_active,servers_count:0});
            // Do not fabricate a catalog entry or reset old native counts before the read succeeds.
            try{
                await showDetail(id,bootstrap);
                await refresh();
                notice('服务器已保存');
            }catch(_){
                if(live())notice('服务器已保存，但详情或列表刷新失败。请刷新核对，勿重复创建。未使用的 Snell 凭证可安全重置。');
            }
        });
    });
    for(const k of ['search','filter-state','filter-nodes','size'])$(k).addEventListener(k==='search'?'input':'change',()=>{page=1;renderList();});
    for(const b of dialog.querySelectorAll('[data-sort]'))b.addEventListener('click',()=>{const key=b.dataset.sort;sortDirection=sortKey===key?-sortDirection:1;sortKey=key;page=1;renderList();});
    for(const [k,fn] of [['first',()=>1],['prev',()=>page-1],['next',()=>page+1],['last',()=>listRows().pages]])$(k).addEventListener('click',()=>{page=fn();renderList();});
    $('page-input').addEventListener('change',()=>{const n=Number($('page-input').value);page=Number.isSafeInteger(n)?n:1;renderList();});
    $('add').addEventListener('click',()=>task(()=>showEditor()));
    $('cancel').addEventListener('click',()=>{if(!busy)resetEditor();});
    $('refresh').addEventListener('click',()=>task(async()=>{resetDetail();resetEditor();await refresh();}));
    $('detail-close').addEventListener('click',()=>{if(!busy)resetDetail();});
    $('detail-refresh').addEventListener('click',()=>task(reloadDetail));
    for(const b of $('history-ranges').querySelectorAll('button'))b.addEventListener('click',()=>task(()=>loadHistory(Number(b.dataset.hours))));
    $('view-native-token').addEventListener('click',()=>task(async()=>{
        if(!selected||!detailState)throw Error('请先刷新详情');showNativeToken((await native('getToken?id='+selected)).token);
    }));
    $('reset-native-token').addEventListener('click',()=>task(async()=>{
        if(!selected||!detailState)throw Error('请先刷新详情');
        if(!window.confirm('重置原生 Token 将使旧凭证失效，原生节点端需重新配置，不影响 Snell Token。继续？'))return;
        $('native-token').value='';$('native-token-box').hidden=true;$('native-value').value='';$('native-secret').hidden=true;
        showNativeToken((await native('resetToken',{id:selected})).token);notice('原生 Token 已重置，请更新节点端凭证');
    }));
    $('hide-native-token').addEventListener('click',()=>{$('native-token').value='';$('native-token-box').hidden=true;});
    $('copy-native-token').addEventListener('click',()=>task(async()=>{if(!$('native-token').value)throw Error('请先查看 Token');await navigator.clipboard.writeText($('native-token').value);}));
    $('associate').addEventListener('click',()=>task(chooseExisting));
    $('associate-cancel').addEventListener('click',()=>{$('associate-box').hidden=true;});
    $('associate-save').addEventListener('click',()=>task(async()=>{
        if(!selected||!detailState)throw Error('请刷新详情');
        const id=positive($('associate-select').value);
        if(!candidates.some(n=>n.id===id)||!window.confirm('将未绑定节点 #'+id+' 关联到当前服务器？'))return;
        const catalog=await manage('getNodes'),current=attachable(catalog).find(n=>n.id===id);
        if(!current)throw Error('节点已关联其他服务器，请刷新');
        const port=Number(current.port);
        if(!Number.isInteger(port)||port<1||port>65535)throw Error('节点监听端口无效，请使用原生管理核对');
        const latest=await snell('status?machine_id='+selected);
        if(positive(latest.machine_id)!==selected)throw Error('服务器状态不匹配');
        if((latest.nodes??[]).some(n=>Number(n.port)===port)||catalog.some(n=>Number(n.machine_id)===selected&&Number(n.server_port)===port))
            throw Error('监听端口与现有节点冲突');
        await snell('link-native',{machine_id:selected,node_id:id,action:'attach',expected_enabled:current.enabled});await reloadDetail();notice('节点已关联');
    }));
    $('native-command').addEventListener('click',()=>task(async()=>{
        if(!selected||!detailState)throw Error('请先刷新详情');
        $('native-value').value='';$('native-secret').hidden=true;
        const r=await native('installCommand?id='+selected);
        secret('native',nativeCommand(r.command,selected,location.origin));
    }));
    $('maint-rotate').addEventListener('click',()=>task(()=>beginMaintenance('rotate')));
    $('maint-retire').addEventListener('click',()=>task(()=>beginMaintenance('retire')));
    $('maint-finish').addEventListener('click',()=>task(()=>finishMaintenance(false)));
    $('maint-reissue').addEventListener('click',()=>task(()=>finishMaintenance(true)));
    $('maint-cancel').addEventListener('click',()=>task(async()=>{
        const op=detailState?.maintenance;if(!op||!window.confirm('取消未完成维护并恢复原接入状态？'))return;
        await request('/snell/product/maintenance/cancel',{scope_id:positive(detailState.scope_id),id:positive(op.id)});
        await reloadDetail();notice('维护已取消');
    }));
    $('rotation-copy').addEventListener('click',()=>task(async()=>{const token=$('rotation-token').value;if(!token)throw Error('新凭证未显示');await navigator.clipboard.writeText(token);}));
    $('bootstrap').addEventListener('click',()=>task(async()=>{
        if(!selected||detailState?.bootstrap_rotation_available!==true)throw Error('已使用凭证不能直接轮换');
        if(!window.confirm('旧的未使用 Snell Token 将失效，继续？'))return;
        $('snell-value').value='';$('snell-secret').hidden=true;
        const r=await snell('bootstrap-token',{machine_id:selected});
        secret('snell',snellCommand(r,selected,location.origin));
        notice('未使用的 Snell 凭证已轮换');
    }));
    for(const kind of ['native','snell'])$(kind+'-copy').addEventListener('click',()=>task(async()=>{
        const value=$(kind+'-value').value;
        if(!value)throw Error('没有可复制的命令');
        await navigator.clipboard.writeText(value);notice('已复制；请勿共享此凭证');
    }));
    $('clear').addEventListener('click',clearSecret);
    $('native').addEventListener('click',e=>{e.preventDefault();leave();});
    dialog.addEventListener('cancel',e=>{e.preventDefault();leave();});
    window.addEventListener('pagehide',()=>{if(dialog.open)dialog.close();disconnect();});
    window.addEventListener('pageshow',event=>{if(event.persisted)syncRoute();});
    document.addEventListener('visibilitychange',()=>{if(document.hidden)clearSecret();});
    function syncRoute(){
        if(isPreview(location.origin,location.hash)){
            if(!dialog.open){disconnect();controller=new AbortController();dialog.showModal();task(refresh);}
        }else if(dialog.open){dialog.close();disconnect();}
    }
    window.addEventListener('hashchange',syncRoute);
    syncRoute();
})();
