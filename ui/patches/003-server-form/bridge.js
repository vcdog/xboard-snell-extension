    // Use the existing RC1 approved installer and validation, including the origin gate.
    window.xseRc2PrepareInstall=options=>{
        if(!installerAvailable())throw Error('当前环境没有已批准的安装器');
        const pinned=candidate();
        if(!pinned&&(options.port||options.sni||options.ip!=='0.0.0.0'))throw Error('旧 UAT 安装入口不支持自定义监听或 TLS 参数');
        return {pinned,ip:pinned?xseNetworkIP(options.ip.trim()):null,tls:pinned?xseTLSBackend(options.port,options.sni.trim()):null};
    };
    window.xseRc2InstallCommand=(result,settings)=>{
        if(!currentOrigin())throw Error('管理入口与当前环境不匹配');
        const live=candidate();
        if(JSON.stringify(live)!==JSON.stringify(settings.pinned))throw Error('候选版本已变更');
        return live?xseCandidateInstallCommand(window.location.origin,result.token,result.scope_id,result.machine_id,live,settings.ip,settings.tls):
            xseInstallCommand(dialog.dataset.installerUrl,window.location.origin,result.token,result.scope_id,result.machine_id);
    };
    window.xseRc2RefreshMachineResources=()=>{if(dialog.open)task(async()=>{await refresh();prefillContext();scopeChanged();updateInstallerGate();});};
