"""Version-pinned subscription adapter; anchor edits preserved from R4 baseline."""

def apply(patch):
    patch('app/Http/Controllers/V1/Client/ClientController.php',[
        ('        if ($servers === null) {', '''        $xseNativeSubscription = $servers === null;
        if ($servers === null) {'''),
        ('        $serversFiltered = $this->addPrefixToServerName($serversFiltered);', '''        $serversFiltered = $this->addPrefixToServerName($serversFiltered);
        // Resolve managed credentials after native plugin filters and
        // informational aliases, never give node derivation material to a hook.
        if ($xseNativeSubscription) {
            $managed = array_merge(
                \\App\\SnellExtension\\NativeProductIngress::subscriptionNodes($request, $user),
                \\App\\SnellExtension\\NativeShadowTLSSubscription::subscriptionNodes($request, $user),
                \\App\\SnellExtension\\NativeNetworkSubscription::subscriptionNodes($request, $user, $protocolClassName));
            $serversFiltered = array_merge($serversFiltered, $this->filterServers($managed, $requestedTypes, $filterKeywords));
        }'''),
        ('        return $protocolInstance->handle();', '''        $response = $protocolInstance->handle();
        if ($request->query('snell_preview') === '1' || $request->query('snell_shadowtls_preview') === '1' || ($xseNativeSubscription && \\App\\SnellExtension\\NativeNetworkSubscription::enabled())) {
            if (is_string($response)) $response = response($response);
            if ($response instanceof \\Symfony\\Component\\HttpFoundation\\Response) {
                $response->headers->set('Cache-Control', 'no-store, private');
                $response->headers->set('Pragma', 'no-cache');
                $response->headers->set('Referrer-Policy', 'no-referrer');
            }
        }
        return $response;''')])
    # Add only a new branch to the existing generation loop. Preserve custom templates.
    patch('app/Protocols/Surge.php',[
        ('        Server::TYPE_HTTP,','        Server::TYPE_HTTP,\n        Server::TYPE_SNELL,'),
        ('        foreach ($servers as $item) {', '''        foreach ($servers as $item) {
            if (($item['type'] ?? '') === 'snell') {
                if ((request()->query('snell') === '1' || ($item['protocol_settings']['backend'] ?? '') === 'native_network') && !empty($item['protocol_settings']['surge'])) {
                    $item['name'] = \\App\\SnellExtension\\NativeSubscriptionLabels::name($item, $item['name']) ?? $item['name'];
                    $line = \\App\\SnellExtension\\Format::surge($item);
                    if ($line !== null) {
                        $proxies .= $line;
                        $proxyGroup .= $item['name'] . ', ';
                    }
                }
                continue;
            }''')])
    patch('app/Protocols/ClashMeta.php',[
        ('        Server::TYPE_MIERU,','        Server::TYPE_MIERU,\n        Server::TYPE_SNELL,'),
        ('        foreach ($servers as $item) {', '''        foreach ($servers as $item) {
            if (($item['type'] ?? '') === 'snell') {
                if ((request()->query('snell') === '1' || ($item['protocol_settings']['backend'] ?? '') === 'native_network') && !empty($item['protocol_settings']['mihomo'])) {
                    $item['name'] = \\App\\SnellExtension\\NativeSubscriptionLabels::name($item, $item['name']) ?? $item['name'];
                    $entry = \\App\\SnellExtension\\Format::mihomo($item);
                    if ($entry !== null) {
                        $proxy[] = $entry;
                        $proxies[] = $item['name'];
                    }
                }
                continue;
            }''')])
