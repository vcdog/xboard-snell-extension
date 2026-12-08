    $('maintenance').addEventListener('submit',e=>{e.preventDefault();task(async()=>{
        const host=$('maintenance-result');host.replaceChildren();
        const id=xsePositive(e.target.elements.machine_id.value),d=await request('/machine/status?machine_id='+id);
        if(Number(d.machine_id)!==id)throw Error('服务器身份不匹配');
        const dl=el('dl');dl.className='xse2-definition';defs(dl,machineEntries(d));host.append(dl);
    },e.submitter);});
