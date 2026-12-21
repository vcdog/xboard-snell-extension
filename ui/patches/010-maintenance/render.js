        refill($('maintenance').elements.machine_id,resources.machine,m=>m.id+' · '+m.name);
        defs($('candidate'),[['安装包 Tag',dialog.dataset.candidateTag||'未配置'],['Node SHA',dialog.dataset.candidateNode||'未配置'],['Core SHA',dialog.dataset.candidateCore||'未配置']]);
