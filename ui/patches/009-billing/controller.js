    const traffic=$('monthly'),filters=traffic.elements,pendingForm=$('pending'),reviewScope=pendingForm.elements.scope_id;
    let trafficNodes=[],trafficSeq=0,reviewSeq=0,reviewCursor=0;
    const bytes=value=>{
        if(!Number.isSafeInteger(value))return '—';
        const unit=Math.min(5,Math.floor(Math.log2(Math.max(1,Math.abs(value)))/10));
        return (value/1024**unit).toLocaleString('zh-CN',{maximumFractionDigits:2})+' '+['B','KB','MB','GB','TB','PB'][unit];
    };
    const sumBytes=(u,d)=>Number.isSafeInteger(u)&&Number.isSafeInteger(d)&&Number.isSafeInteger(u+d)?u+d:null;
    const total=(r,k='raw')=>sumBytes(r[k+'_upload'],r[k+'_download']);
    const nodeLabel=id=>(trafficNodes.find(n=>Number(n.node_id)===Number(id))?.name||'历史节点')+' #'+id;
    function trafficOptions(){
        const v=filters.node_id.value;
        filters.node_id.replaceChildren();option(filters.node_id,'','全部节点');
        for(const n of trafficNodes)if(!filters.scope_id.value||String(n.scope_id)===filters.scope_id.value)
            option(filters.node_id,n.node_id,nodeLabel(n.node_id)+' · '+n.port+(n.state==='retired'?'（已退役）':''));
        if([...filters.node_id.options].some(o=>o.value===v))filters.node_id.value=v;
    }
    function trafficInventory(nodes){
        trafficNodes=nodes;
        for(const select of [filters.scope_id,reviewScope]){
            refill(select,resources.scope,s=>s.name+(s.native_machine_id?' · SID '+s.native_machine_id:' · 单节点'));
            if(select===filters.scope_id)select.options[0].textContent='全部服务器';
            else if(!select.value&&select.options.length>1)select.selectedIndex=1;
        }
        trafficOptions();
    }
    function resetReview(){
        reviewSeq++;reviewCursor=0;$('pending-rows').replaceChildren();$('pending-result').textContent='';$('more-reviews').hidden=true;
    }
    function clearTraffic(){
        trafficSeq++;trafficNodes=[];resetReview();
        for(const key of ['totals','trend','day-preview','traffic-rows','audit-rows','capacity','capacity-jobs'])$(key).replaceChildren();
        $('report').hidden=true;filters.scope_id.replaceChildren();filters.node_id.replaceChildren();
    }
    function auditLabel(code){
        return ({balanced:'一致',matched:'一致',mismatch:'有差异',incomplete:'证据不足',unknown:'证据不足',no_data:'无记录',user_only:'仅统计',not_applicable:'不适用'})[code]||'未核查';
    }
    function auditRow(target,values,status){
        row($(target),values.concat(auditLabel(status)));
        const cell=$(target).lastElementChild.lastElementChild;
        cell.dataset.audit=status;
    }
    const capacityNumber=value=>Number.isFinite(value)?value:'—';
    const capacityInt=value=>Number.isInteger(value)?value:'—';
    const capacityTime=value=>value>0?stamp(value):'—';
    const capacityStatus=code=>({disabled:'已停用',idle:'空闲',archived:'已归档',no_eligible:'无可归档',failed:'失败',running:'执行中'})[code]||'未知';
    const capacityMode=mode=>({fixed:'固定',recommend:'建议',auto:'自动'})[mode]||'—';
    function retentionLabel(seconds){
        if(!Number.isInteger(seconds)||seconds<0)return '—';
        if(seconds===0)return '即时安全归档';
        return seconds%3600===0?(seconds/3600)+' 小时':Math.ceil(seconds/60)+' 分钟';
    }
    function capacityThresholds(policy,seconds){
        if(!policy||typeof policy!=='object')return '—';
        const labels={target:'目标',warning:'提醒',trigger:'持续归档',critical:'紧急',protect:'保护'};
        const values=Object.keys(labels).filter(k=>Number.isFinite(policy[k])).map(k=>labels[k]+policy[k]+'%');
        if(Number.isFinite(policy.max_limit))values.push('容量上界 '+policy.max_limit);
        if(Number.isInteger(seconds))values.push((policy.dynamic_retention?'动态保留 ':'固定保留 ')+retentionLabel(seconds));
        else if(Number.isFinite(policy.retention_hours))values.push('保留 '+policy.retention_hours+' 小时');
        return values.join(' · ')||'—';
    }
    function capacityForecast(seconds){
        return Number.isFinite(seconds)?seconds+' 秒':'—';
    }
    function renderTraffic(data){
        const {summary:s,nodes,period}=data;
        if(data.dashboard!==1||!Array.isArray(nodes)||!s||!period)throw Error('统计数据格式无效');
        filters.from.value=period.from;filters.to.value=period.to;
        $('zone').textContent=data.timezone+' · 只读';
        const capacity=$('capacity');
        capacity.replaceChildren();
        const capacityJobs=$('capacity-jobs');
        capacityJobs.replaceChildren();
        for(const c of data.capacity||[]){
            const policy=c.policy&&typeof c.policy==='object'?c.policy:{};
            const limit=Number.isFinite(c.limit)?c.limit:policy.limit;
            const ratio=Number.isFinite(c.hot)&&Number.isFinite(limit)&&limit>0?100*c.hot/limit:null;
            const level=c.level;
            const tier=({normal:'正常',notice:'提醒',warning:'预警',critical:'紧急',full:'已满',protection:'保护'})[level]||'未知';
            const latestJob=Array.isArray(c.jobs)&&c.jobs.length?c.jobs[0]:null;
            const lastExecution=latestJob?.finished_at??c.latest;
            const lastError=c.alert??latestJob?.error_code;
            const reserve=c.reserve;
            const reserveText=reserve?' · 应急暂存 '+capacityInt(reserve.rows)+' / '+capacityInt(reserve.max_rows)
                +' · '+capacityInt(reserve.bytes)+' / '+capacityInt(reserve.max_bytes)+' B'
                +(reserve.enabled?'':' · 停止写入')+(reserve.rows?' · 最早 '+capacityTime(reserve.oldest):''):'';
            row(capacity,[c.name+' #'+c.scope_id,capacityNumber(c.hot)+' / '+capacityNumber(limit)+reserveText,
                (ratio==null?'—':ratio.toFixed(2)+'%')+' · '+tier+(c.draining?' · 持续归档':'')+(c.policy?' · '+capacityThresholds(policy,c.retention_seconds):''),
                capacityInt(c.eligible),capacityInt(c.archived),capacityNumber(c.rate_hour)+' / '+capacityForecast(c.eta_seconds),
                capacityInt(c.recommended),(c.status?capacityStatus(c.status):(c.automatic?'已启用':'未启用'))+' · '+capacityMode(policy.mode),
                '完成 '+capacityTime(lastExecution)+(lastError?' · 告警 '+lastError:'')+' · 下次 '+capacityTime(c.next_at),capacityInt(c.failures)]);
            const capacityRow=capacity.lastElementChild;
            const cell=capacityRow.cells[2];
            cell.dataset.audit=level==='normal'?'balanced':level==='notice'?'incomplete':'mismatch';
            if(c.eligible===0&&c.draining){
                capacityRow.cells[3].textContent='0 · 无可归档';
                capacityRow.cells[3].dataset.audit='mismatch';
            }
            for(const job of (Array.isArray(c.jobs)?c.jobs:[]).slice(0,10))
                row(capacityJobs,[c.name+' #'+c.scope_id,capacityTime(job.started_at),capacityTime(job.finished_at),
                    capacityStatus(job.status),retentionLabel(job.retention_seconds),capacityInt(job.moved)+(job.reserve_drained?' · 暂存转归档 '+job.reserve_drained:''),capacityNumber(job.before_hot)+' / '+capacityNumber(job.after_hot),job.error_code||'—']);
        }
        empty(capacity,10,'暂无容量数据');
        empty(capacityJobs,7,'暂无归档任务');
        const user=data.filters?.user_id;
        const msg=user?'UID '+user+' · 仅 Snell 流量':'全部用户 · 仅 Snell 流量';
        $('monthly-result').textContent=msg+' · '+period.from+' 至 '+period.to+' · '+nodes.length+' 个节点'+
            (s.status==='incomplete'?' · 核查不完整，请缩小日期范围或选择单个节点。':'')+
            (nodes.some(n=>n.legacy_weighted_unknown)?' · 部分历史记录缺少折算凭据，计费流量显示为 —。':'');
        if(user)$('monthly-result').textContent+=' · 同期全协议计费流量（全部节点） '+bytes(total(s,'all_protocol'));
        const daily=new Map(),cards=$('totals'),trend=$('trend');
        cards.replaceChildren();trend.replaceChildren();$('traffic-rows').replaceChildren();$('audit-rows').replaceChildren();
        for(const n of nodes){
            const valid=n.status!=='incomplete',raw=valid?total(n):null,weighted=valid?total(n,'weighted'):null;
            const name=n.node_name?n.node_name+' #'+n.node_id:nodeLabel(n.node_id);
            const rates=(n.rates||[]).map(x=>x.rate+'×');
            auditRow('traffic-rows',[name,bytes(valid?n.raw_upload:null),bytes(valid?n.raw_download:null),bytes(raw),bytes(weighted),
                rates.length>3?'多倍率':rates.join(' / ')||'—',n.pending_reconciliation],valid&&user?'user_only':n.status);
            for(const d of n.days){
                const complete=d.evidence_complete!==false;
                const actual=complete?total(d):null,billed=complete?total(d,'weighted'):null;
                const v=daily.get(d.date)||{raw:0,weighted:0};
                v.raw=sumBytes(v.raw,actual);v.weighted=sumBytes(v.weighted,billed);daily.set(d.date,v);
                auditRow('audit-rows',[d.date,name,bytes(actual),bytes(billed),user?'—':bytes(total(d,'native')),
                    user?'—':bytes(d.difference_upload),user?'—':bytes(d.difference_download)],complete&&user?'user_only':d.audit_status);
            }
        }
        empty($('traffic-rows'),8,'当前范围没有 Snell 节点');empty($('audit-rows'),8,'没有可核查的记录');
        const complete=s.status!=='incomplete',today=data.today>=period.from&&data.today<=period.to;
        const mismatch=nodes.filter(n=>n.status==='mismatch').length;
        for(const [label,value,alert] of [
            [today?'今日实际流量':'区间上传',bytes(complete?(today?sumBytes(s.today_raw_upload,s.today_raw_download):s.raw_upload):null)],
            ['区间实际流量',bytes(complete?total(s):null)],['区间计费流量',bytes(complete?total(s,'weighted'):null)],
            ['待审核 · 全日期',s.pending_reconciliation,s.pending_reconciliation>0],
            ['差异节点',complete?mismatch:'—',mismatch>0],
            ['节点账本核查',nodes.length?auditLabel(s.status):'无节点',!complete||mismatch>0]
        ]){
            const card=el('div');card.append(el('span',label),el('strong',known(value)));if(alert)card.dataset.alert='true';cards.append(card);
        }
        $('day-preview').textContent='';
        const max=Math.max(1,...[...daily.values()].flatMap(v=>[v.raw||0,v.weighted||0]));
        for(const [date,v] of [...daily].sort(([a],[b])=>a.localeCompare(b))){
            const item=el('div'),bars=el('div');
            for(const val of [v.raw,v.weighted]){
                const bar=el('i');bar.style.height=(val>0?Math.max(2,100*val/max):0)+'%';bars.append(bar);
            }
            item.title=date+' · 实际 '+bytes(v.raw)+' · 计费 '+bytes(v.weighted);
            item.tabIndex=0;item.setAttribute('aria-label',item.title);
            const preview=()=>{$('day-preview').textContent=item.title;};
            for(const event of ['focus','pointerenter','click'])item.addEventListener(event,preview);
            item.append(bars,el('small',date.slice(5)));trend.append(item);
        }
        $('report').hidden=false;
    }
    async function loadTraffic(){
        const seq=++trafficSeq,f=filters,account=f.account.value.trim(),query=new URLSearchParams({dashboard:1});
        $('report').hidden=true;$('monthly-result').textContent='正在读取账本…';
        try{
            if(Boolean(f.from.value)!==Boolean(f.to.value)||f.from.value&&(f.from.value>f.to.value||f.to.valueAsNumber-f.from.valueAsNumber>30*86400000))
                throw Error('请选择连续 1 至 31 天，或清空两项日期查询本月');
            for(const k of ['scope_id','node_id','from','to'])if(f[k].value)query.set(k,f[k].value);
            const email=account.includes('@')?account:'';
            if(account&&!email){
                if(!/^[1-9]\d*$/.test(account))throw Error('请输入有效 UID 或完整邮箱');
                query.set('uid',account);
            }
            const d=await request('/monthly?'+query,undefined,'native',email);
            if(seq===trafficSeq)renderTraffic(d);
        }catch(e){if(seq===trafficSeq)$('monthly-result').textContent=/HTTP 404/.test(e.message)?'未找到匹配的用户或节点':/HTTP 422/.test(e.message)?'请检查筛选条件，或缩小查询范围':e.message;}
    }
    async function loadReviews(more=false){
        const scope_id=reviewScope.value;if(!more)resetReview();
        if(!scope_id)return;
        const seq=++reviewSeq,body=$('pending-rows');
        $('more-reviews').hidden=true;$('pending-result').textContent='正在读取待审核报告…';
        try{
            const records=await request('/reconciliation/pending?'+new URLSearchParams({scope_id,after:reviewCursor,limit:100}),undefined,'native');
            if(seq!==reviewSeq)return;
            if(!Array.isArray(records))throw Error('待审核列表格式无效');
            for(const r of records){
                row(body,[nodeLabel(r.node_id),r.report_id,r.reason==='period_or_rate_changed'?'计费周期或倍率变更':r.reason,'待审核',stamp(r.created_at)]);
                reviewCursor=xsePositive(r.id);
            }
            $('pending-result').textContent='已读取 '+(reviewCursor?body.childElementCount:0)+' 条 · 仅显示待审核报告，账本核查结果见上方';
            empty(body,5,'此查询未返回待审核记录');$('more-reviews').hidden=records.length<100;
        }catch(e){if(seq===reviewSeq)$('pending-result').textContent=e.message;}
    }
    traffic.addEventListener('submit',e=>{e.preventDefault();loadTraffic();});
    traffic.addEventListener('input',()=>{trafficSeq++;$('report').hidden=true;$('monthly-result').textContent='条件已更改，请点击查询';});
    filters.scope_id.addEventListener('change',trafficOptions);
    traffic.addEventListener('reset',()=>{
        const generation=++trafficSeq;
        setTimeout(()=>{if(generation===trafficSeq&&activeTab==='billing'&&dialog.open&&owner){
            trafficOptions();loadTraffic();
        }},0);
    });
    pendingForm.addEventListener('submit',e=>{e.preventDefault();loadReviews();});
    reviewScope.addEventListener('change',resetReview);
    $('more-reviews').addEventListener('click',()=>loadReviews(true));
    dialog.addEventListener('xse-rc2-tab',e=>{
        if(e.detail==='billing'&&!$('content').hidden){loadTraffic();loadReviews();}
    });
