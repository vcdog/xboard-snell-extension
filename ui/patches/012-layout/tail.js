    window.addEventListener('pagehide',()=>{if(owner)unmount();});
    window.dispatchEvent(new Event('xse-rc2-ready'));
