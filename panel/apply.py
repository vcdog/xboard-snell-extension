#!/usr/bin/env python3
"""Anchor-checked installer for Xboard e68fec5; no database or service mutations."""
import argparse, hashlib, json, os, pathlib, shutil, subprocess, sys
BASE=pathlib.Path(__file__).resolve().parent
BASELINE='e68fec50ef48d86f7666c5ff5e758f2a6e9fa313'

def digest(b): return hashlib.sha256(b).hexdigest()

def replace(s, old, new, label):
    n=s.count(old)
    if n!=1: raise ValueError(f'{label}: expected exactly one anchor, found {n}; manual merge required')
    return s.replace(old,new,1)

def patches(root):
    result={}
    def patch(path, edits):
        orig=(root/path).read_text(encoding='utf-8')
        s=orig
        for old,new in edits: s=replace(s,old,new,path)
        result[path]=s.encode()
    patch('app/Models/Server.php',[
        ("    public const TYPE_MIERU = 'mieru';", "    public const TYPE_MIERU = 'mieru';\n    public const TYPE_SNELL = 'snell';"),
        ('        self::TYPE_MIERU,','        self::TYPE_MIERU,\n        self::TYPE_SNELL,'),
        ('    private const PROTOCOL_CONFIGURATIONS = [', '''    private const PROTOCOL_CONFIGURATIONS = [
        self::TYPE_SNELL => [
            'backend' => ['type' => 'string', 'default' => 'legacy'],
            'agent_id' => ['type' => 'integer', 'default' => 0],
            'version' => ['type' => 'integer', 'default' => 6],
            'mode' => ['type' => 'string', 'default' => 'default'],
            'shadow_tls' => ['type' => 'boolean', 'default' => false],
            'shadow_host' => ['type' => 'string', 'default' => ''],
            'surge' => ['type' => 'boolean', 'default' => false],
            'mihomo' => ['type' => 'boolean', 'default' => false],
        ],''')])
    patch('app/Services/ServerService.php',[
        ("return Server::where('machine_id', $machine->id)","return Server::where('machine_id', $machine->id)\n            ->where('type', '!=', 'snell')"),
        ('$servers = collect($servers)->map(function ($server) use ($user) {', '''$servers = collect($servers)->map(function ($server) use ($user) {
            if ($server->type === 'snell') {
                return \\App\\SnellExtension\\Panel::credential($server, $user);
            }'''),
        ('            return $server;\n        })->toArray();','            return $server;\n        })->filter(fn($server) => $server !== null)->values()->toArray();'),
        ("        return Server::query()\n            ->when($serverType", "        return Server::query()\n            ->where('type', '!=', 'snell')\n            ->when($serverType")])
    patch('app/Http/Controllers/V2/Admin/Server/MachineController.php',[
        ('    public function save(Request $request)\n    {', '''    public function save(Request $request)
    {
        if ($request->has('snell_enabled')) {
            return \\App\\SnellExtension\\NativeMachineAdmin::save($request, fn() => $this->saveNative($request));
        }
        return $this->saveNative($request);
    }

    private function saveNative(Request $request)
    {''')])
    patch('app/Http/Controllers/V2/Admin/Server/ManageController.php',[
        ('ServerService::getAllServers()->map(function ($item) {', "ServerService::getAllServers()->filter(fn($node) => $node->type !== 'snell')->values()->map(function ($item) {")])
    patch('resources/views/admin.blade.php',[
        ('  <div id="root"></div>', '''  <div id="root"></div>
  @if(config('app.debug') === false && filter_var(config('snell-extension.native_preview', false), FILTER_VALIDATE_BOOLEAN) && filter_var(config('snell-extension.native_product_admin', false), FILTER_VALIDATE_BOOLEAN))
    @include('snell-extension.product')
  @endif''')])
    patch('app/Http/Routes/V2/AdminRoute.php',[
        ('            // Config\n', '''            // Snell native preview: inherited admin auth; no public export or billing.
            $router->get('/snell/product/index', [\\App\\SnellExtension\\NativeProductController::class, 'index']);
            $router->get('/snell/product/machine/status', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'status']);
            $router->post('/snell/product/machine/capability', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'capability']);
            $router->post('/snell/product/machine/bootstrap-token', [\\App\\SnellExtension\\NativeMachineAdmin::class, 'rotateBootstrapToken']);
            $router->get('/snell/product/context', [\\App\\SnellExtension\\NativeProductController::class, 'context']);
            $router->post('/snell/product/scope/create', [\\App\\SnellExtension\\NativeControlController::class, 'productCreateScope']);
            $router->post('/snell/product/create', [\\App\\SnellExtension\\NativeControlController::class, 'productCreate']);
            $router->post('/snell/product/edit', [\\App\\SnellExtension\\NativeProductController::class, 'editDraft']);
            $router->post('/snell/product/state', [\\App\\SnellExtension\\NativeProductController::class, 'state']);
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
        $router->post('server/snell/native/billing/summary', [\\App\\SnellExtension\\NativeControlController::class, 'billingSummary']);
        $router->post('server/snell/native/billing/reconcile', [\\App\\SnellExtension\\NativeControlController::class, 'billingReconcile']);
        $router->post('server/snell/native/snapshot', [\\App\\SnellExtension\\NativeControlController::class, 'snapshot']);
        $router->post('server/snell/native/ingress/ready', [\\App\\SnellExtension\\NativeControlController::class, 'ingressReady']);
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
    patch('app/Http/Controllers/V2/Admin/TrafficResetController.php',[
        ('            if (!$success) {', '''            if (!$success) {
            if (\\App\\SnellExtension\\NativeResetBarrier::appliesTo((int)$user->id)) {
                $barrier = \\App\\SnellExtension\\NativeResetBarrier::status((int)$user->id);
                if ($barrier['pending']) {
                    return response()->json(['status'=>'reset_pending','barrier'=>$barrier], 409);
                }
            }''')])
    patch('app/Services/TrafficResetService.php',[
        ('        $oldUpload = $user->u ?? 0;', '''        // Preview-only drain barrier. Never wait for a node inside SQL.
        if (\\App\\SnellExtension\\NativeResetBarrier::appliesTo((int)$user->id)) {
          $user = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
          if (in_array($triggerSource, [TrafficResetLog::SOURCE_AUTO, TrafficResetLog::SOURCE_CRON], true) && !$user->shouldResetTraffic()) {
            return false;
          }
          if (!\\App\\SnellExtension\\NativeResetBarrier::readyLocked((int)$user->id)) {
            return false;
          }
        } elseif (\\App\\SnellExtension\\NativeCompatibleReset::appliesTo((int)$user->id)) {
          \\App\\SnellExtension\\NativeCompatibleReset::refreshLocked($user);
          if (in_array($triggerSource, [TrafficResetLog::SOURCE_AUTO, TrafficResetLog::SOURCE_CRON], true) && !$user->shouldResetTraffic()) return false;
          if ($triggerSource === TrafficResetLog::SOURCE_MANUAL && !$this->canReset($user)) return false;
        }
        $oldUpload = $user->u ?? 0;''')])
    patch('app/Services/OrderService.php',[
        ("    public function open(): void\n    {\n        $openedOrder = DB::transaction(function () {","    public function open(): void\n    {\n        $handledOrderEvent = false;\n        $openedOrder = DB::transaction(function () use (&$handledOrderEvent) {"),
        ("            $order->status = Order::STATUS_COMPLETED;","            // A configured native reset event must share the compatible\n            // user's order transaction. Keep all other native event paths.\n            if (\\App\\SnellExtension\\NativeCompatibleReset::appliesTo((int)$this->user->id)) {\n                $eventId = match ((int) $order->type) {\n                    Order::TYPE_NEW_PURCHASE => admin_setting('new_order_event_id', 0),\n                    Order::TYPE_RENEWAL => admin_setting('renew_order_event_id', 0),\n                    Order::TYPE_UPGRADE => admin_setting('change_order_event_id', 0),\n                    default => 0,\n                };\n                if ((int) $eventId === 1) {\n                    \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user);\n                }\n                $handledOrderEvent = true;\n            }\n            $order->status = Order::STATUS_COMPLETED;"),
        ("        if ($eventId) {\n            $this->openEvent($eventId);\n        }","        if ($eventId && !$handledOrderEvent) {\n            $this->openEvent($eventId);\n        }"),
        ("Plan::PERIOD_RESET_TRAFFIC => app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER),","Plan::PERIOD_RESET_TRAFFIC => \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user),"),
        ("if ($this->user->expired_at === NULL || $order->type === Order::TYPE_NEW_PURCHASE)\n            app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER);","if ($this->user->expired_at === NULL || $order->type === Order::TYPE_NEW_PURCHASE)\n            \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user);"),
        ("private function buyByOneTime(Plan $plan)\n    {\n        app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER);","private function buyByOneTime(Plan $plan)\n    {\n        \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user);")])
    patch('app/Services/NodeSyncService.php',[
        ("    public static function notifyConfigUpdated(int $nodeId): void\n    {\n","    public static function notifyConfigUpdated(int $nodeId): void\n    {\n        if (\\App\\SnellExtension\\NativeWatchEvents::routeId($nodeId, 'sync.config')) return;\n"),
        ("    public static function notifyFullSync(int $nodeId): void\n    {\n","    public static function notifyFullSync(int $nodeId): void\n    {\n        if (\\App\\SnellExtension\\NativeWatchEvents::routeId($nodeId, 'sync.users')) return;\n"),
        ("        foreach ($servers as $server) {\n            if (!self::isNodeOnline($server->id))\n                continue;\n\n            $users = ServerService::getAvailableUsers($server)->toArray();","        foreach ($servers as $server) {\n            if (\\App\\SnellExtension\\NativeWatchEvents::route($server, 'sync.users')) continue;\n            if (!self::isNodeOnline($server->id))\n                continue;\n\n            $users = ServerService::getAvailableUsers($server)->toArray();"),
        ("        foreach ($servers as $server) {\n            if (!self::isNodeOnline($server->id))\n                continue;\n\n            if ($user->isAvailable()) {","        foreach ($servers as $server) {\n            if (\\App\\SnellExtension\\NativeWatchEvents::route($server, 'sync.user.delta')) continue;\n            if (!self::isNodeOnline($server->id))\n                continue;\n\n            if ($user->isAvailable()) {"),
        ("        foreach ($servers as $server) {\n            if (!self::isNodeOnline($server->id))\n                continue;\n\n            self::push($server->id, 'sync.user.delta', [","        foreach ($servers as $server) {\n            if (\\App\\SnellExtension\\NativeWatchEvents::route($server, 'sync.user.delta')) continue;\n            if (!self::isNodeOnline($server->id))\n                continue;\n\n            self::push($server->id, 'sync.user.delta', [")])
    patch('app/Console/Commands/CheckTrafficExceeded.php',[
        ("            foreach ($servers as $server) {\n                if (!NodeSyncService::isNodeOnline($server->id)) {","            foreach ($servers as $server) {\n                if (\\App\\SnellExtension\\NativeWatchEvents::route($server, 'sync.user.delta')) continue;\n                if (!NodeSyncService::isNodeOnline($server->id)) {")])
    patch('app/Console/Kernel.php',[
        ("        // reset\n", '''        // Snell preview maintenance: explicit opt-in only.
        if (filter_var(config('snell-extension.native_preview', false), FILTER_VALIDATE_BOOLEAN)) {
            if (filter_var(config('snell-extension.native_archive', false), FILTER_VALIDATE_BOOLEAN)) {
                $schedule->command('snell:native-archive --days=30 --limit=200')->hourly()->onOneServer()->withoutOverlapping(60);
            }
            if (filter_var(config('snell-extension.native_quota_schedule', false), FILTER_VALIDATE_BOOLEAN)
                && filter_var(config('snell-extension.native_quota_bridge', false), FILTER_VALIDATE_BOOLEAN)) {
                $schedule->command('snell:native-quota-bridge --limit=200')->everyMinute()->onOneServer()->withoutOverlapping(5);
            }
        }
        // reset
''')])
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
    for file in (BASE/'files').rglob('*'):
        if not file.is_file(): continue
        path=str(file.relative_to(BASE/'files'))
        if (root/path).exists(): raise ValueError(f'additive file already exists: {path}')
        result[path]=file.read_bytes()
    return result

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('root',type=pathlib.Path);p.add_argument('--backup',type=pathlib.Path,required=True)
    p.add_argument('--allow-non-git',action='store_true');g=p.add_mutually_exclusive_group(required=True);g.add_argument('--check',action='store_true');g.add_argument('--apply',action='store_true');g.add_argument('--restore',action='store_true');a=p.parse_args()
    root=a.root.resolve(); backup=a.backup.resolve()
    if root==backup or root in backup.parents: raise ValueError('backup must be outside Xboard source root')
    if not (root/'artisan').is_file(): raise ValueError('not an Xboard Laravel application root')
    if a.restore:
        manifest=json.loads((backup/'manifest.json').read_text());
        if manifest['root']!=str(root): raise ValueError('backup belongs to a different root')
        for rel,m in manifest['files'].items():
            dst=root/rel
            if not dst.is_file() or digest(dst.read_bytes())!=m['patched_sha256']: raise ValueError(f'{rel} changed since patch; refusing overwrite')
            if m['original'] and digest((backup/'original'/rel).read_bytes())!=m['original_sha256']: raise ValueError(f'backup corrupt: {rel}')
        for rel,m in manifest['files'].items():
            dst=root/rel
            if m['original']: shutil.copy2(backup/'original'/rel,dst)
            else: dst.unlink()
        print('Source restored. Database tables untouched. Stop agents / disable nodes before removing source.'); return
    try: commit=subprocess.check_output(['git','-C',str(root),'rev-parse','HEAD'],text=True,stderr=subprocess.DEVNULL).strip()
    except (OSError,subprocess.CalledProcessError): commit=None
    if commit!=BASELINE and not a.allow_non_git: raise ValueError('base commit not e68fec5; --allow-non-git is explicit opt-in for verified image/source')
    result=patches(root)
    # Lint every resulting PHP file in a temporary directory; never overwrite on failed preflight.
    import tempfile
    with tempfile.TemporaryDirectory() as td:
        for rel,b in result.items():
            if rel.endswith('.php'):
                f=pathlib.Path(td)/'lint.php';f.write_bytes(b)
                subprocess.run(['php','-l',str(f)],check=True,stdout=subprocess.DEVNULL)
    print('Preflight OK:',len(result),'files; no database changes.')
    for rel in sorted(result): print(' ',rel)
    if a.check: return
    if backup.exists(): raise ValueError('backup path already exists; use a fresh directory')
    backup.mkdir(parents=True,mode=0o700); os.chmod(backup,0o700)
    manifest={'root':str(root),'baseline':BASELINE,'files':{}}
    for rel,b in result.items():
        dst=root/rel; exists=dst.exists(); orig=dst.read_bytes() if exists else b''
        if exists:
            out=backup/'original'/rel;out.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dst,out)
        manifest['files'][rel]={'original':exists,'original_sha256':digest(orig),'patched_sha256':digest(b)}
    (backup/'manifest.json').write_text(json.dumps(manifest,indent=2))
    written=[]
    try:
        for rel,b in result.items():
            dst=root/rel;dst.parent.mkdir(parents=True,exist_ok=True);tmp=dst.with_name(dst.name+'.xse.tmp');tmp.write_bytes(b)
            if dst.exists(): shutil.copystat(dst,tmp)
            os.replace(tmp,dst);written.append(rel)
    except Exception:
        for rel in reversed(written):
            if manifest['files'][rel]['original']: shutil.copy2(backup/'original'/rel,root/rel)
            else: (root/rel).unlink()
        raise
    print('Applied. Review diff, run the dedicated migration, clear Laravel cache and restart application/queue workers in staging.')

if __name__=='__main__':
    try: main()
    except Exception as e: print('ERROR:',e,file=sys.stderr);sys.exit(1)
