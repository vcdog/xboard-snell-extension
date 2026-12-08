    $('monthly').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        $('monthly-result').textContent='';const f=e.target.elements,kind=f.kind.value,month=f.month.value;
        if(!['user','server'].includes(kind)||!/^\d{4}-(0[1-9]|1[0-2])$/.test(month))throw Error('查询条件无效');
        const id=xsePositive(f.id.value),d=await request('/monthly?'+new URLSearchParams({kind,id,month}),undefined,'native');
        $('monthly-result').textContent=month+' · '+(kind==='server'?'Snell 节点':'全协议用户')+' #'+id+' · 上传 '+known(d.upload)+' 字节 / 下载 '+known(d.download)+' 字节';
    },e.submitter);});
    $('pending').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const body=$('pending-rows');body.replaceChildren();$('pending-result').textContent='';
        const scope_id=xsePositive(e.target.elements.scope_id.value);
        const records=await request('/reconciliation/pending?'+new URLSearchParams({scope_id,after:0,limit:100}),undefined,'native');
        if(!Array.isArray(records))throw Error('待对账列表格式无效');
        for(const r of records)row(body,[r.node_id,r.report_id,r.reason,r.state,stamp(r.created_at)]);
        empty(body,5,'此查询未返回待审核记录');$('pending-result').textContent='本次 '+records.length+' 条（最多 100 条）';
    },e.submitter);});
