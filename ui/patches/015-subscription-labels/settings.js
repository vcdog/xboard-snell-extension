// Separate API and controlled switch, outside the native subscription form model.
function XseSubscriptionLabels(){
    const [enabled,setEnabled]=H.useState(null),[busy,setBusy]=H.useState(false);
    const [error,setError]=H.useState(""),pending=H.useRef(null);
    async function sync(next){
        if(pending.current)return;
        const ctrl=new AbortController();
        pending.current=ctrl;setBusy(true);
        const timeout=setTimeout(()=>ctrl.abort(),10000);
        try{
            const data=await window.xseSubscriptionLabels(next,ctrl.signal);
            if(pending.current!==ctrl)return;
            if(typeof data?.enabled!=="boolean"||(next!==undefined&&data.enabled!==next))throw Error();
            setEnabled(data.enabled);setError("");
        }catch{
            if(pending.current===ctrl){
                setEnabled(null);
                setError(next===undefined?"读取失败，请重试。":"保存未确认，请重新读取。");
            }
        }finally{
            clearTimeout(timeout);
            if(pending.current===ctrl){pending.current=null;setBusy(false)}
        }
    }
    H.useEffect(()=>{
        sync();
        return ()=>{pending.current?.abort();pending.current=null};
    },[]);
    const status=busy?(enabled===null?"正在读取…":"正在保存…"):enabled===null?"等待重新读取":enabled?"精简模式":"关闭";
    return Q.jsxs("div",{className:"space-y-2",children:[
        Q.jsxs("div",{className:"space-y-0.5",children:[
            Q.jsx("label",{htmlFor:"xse-subscription-labels-switch",className:"text-base font-medium",children:"Snell 订阅节点标识"}),
            Q.jsxs("p",{id:"xse-subscription-labels-help",className:"text-sm text-muted-foreground",children:[
                Q.jsx("span",{className:"inline-block",children:"奥地利①⁶ˢ 表示 V6 + Shadow-TLS，"}),
                Q.jsx("span",{className:"inline-block",children:"奥地利⑫⁴ᴴ 表示 V4 + HTTP 混淆。"}),
                Q.jsx("br",{}),"更改后请在客户端更新订阅。"
            ]})
        ]}),
        Q.jsxs("div",{className:"flex items-center gap-2",children:[
            Q.jsx(oZt,{id:"xse-subscription-labels-switch","aria-label":"Snell 订阅节点标识",
                "aria-describedby":"xse-subscription-labels-help xse-subscription-labels-status",
                checked:enabled??false,disabled:busy||enabled===null,onCheckedChange:sync}),
            Q.jsx("span",{id:"xse-subscription-labels-status",role:error?"alert":"status",className:error?"text-sm text-destructive":"text-sm text-muted-foreground",children:error||status}),
            error&&Q.jsx(Lf,{type:"button",size:"sm",variant:"outline",disabled:busy,onClick:()=>sync(),children:"重试"})
        ]})
    ]});
}
