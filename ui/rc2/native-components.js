// Added only to the locked native module. No native page is replaced.
function XseRc2Attach(callback,deps){
    H.useEffect(()=>{
        let dispose=()=>{},cancelled=false;
        const mount=()=>{if(!cancelled)dispose=callback()||(()=>{});};
        if(typeof window.xseRc2Mount==="function")mount();
        else window.addEventListener("xse-rc2-ready",mount,{once:true});
        return ()=>{cancelled=true;window.removeEventListener("xse-rc2-ready",mount);dispose();};
    },deps);
}
function XseRc2Page(){
    const host=H.useRef(null),{search}=ig();
    XseRc2Attach(()=>host.current&&window.xseRc2Mount(host.current,search),[search]);
    return Q.jsxs(eot,{children:[
        Q.jsxs(tot,{children:[Q.jsx(Eut,{}),Q.jsxs("div",{className:"ml-auto flex items-center space-x-4",children:[Q.jsx(Lut,{}),Q.jsx(sht,{})]})]}),
        Q.jsx(not,{className:"flex flex-col",fixedHeight:true,children:Q.jsx("div",{className:"min-h-0 flex-1 overflow-auto",ref:host})})
    ]});
}
function XseRc2MachineCard({machineId,open,onNavigate}){
    const host=H.useRef(null),navigate=H.useRef(onNavigate);navigate.current=onNavigate;
    XseRc2Attach(()=>open&&host.current&&window.xseRc2MountMachine(host.current,machineId,path=>navigate.current(path)),[machineId,open]);
    return Q.jsx("div",{ref:host});
}
