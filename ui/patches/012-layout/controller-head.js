    // Runs within the RC1 product closure. Reuse its authenticated CRUD,
    // revision checks, install command handling and lifecycle operations.
    const tabs=['servers','nodes','monitor','billing','maintenance'];
    let activeTab='servers',contextMachine=null,owner=null;
    const all=sel=>Array.from(dialog.querySelectorAll(sel));
    const el=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=String(text);return n;};
    const stamp=v=>Number(v)>0?new Date(Number(v)*1000).toLocaleString():'—';
    const known=v=>v==null?'未知':String(v);
    const states={online:'在线',offline:'离线',never_seen:'从未上报',not_configured:'未部署',credential_disabled:'凭证停用'};
    function selectTab(name,force=false){
        if(!tabs.includes(name)||busy&&!force)return;
        if(name!=='servers')clearSecret();
        activeTab=name;
        for(const b of all('[data-xse-tab]')){const active=b.dataset.xseTab===name;b.setAttribute('aria-selected',String(active));b.tabIndex=active?0:-1;}
        for(const p of all('[data-xse-panel]'))p.hidden=p.dataset.xsePanel!==name;
        $('advanced').open=true;
        dialog.dispatchEvent(new CustomEvent('xse-rc2-tab',{detail:name}));
    }
    for(const b of all('[data-xse-tab]'))b.addEventListener('click',()=>selectTab(b.dataset.xseTab));
    $('tabs').addEventListener('keydown',e=>{
        const i=tabs.indexOf(activeTab),j=e.key==='ArrowRight'?(i+1)%tabs.length:e.key==='ArrowLeft'?(i+tabs.length-1)%tabs.length:e.key==='Home'?0:e.key==='End'?tabs.length-1:-1;
        if(j<0||busy)return;e.preventDefault();selectTab(tabs[j]);all('[data-xse-tab]')[j].focus();
    });
    for(const b of all('[data-xse-refresh]'))b.addEventListener('click',()=>task(refresh,b));
