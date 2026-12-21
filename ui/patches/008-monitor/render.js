        function renderMonitor(){
            clearTimeout(monitorExpiry);
            const body=$('monitor-rows'),cards=$('quality'),now=Math.floor(Date.now()/1000);
            body.replaceChildren();cards.replaceChildren();
            let next=Infinity;
            for(const n of nodes.filter(n=>n.state!=='retired')){
                const sample=n.runtime,age=now-sample?.observed_at;
                const r=age>=0&&age<sample?.cache_ttl&&sample.cache_ttl<=1800?sample:null,m=r?.metrics;
                if(r)next=Math.min(next,r.cache_ttl-age);
                const fault=n.settlement_fault,elapsed=now-fault?.observed_at;
                const reason=elapsed>=0&&elapsed<75?({capacity_507:'回执已满，等待重试',retry:'计费重试中',retry_limit:'重试已达上限',
                    unsafe_checkpoint:'检查点异常',settlement_rejected:'计费上报被拒',isolated:'需人工核查'})[fault.reason]:null;
                if(reason)next=Math.min(next,75-elapsed);
                row(body,[n.node_id+' · '+n.name,'V'+n.version+' / '+n.mode,n.state,n.network_mode?(n.network_ready?'就绪':'未就绪'):'不适用',reason?'已隔离 · 监听停止 · '+reason:m?.kernel_status===true?'已上报运行':m?.kernel_status===false?'已上报停止':'未知',reason?'—':r?.online_users,reason?'—':r?.connections,stamp(reason?fault.observed_at:r?.observed_at)]);
                const q=XseShadowQuality(n,r,now);
                if(!q)continue;
                if(!cards.childElementCount){
                    cards.append(el('h3','Shadow-TLS v3 连接质量'),el('p','统计从本次监听启动时开始。成功率只计成功和失败，平均耗时只计成功握手。重传率按节点向客户端发生过 TCP 重传的已采样连接计算。'));
                }
                const card=el('article');card.className='xse-quality-card';
                card.append(el('strong',n.name+' · '+n.port),el('small','采样时间 '+stamp(r?.observed_at)));
                if(q.message)card.append(el('p',q.message));
                else{
                    const stats=el('dl');
                    for(const [label,value] of q.stats){
                        const item=el('div');item.append(el('dt',label),el('dd',value));stats.append(item);
                    }
                    card.append(stats);
                    for(const line of q.lines)card.append(el('p',line));
                }
                cards.append(card);
            }
            empty(body,8,'暂无托管节点');
            if(Number.isFinite(next))monitorExpiry=setTimeout(renderMonitor,next*1000);
        }
        renderMonitor();
