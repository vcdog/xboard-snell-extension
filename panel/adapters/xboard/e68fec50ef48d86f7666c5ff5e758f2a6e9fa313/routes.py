"""Version-pinned routes adapter; anchor edits preserved from R4 baseline."""

def apply(patch):
    patch('app/Http/Routes/V2/AdminRoute.php',[
        ('            // Config\n', '''            // Snell native preview: inherited admin auth; no public export or billing.
            $router->get('/snell/product/index', [\\App\\SnellExtension\\NativeProductController::class, 'index']);
            $router->get('/snell/product/machine/status', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'status']);
            $router->get('/snell/product/machine/history', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'history']);
            $router->get('/snell/product/machine/catalog', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'catalog']);
            $router->post('/snell/product/machine/link-native', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'linkNative']);
            $router->post('/snell/product/machine/capability', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'capability']);
            $router->post('/snell/product/machine/tls-policy', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'tlsPolicy']);
            $router->post('/snell/product/machine/bootstrap-token', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'rotateBootstrapToken']);
            $router->post('/snell/product/machine/credential', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'credential']);
            $router->get('/snell/product/watch', [\\App\\SnellExtension\\NativeWatchSettings::class, 'settings']);
            $router->post('/snell/product/watch', [\\App\\SnellExtension\\NativeWatchSettings::class, 'settings']);
            $router->get('/snell/product/node-kernels', [\\App\\SnellExtension\\NativeNodeKernel::class, 'admin']);
            $router->post('/snell/product/node-kernels', [\\App\\SnellExtension\\NativeNodeKernel::class, 'admin']);
            $router->get('/snell/product/subscription-labels', [\\App\\SnellExtension\\NativeSubscriptionLabels::class, 'settings']);
            $router->post('/snell/product/subscription-labels', [\\App\\SnellExtension\\NativeSubscriptionLabels::class, 'settings']);
            $router->post('/snell/product/maintenance/begin', [\\App\\SnellExtension\\NativeMaintenance::class, 'begin']);
            $router->get('/snell/product/maintenance/status', [\\App\\SnellExtension\\NativeMaintenance::class, 'status']);
            $router->post('/snell/product/maintenance/finish', [\\App\\SnellExtension\\NativeMaintenance::class, 'finish']);
            $router->post('/snell/product/maintenance/cancel', [\\App\\SnellExtension\\NativeMaintenance::class, 'cancel']);
            $router->get('/snell/product/context', [\\App\\SnellExtension\\NativeProductController::class, 'context']);
            $router->post('/snell/product/scope/create', [\\App\\SnellExtension\\NativeControlController::class, 'productCreateScope']);
            $router->post('/snell/product/create', [\\App\\SnellExtension\\NativeControlController::class, 'productCreate']);
            $router->post('/snell/product/copy', [\\App\\SnellExtension\\NativeControlController::class, 'productCopy']);
            $router->post('/snell/product/edit', [\\App\\SnellExtension\\NativeProductController::class, 'editDraft']);
            $router->post('/snell/product/udp', [\\App\\SnellExtension\\NativeProductController::class, 'udp']);
            $router->post('/snell/product/transport/draft', [\\App\\SnellExtension\\NativeProductController::class, 'transportDraft']);
            $router->post('/snell/product/transport/publication', [\\App\\SnellExtension\\NativeProductController::class, 'transportPublication']);
            $router->post('/snell/product/detach', [\\App\\SnellExtension\\NativeNodeDetach::class, 'begin']);
            $router->post('/snell/product/rebind', [\\App\\SnellExtension\\NativeNodeDetach::class, 'rebind']);
            $router->post('/snell/product/force-retire', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'forceRetire']);
            $router->post('/snell/product/state', [\\App\\SnellExtension\\NativeProductController::class, 'state']);
            $router->post('/snell/product/state/batch', [\\App\\SnellExtension\\NativeProductController::class, 'batchState']);
            $router->post('/snell/product/metadata', [\\App\\SnellExtension\\NativeProductController::class, 'metadata']);
            $router->post('/snell/product/sort', [\\App\\SnellExtension\\NativeProductController::class, 'sortCatalog']);
            $router->post('/snell/product/usage/reset', [\\App\\SnellExtension\\NativeProductController::class, 'resetUsage']);
            $router->post('/snell/product/publication', [\\App\\SnellExtension\\NativeProductController::class, 'publication']);
            $router->get('/snell/native/index', [\\App\\SnellExtension\\NativeControlController::class, 'index']);
            $router->post('/snell/native/scope/create', [\\App\\SnellExtension\\NativeControlController::class, 'createScope']);
            $router->post('/snell/native/node/create', [\\App\\SnellExtension\\NativeControlController::class, 'createNode']);
            $router->post('/snell/native/enable', [\\App\\SnellExtension\\NativeControlController::class, 'setEnabled']);
            $router->get('/snell/native/monthly', [\\App\\SnellExtension\\NativeControlController::class, 'monthly']);
            $router->post('/snell/native/receipts/archive', [\\App\\SnellExtension\\NativeControlController::class, 'archiveReceipts']);
            $router->get('/snell/native/receipts/detail', [\\App\\SnellExtension\\NativeControlController::class, 'receiptDetail']);
            $router->get('/snell/native/quota/recovery', [\\App\\SnellExtension\\NativeControlController::class, 'quotaRecovery']);
            $router->get('/snell/native/reset/status', [\\App\\SnellExtension\\NativeControlController::class, 'resetStatus']);
            $router->get('/snell/native/reconciliation/detail', [\\App\\SnellExtension\\NativeControlController::class, 'reconciliationDetail']);
            $router->get('/snell/native/reconciliation/pending', [\\App\\SnellExtension\\NativeControlController::class, 'reconciliationPending']);
            $router->post('/snell/native/reconciliation/resolve', [\\App\\SnellExtension\\NativeControlController::class, 'reconciliationResolve']);
            // Snell Extension: inherits existing Xboard admin and audit middleware.
            $router->get('/snell/index', [\\App\\SnellExtension\\AdminController::class, 'index']);
            $router->post('/snell/agent/create', [\\App\\SnellExtension\\AdminController::class, 'createAgent']);
            $router->post('/snell/agent/enrollment', [\\App\\SnellExtension\\AdminController::class, 'renewEnrollment']);
            $router->post('/snell/agent/update', [\\App\\SnellExtension\\AdminController::class, 'updateAgent']);
            $router->post('/snell/node/save', [\\App\\SnellExtension\\AdminController::class, 'saveNode']);
            // Config
'''),
        ("'prefix' => 'server/manage'", "'prefix' => 'server/manage',\n                'middleware' => [\\App\\SnellExtension\\NativeGuard::class]")])
    patch('app/Http/Routes/V2/ServerRoute.php',[
        ("        $router->group([\n            'prefix' => 'server/machine',", '''        // Native PSK preview uses separately scoped bearer credentials.
        $router->post('server/snell/native/inventory', [\\App\\SnellExtension\\NativeControlController::class, 'inventory']);
        $router->post('server/snell/native/maintenance/check', [\\App\\SnellExtension\\NativeControlController::class, 'maintenanceChallenge']);
        $router->post('server/snell/native/maintenance/ack', [\\App\\SnellExtension\\NativeControlController::class, 'maintenanceAck']);
        $router->post('server/snell/native/runtime/report', [\\App\\SnellExtension\\NativeControlController::class, 'runtimeReport']);
        $router->post('server/snell/native/machine/runtime', [\\App\\SnellExtension\\NativeControlController::class, 'machineRuntime']);
        $router->post('server/snell/native/billing/summary', [\\App\\SnellExtension\\NativeControlController::class, 'billingSummary']);
        $router->post('server/snell/native/billing/reconcile', [\\App\\SnellExtension\\NativeControlController::class, 'billingReconcile']);
        $router->post('server/snell/native/snapshot', [\\App\\SnellExtension\\NativeControlController::class, 'snapshot']);
        $router->post('server/snell/native/network/ready', [\\App\\SnellExtension\\NativeControlController::class, 'networkReady']);
        $router->post('server/snell/native/ingress/ready', [\\App\\SnellExtension\\NativeControlController::class, 'ingressReady']);
        $router->post('server/snell/native/shadowtls/ready', [\\App\\SnellExtension\\NativeControlController::class, 'shadowTLSReady']);
        $router->post('server/snell/native/devices', [\\App\\SnellExtension\\NativeControlController::class, 'devices']);
        $router->post('server/snell/native/report', [\\App\\SnellExtension\\NativeControlController::class, 'report']);
        $router->post('server/snell/native/settle', [\\App\\SnellExtension\\NativeControlController::class, 'settle']);
        $router->post('server/snell/native/quota/handoff', [\\App\\SnellExtension\\NativeControlController::class, 'quotaHandoff']);
        $router->post('server/snell/native/drain/targets', [\\App\\SnellExtension\\NativeControlController::class, 'drainTargets']);
        $router->post('server/snell/native/drain/ack', [\\App\\SnellExtension\\NativeControlController::class, 'drainAck']);
        // Separate scoped bearer credentials; never use the global server token.
        $router->post('server/snell/register', [\\App\\SnellExtension\\AgentController::class, 'register'])->middleware('throttle:10,1');
        $router->post('server/snell/sync', [\\App\\SnellExtension\\AgentController::class, 'sync'])->middleware('throttle:120,1');
        $router->group([
            'prefix' => 'server/machine',''')])
