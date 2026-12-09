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
    const host=H.useRef(null),{search}=ig(),[serverHost,setServerHost]=H.useState(null),[nodeHost,setNodeHost]=H.useState(null);
    XseRc2Attach(()=>{
        const dialog=document.getElementById("xse-product-dialog");
        if(!dialog||!host.current)return;
        const sync=event=>{setServerHost(event.detail==="servers"?dialog.querySelector("#xse-rc2-native-server-host"):null);setNodeHost(event.detail==="nodes"?dialog.querySelector("#xse-rc2-native-node-host"):null)};
        dialog.addEventListener("xse-rc2-tab",sync);
        const dispose=window.xseRc2Mount(host.current,search);
        return ()=>{dialog.removeEventListener("xse-rc2-tab",sync);dispose();};
    },[search]);
    return Q.jsxs(eot,{children:[
        Q.jsxs(tot,{children:[Q.jsx(Eut,{}),Q.jsxs("div",{className:"ml-auto flex items-center space-x-4",children:[Q.jsx(Lut,{}),Q.jsx(sht,{})]})]}),
        Q.jsx(not,{className:"flex flex-col",fixedHeight:true,children:Q.jsxs(Q.Fragment,{children:[Q.jsx("div",{className:"min-h-0 flex-1 overflow-auto",ref:host}),serverHost&&su.createPortal(Q.jsx(F3t,{snellOnly:true}),serverHost),nodeHost&&su.createPortal(Q.jsx(X5t,{snellOnly:true}),nodeHost)]})})
    ]});
}
