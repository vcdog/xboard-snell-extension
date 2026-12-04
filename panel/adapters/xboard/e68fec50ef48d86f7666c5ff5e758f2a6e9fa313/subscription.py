"""Version-pinned subscription adapter; anchor edits preserved from R4 baseline."""

def apply(patch):
    patch('app/Http/Controllers/V1/Client/ClientController.php',[
        ('            $servers = ServerService::getAvailableServers($user);', '''            $servers = ServerService::getAvailableServers($user);
            $servers = array_merge($servers, \\App\\SnellExtension\\NativeProductIngress::subscriptionNodes($request, $user));'''),
        ('        return $protocolInstance->handle();', '''        $response = $protocolInstance->handle();
        if ($request->query('snell_preview') === '1' && $response instanceof \\Symfony\\Component\\HttpFoundation\\Response) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        return $response;''')])
    # Add only a new branch to the existing generation loop. Preserve custom templates.
    patch('app/Protocols/Surge.php',[
        ('        Server::TYPE_HTTP,','        Server::TYPE_HTTP,\n        Server::TYPE_SNELL,'),
        ('        foreach ($servers as $item) {', '''        foreach ($servers as $item) {
            if (($item['type'] ?? '') === 'snell') {
                if (request()->query('snell') === '1' && !empty($item['protocol_settings']['surge'])) {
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
                if (request()->query('snell') === '1' && !empty($item['protocol_settings']['mihomo'])) {
                    $entry = \\App\\SnellExtension\\Format::mihomo($item);
                    if ($entry !== null) {
                        $proxy[] = $entry;
                        $proxies[] = $item['name'];
                    }
                }
                continue;
            }''')])
