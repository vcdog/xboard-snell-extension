function XseRc2MachineCard({machineId,open,onNavigate}){
    const host=H.useRef(null),navigate=H.useRef(onNavigate);navigate.current=onNavigate;
    XseRc2Attach(()=>open&&host.current&&window.xseRc2MountMachine(host.current,machineId,path=>navigate.current(path)),[machineId,open]);
    return Q.jsx("div",{ref:host});
}
