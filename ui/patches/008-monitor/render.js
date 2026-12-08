        const body=$('monitor-rows');body.replaceChildren();
        for(const n of nodes.filter(n=>n.state!=='retired')){
            const r=n.runtime,m=r?.metrics;
            row(body,[n.node_id+' · '+n.name,'V'+n.version+' / '+n.mode,n.state,n.network_mode?(n.network_ready?'就绪':'未就绪'):'不适用',m?.kernel_status===true?'已上报运行':m?.kernel_status===false?'已上报停止':'未知',r?.online_users,r?.connections,stamp(r?.observed_at)]);
        }
        empty(body,8,'暂无托管节点');
