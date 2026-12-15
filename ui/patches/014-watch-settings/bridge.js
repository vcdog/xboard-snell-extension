    window.xseRc2WatchSettings=(enabled,signal)=>
        xseMachineRequest('/watch',enabled===undefined?undefined:{enabled},signal);
