// P04.5: action-only bridge. The form bridge remains a separate, narrower
// allowlist; no native `/server/manage` path is accepted here.
window.xseRc2NodeActionRequest=(path,data)=>{
    if(!/^\/(?:copy|state|detach|rebind|metadata|publication|udp|usage\/reset)$/.test(path))throw Error("Snell 节点操作接口无效");
    if(typeof xseNodeRequest!=="function")throw Error("Snell 节点桥尚未就绪");
    return xseNodeRequest(path,data);
};
