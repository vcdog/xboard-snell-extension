    function row(body,values){const tr=el('tr');for(const v of values)tr.append(el('td',known(v)));body.append(tr);}
    function empty(body,n,message){if(body.childElementCount)return;const tr=el('tr'),td=el('td',message);td.colSpan=n;tr.append(td);body.append(tr);}
    function defs(host,entries){host.replaceChildren();for(const [k,v] of entries)host.append(el('dt',k),el('dd',known(v)));}
    function refill(select,items,label){const v=select.value;select.replaceChildren();option(select,'','请选择');for(const item of items)option(select,item.id,label(item));if([...select.options].some(o=>o.value===v))select.value=v;}
