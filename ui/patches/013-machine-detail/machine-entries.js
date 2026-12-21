    function machineEntries(d,nativeLoad){
        const sample=d.snell_load,native=sample?.native_component;
        const cpu=v=>v==null?'未知':(Number(v)/100).toFixed(2)+'%';
        const rss=v=>v==null?'未知':(Number(v)/1048576).toFixed(1)+' MiB';
        const nativeStatus=!d.machine_active?'已禁用':!d.native_last_seen_at?'从未上报':Math.floor(Date.now()/1000)-d.native_last_seen_at<300?'在线':'离线';
        const snellStatus=d.scope_id&&(!d.snell_enabled||!d.machine_active)?'已禁用':states[d.snell_runtime_status]||'未知';
        const communication=d.communication&&typeof d.communication==='object'?d.communication:{};
        const watchEnabled=communication.watch_enabled===true;
        const eligible=Number.isInteger(communication.eligible_nodes)&&communication.eligible_nodes>=0?communication.eligible_nodes:null;
        const connected=Number.isInteger(communication.connected_nodes)&&communication.connected_nodes>=0?communication.connected_nodes:null;
        const watchStatus=()=>{
            if(!d.communication)return '未知';
            if(!d.scope_id||!d.admission_available)return '未接入';
            if(!watchEnabled)return '未启用 WSS（HTTPS 轮询）';
            if(eligible===0)return 'WSS 已启用 · 无可连接节点';
            if(connected===null)return 'WSS 已启用 · 连接状态未知（HTTPS 轮询）';
            if(connected===0)return 'WSS 未连接（HTTPS 轮询）';
            if(eligible!==null&&connected<eligible)return 'WSS 部分连接（'+connected+'/'+eligible+'，HTTPS 轮询）';
            return 'WSS 已连接（实时通知 + HTTPS 校验）';
        };
        const communicationMode=()=>{
            if(!d.communication)return '未知';
            if(!d.scope_id||!d.admission_available)return '未接入';
            if(!watchEnabled||connected===0)return 'HTTPS 定时轮询';
            if(connected===null)return 'WSS 已启用，HTTPS 定时轮询为主';
            return connected>0?'WSS 长连接 + HTTPS 定时轮询':'HTTPS 定时轮询';
        };
        const seconds=v=>Number.isInteger(v)&&v>0?v+' 秒':'未知';
        const lastHttps=communication.https_last_seen_at??d.snell_last_seen_at;
        const versions=d.build_versions,actual=versions?.actual;
        const labels={tag:'Tag',node:'Node SHA',core:'Core SHA'};
        const difference=versions?.comparison;
        const result=difference?.status==='match'?'与批准安装版本一致':difference?.status==='different'?
            '与批准版本不同 · '+difference.fields.map(k=>labels[k]||k).join('、'):
            difference?.status==='unconfigured'?'批准安装版本未配置':'未知 · 等待节点上报';
        return [[ '运行版本核对',result],['实际运行 Tag',actual?.tag||'未知'],['实际 Node SHA',actual?.node||'未知'],
            ['实际 Core SHA',actual?.core||'未知'],['运行版本采样时间',stamp(versions?.observed_at)],['xboard-node 心跳',nativeStatus],['最近原生心跳',stamp(d.native_last_seen_at)],
            ...(nativeLoad!==undefined?[['原生主机负载 · xboard-node',nativeLoad?'CPU '+nativeLoad.cpu+'% · '+stamp(nativeLoad.updated_at):'暂无采样']]:[]),
            ['xboard-node 进程采样',native==null?'未知':native.processes>0?'已观察到 '+native.processes+' 个进程':'未观察到进程'],
            ['xboard-node CPU / RSS',cpu(native?.cpu_basis_points)+' / '+rss(native?.rss_bytes)],
            ['xboard-node-snell 心跳',snellStatus],['Snell 主机负载 · xboard-node-snell',sample?'CPU '+cpu(sample.cpu_basis_points)+' · '+stamp(sample.observed_at):'暂无采样'],['Snell Scope',d.scope_id??'未配置'],
            ['Snell 接入',d.admission_available?'允许':'未开放'],['承载 Snell 节点',Array.isArray(d.nodes)?d.nodes.length:'未知'],
            ['Snell 子进程数',known(sample?.child_processes)],['Snell CPU / RSS',cpu(sample?.component_cpu_basis_points)+' / '+rss(sample?.component_rss_bytes)],
            ['通讯方式',communicationMode()],['WSS 连接状态',watchStatus()],
            ['WSS 已连接节点',connected===null||eligible===null?'未知':connected+' / '+eligible],
            ['WSS 最近活动',stamp(communication.last_watch_at)],['HTTPS 最近心跳',stamp(lastHttps)],
            ['HTTPS 配置轮询间隔',seconds(communication.refresh_seconds)],['HTTPS 运行上报间隔',seconds(communication.report_seconds)],
            ['组件采样时间',stamp(sample?.observed_at)],
            ['维护状态',d.maintenance?known(d.maintenance.state):'无待处理维护']];
    }
