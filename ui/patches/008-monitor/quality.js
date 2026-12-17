// Shared by the native node popover and the monitoring page. A successful
// handoff says nothing about the subsequent Snell identity or Internet access.
function XseShadowQuality(node,runtime,now){
    if(!node.shadowtls?.enabled)return null;
    const m=runtime?.metrics,t=m?.applied_transport;
    const fresh=runtime&&Number.isSafeInteger(runtime.observed_at)&&Number.isSafeInteger(runtime.cache_ttl)&&
        runtime.cache_ttl>0&&runtime.cache_ttl<=1800&&now>=runtime.observed_at&&now-runtime.observed_at<runtime.cache_ttl;
    if(!fresh||!m?.kernel_status||t?.mode!=='shadowtls-v3'||!Number.isSafeInteger(t.generation)||
        t.generation!==node.shadowtls.generation||!t.outer)return {message:'等待当前配置的运行采样'};
    const o=t.outer,q=o.quality,done=o.handshake_completed_total,total=done+o.handshake_failed_total;
    const ratio=(n,d)=>d?(100*n/d).toFixed(1)+'%':'暂无数据';
    const stats=[['握手成功率',ratio(done,total)],['平均握手耗时',done&&q?(q.handshake_us_total/done/1000).toFixed(1)+' ms':'暂无数据'],
        ['连接重传率',q?ratio(q.tcp_retransmitted,q.tcp_sampled):'暂无数据']];
    const lines=[
        '外层连接 '+o.active+' · 握手中 '+o.pending+' · 成功 '+done+' · 失败 '+o.handshake_failed_total+
            ' · 维护取消 '+o.handshake_canceled_total+' · 准入拒绝 '+o.admission_rejected_total
    ];
    if(q){
        lines.push('外层验证失败 · 超时 '+q.outer_timeout+' · 断开 '+q.outer_disconnect+' · 其他未验证 '+q.outer_unverified,
            'Snell 认证前失败 · 超时 '+q.inner_timeout+' · 断开 '+q.inner_disconnect+' · 其他拒绝 '+q.inner_rejected,
            '发生重传的连接 '+q.tcp_retransmitted+' / 已采样的关闭连接 '+q.tcp_sampled);
    }else lines.push('当前节点仅上报基础握手计数');
    return {stats,lines};
}
