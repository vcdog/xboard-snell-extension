    function machineEntries(d,nativeLoad){
        const sample=d.snell_load,native=sample?.native_component;
        const cpu=v=>v==null?'未知':(Number(v)/100).toFixed(2)+'%';
        const rss=v=>v==null?'未知':(Number(v)/1048576).toFixed(1)+' MiB';
        const nativeStatus=!d.machine_active?'已禁用':!d.native_last_seen_at?'从未上报':Math.floor(Date.now()/1000)-d.native_last_seen_at<300?'在线':'离线';
        const snellStatus=d.scope_id&&(!d.snell_enabled||!d.machine_active)?'已禁用':states[d.snell_runtime_status]||'未知';
        return [['xboard-node 心跳',nativeStatus],['最近原生心跳',stamp(d.native_last_seen_at)],
            ...(nativeLoad!==undefined?[['原生主机负载 · xboard-node',nativeLoad?'CPU '+nativeLoad.cpu+'% · '+stamp(nativeLoad.updated_at):'暂无采样']]:[]),
            ['xboard-node 进程采样',native==null?'未知':native.processes>0?'已观察到 '+native.processes+' 个进程':'未观察到进程'],
            ['xboard-node CPU / RSS',cpu(native?.cpu_basis_points)+' / '+rss(native?.rss_bytes)],
            ['xboard-node-snell 心跳',snellStatus],['Snell 主机负载 · xboard-node-snell',sample?'CPU '+cpu(sample.cpu_basis_points)+' · '+stamp(sample.observed_at):'暂无采样'],['Snell Scope',d.scope_id??'未配置'],
            ['Snell 接入',d.admission_available?'允许':'未开放'],['承载 Snell 节点',Array.isArray(d.nodes)?d.nodes.length:'未知'],
            ['Snell 子进程数',known(sample?.child_processes)],['Snell CPU / RSS',cpu(sample?.component_cpu_basis_points)+' / '+rss(sample?.component_rss_bytes)],
            ['组件采样时间',stamp(sample?.observed_at)],['最近 Snell 心跳',stamp(d.snell_last_seen_at)],
            ['维护状态',d.maintenance?known(d.maintenance.state):'无待处理维护']];
    }
