    window.xseSubscriptionLabels=(enabled,signal)=>
        xseMachineRequest('/subscription-labels',enabled===undefined?undefined:{enabled},signal);
