    function clearReadOnly(){
        clearTimeout(monitorExpiry);clearTraffic();
        for(const k of ['quality','monitor-rows','pending-rows','candidate','maintenance-result'])$(k).replaceChildren();
        for(const k of ['monthly-result','pending-result','context-note'])$(k).textContent='';
        for(const k of ['monthly','pending','maintenance'])$(k).reset();
        $('pending').elements.scope_id.replaceChildren();$('maintenance').elements.machine_id.replaceChildren();
    }
    function unmount(){
        owner=null;contextMachine=null;
        // React removes its route host before passive effects are disposed.
        // Restore the retained element to its inert home before resetting.
        document.body.append(dialog);
        disconnect();clearReadOnly();if(dialog.open)dialog.close();
        dialog.classList.remove('xse2-page');
    }
    window.xseRc2Mount=(host,search)=>{
        if(!(host instanceof HTMLElement)||!currentOrigin())return ()=>{};
        if(owner)unmount();const key={};owner=key;disconnect();clearReadOnly();
        const q=new URLSearchParams(search||''),tab=tabs.includes(q.get('tab'))?q.get('tab'):'servers';
        try{if(q.has('machine'))contextMachine=xsePositive(q.get('machine'));}catch(_){contextMachine=null;}
        host.append(dialog);dialog.classList.add('xse2-page');dialog.show();selectTab(tab,true);
        task(async()=>{token=xseReadAdminToken(window.localStorage);await refresh();prefillContext();$('content').hidden=false;scopeChanged();updateInstallerGate();selectTab(tab,true);});
        return ()=>{if(owner===key)unmount();};
    };
