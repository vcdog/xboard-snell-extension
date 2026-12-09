    function prefillContext(){
        const note=$('context-note');note.hidden=contextMachine===null;
        if(contextMachine===null)return;
        const machine=resources.machine.find(m=>Number(m.id)===contextMachine);
        if(!machine){note.textContent='未找到来源服务器 SID:'+contextMachine+'，未自动选择。';return;}
        note.textContent='来源服务器：'+machine.name+' · SID:'+contextMachine+'。节点列表已按此服务器筛选，相关表单已预选可用关联资源；服务器列表仍展示全部已启用 Snell 的服务器。';
        if(machine.is_active){scope.elements.native_machine_id.value=String(machine.id);scope.elements.name.value=machine.name;}
        const s=resources.scope.find(s=>s.kind==='machine'&&Number(s.native_machine_id)===contextMachine&&s.enabled&&s.machine_admission_enabled!==false);
        if(s){form.elements.scope_id.value=String(s.id);$('pending').elements.scope_id.value=String(s.id);}
        $('maintenance').elements.machine_id.value=String(machine.id);
    }
