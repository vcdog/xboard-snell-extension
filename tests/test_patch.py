#!/usr/bin/env python3
"""Synthetic PHP fixture tests. Exact upstream anchors separately checked through GitHub."""
import hashlib, json, pathlib, shutil, subprocess, sys, tempfile, unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
FIXTURES={
'app/Http/Controllers/V1/Client/ClientController.php':'''<?php
class ClientController {function a($request,$user,$protocolInstance,$servers = null) {
        if ($servers === null) {
            $servers = ServerService::getAvailableServers($user);
        }
        $serversFiltered = $this->addPrefixToServerName($serversFiltered);
        return $protocolInstance->handle();
}}
''',
'resources/views/admin.blade.php':'''<!doctype html>
<html><body>
  <div id="root"></div>
</body></html>
''',
'app/Services/OrderService.php':'''<?php
class OrderService {
    public function open(): void
    {
        $openedOrder = DB::transaction(function () {
            $order = $this->lockCurrentOrderWhenStatus(Order::STATUS_PROCESSING);
            match($order->period) {
                Plan::PERIOD_RESET_TRAFFIC => app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER),
                default => null
            };
            $order->status = Order::STATUS_COMPLETED;
            return $order;
        });
        $eventId = 1;
        if ($eventId) {
            $this->openEvent($eventId);
        }
    }
    function buyByPeriod($order) {
        if ($this->user->expired_at === NULL || $order->type === Order::TYPE_NEW_PURCHASE)
            app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER);
    }
    private function buyByOneTime(Plan $plan)
    {
        app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER);
    }
}
''',
'app/Services/NodeSyncService.php':'''<?php
class NodeSyncService {
    public static function notifyConfigUpdated(int $nodeId): void
    {
    }
    public static function notifyFullSync(int $nodeId): void
    {
    }
    public static function group($servers) {
        foreach ($servers as $server) {
            if (!self::isNodeOnline($server->id))
                continue;

            $users = ServerService::getAvailableUsers($server)->toArray();
        }
    }
    public static function changed($servers,$user) {
        foreach ($servers as $server) {
            if (!self::isNodeOnline($server->id))
                continue;

            if ($user->isAvailable()) {
            }
        }
    }
    public static function removed($servers) {
        foreach ($servers as $server) {
            if (!self::isNodeOnline($server->id))
                continue;

            self::push($server->id, 'sync.user.delta', [
            ]);
        }
    }
}
''',
'app/Console/Commands/CheckTrafficExceeded.php':'''<?php
class CheckTrafficExceeded {
    function check($servers) {
            foreach ($servers as $server) {
                if (!NodeSyncService::isNodeOnline($server->id)) {
                    continue;
                }
            }
    }
}
''',
'app/Http/Controllers/V2/Admin/TrafficResetController.php':'''<?php
class TrafficResetController {
    function resetUser($user,$success){
            if (!$success) {
                return false;
            }
        return true;
    }
}
''',
'app/Services/TrafficResetService.php':'''<?php
class TrafficResetService {
    function performReset($user,$triggerSource){
        $oldUpload = $user->u ?? 0;
        return true;
    }
}
''',
'app/Console/Kernel.php':'''<?php
class Kernel {
    function schedule($schedule): void {
        // reset
        $schedule->command('reset:traffic')->everyMinute();
    }
}
''',
'app/Models/Server.php':'''<?php
class Server {
    public const TYPE_MIERU = 'mieru';
    public const VALID_TYPES = [
        self::TYPE_MIERU,
    ];
    private const PROTOCOL_CONFIGURATIONS = [
    ];
}
''',
'app/Services/ServerService.php':'''<?php
class ServerService {
    function a($machine) {return Server::where('machine_id', $machine->id)->get();}
    function b($servers,$user) {
        $servers = collect($servers)->map(function ($server) use ($user) {
            return $server;
        })->toArray();
        return $servers;
    }
    function c($serverType) {
        return Server::query()
            ->when($serverType, fn() => true)->first();
    }
}
''',
'app/Http/Controllers/V2/Server/MachineController.php':'''<?php
class MachineController {
    function nodes($machine) {
        $nodes = ServerService::getMachineNodes($machine)
            ->map(fn($node) => [
                'id' => $node->id,
                'type' => $node->type,
                'name' => $node->name,
            ])->values();
    }
    function heartbeat($machine, $request, $historyData) {
        ServerMachineLoadHistory::create($historyData);
    }
}
''',
'app/Http/Controllers/V2/Admin/Server/MachineController.php':'''<?php
class MachineController {
    public function save(Request $request)
    {
        return true;
    }
    public function drop(Request $request)
    {
        return true;
    }
}
''',
'app/Http/Controllers/V2/Admin/Server/ManageController.php':'''<?php
class ManageController {function a(){return ServerService::getAllServers()->map(function ($item) {return $item;});}}
''',
'app/Http/Routes/V2/AdminRoute.php':'''<?php
class AdminRoute {function map($router) {
            // Config
            $router->group([
                'prefix' => 'server/manage'
            ], function ($router) {});
}}
''',
'app/Http/Routes/V2/ServerRoute.php':'''<?php
class ServerRoute {function map($router) {
        $router->group([
            'prefix' => 'server/machine',
        ], function ($router) {});
}}
''',
'app/Protocols/Surge.php':'''<?php
class Surge {
    public $allowedProtocols = [
        Server::TYPE_HTTP,
    ];
    function a($servers) {
        foreach ($servers as $item) {
        }
    }
}
''',
'app/Protocols/ClashMeta.php':'''<?php
class ClashMeta {
    public $allowedProtocols = [
        Server::TYPE_MIERU,
    ];
    function a($servers) {
        foreach ($servers as $item) {
        }
    }
}
''',
}
class TestPatch(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.root=pathlib.Path(self.tmp.name)/'app';self.root.mkdir();(self.root/'artisan').touch();self.backup=pathlib.Path(self.tmp.name)/'backup'
        for path,s in FIXTURES.items():
            f=self.root/path;f.parent.mkdir(parents=True,exist_ok=True);f.write_text(s)
        self.panel=pathlib.Path(self.tmp.name)/'test-panel'
        shutil.copytree(ROOT/'panel',self.panel)
        registry=self.panel/'adapters/xboard/versions.json'
        data=json.loads(registry.read_text())
        self.commit=data['default_commit']
        entry=data['versions'][self.commit]
        def blob(b):return hashlib.sha1(f'blob {len(b)}\0'.encode()+b).hexdigest()
        entry['backend_blobs']={p:blob((self.root/p).read_bytes()) for p in FIXTURES}
        admin=self.root/'public/assets/admin';admin.mkdir(parents=True)
        (admin/'manifest.json').write_text('{}')
        entry['admin_blobs']={'manifest.json':blob(b'{}')}
        registry.write_text(json.dumps(data))
    def tearDown(self): self.tmp.cleanup()
    def run_patch(self,mode,*extra,commit=None,allow=True):
        args=[sys.executable,str(self.panel/'apply.py'),str(self.root),'--backup',str(self.backup),mode]
        if allow:args+=['--allow-non-git']
        if commit is not False:args+=['--upstream-commit',commit or self.commit]
        return subprocess.run(args+list(extra),capture_output=True,text=True)
    def test_apply_restore(self):
        r=self.run_patch('--check');self.assertEqual(r.returncode,0,r.stderr);self.assertFalse(self.backup.exists())
        r=self.run_patch('--apply');self.assertEqual(r.returncode,0,r.stderr);self.assertTrue((self.root/'app/SnellExtension/Panel.php').exists());self.assertIn('TYPE_SNELL',(self.root/'app/Models/Server.php').read_text())
        self.assertIn("@include('snell-extension.product')",(self.root/'resources/views/admin.blade.php').read_text())
        self.assertTrue((self.root/'resources/views/snell-extension/product.blade.php').is_file())
        self.assertTrue((self.root/'public/snell-extension/product.js').is_file())
        self.assertIn("@include('snell-extension.machine')",(self.root/'resources/views/admin.blade.php').read_text())
        self.assertTrue((self.root/'resources/views/snell-extension/machine.blade.php').is_file())
        self.assertTrue((self.root/'public/snell-extension/machine.js').is_file())
        self.assertIn("@include('snell-extension.node')",(self.root/'resources/views/admin.blade.php').read_text())
        self.assertTrue((self.root/'public/snell-extension/node.js').is_file())
        machine=(self.root/'app/Http/Controllers/V2/Server/MachineController.php').read_text()
        self.assertIn('NativeNodeKernel::discovery',machine)
        self.assertIn('NativeNodeKernel::observe',machine)
        self.assertIn('NativeMachineAdmin::save',(self.root/'app/Http/Controllers/V2/Admin/Server/MachineController.php').read_text())
        self.assertIn('/snell/product/machine/status',(self.root/'app/Http/Routes/V2/AdminRoute.php').read_text())
        reset=(self.root/'app/Services/TrafficResetService.php').read_text()
        self.assertIn('NativeResetBarrier::readyLocked',reset)
        self.assertIn('NativeCompatibleReset::refreshLocked',reset)
        self.assertIn('NativeCompatibleReset::orderReset',(self.root/'app/Services/OrderService.php').read_text())
        self.assertIn('if ($eventId && !$handledOrderEvent)',(self.root/'app/Services/OrderService.php').read_text())
        self.assertIn('lockForUpdate()',reset)
        self.assertIn('reset_pending',(self.root/'app/Http/Controllers/V2/Admin/TrafficResetController.php').read_text())
        self.assertIn('NativeWatchEvents::route', (self.root/'app/Services/NodeSyncService.php').read_text())
        self.assertIn('NativeWatchEvents::route', (self.root/'app/Console/Commands/CheckTrafficExceeded.php').read_text())
        kernel=(self.root/'app/Console/Kernel.php').read_text()
        self.assertIn("config('snell-extension.native_archive', false)",kernel)
        self.assertIn("config('snell-extension.native_quota_schedule', false)",kernel)
        self.assertIn("snell:native-archive --days=30 --limit=200",kernel)
        self.assertIn("reset:traffic",kernel)
        self.assertTrue((self.root/'app/Console/Commands/SnellNativeArchive.php').exists())
        r=self.run_patch('--restore');self.assertEqual(r.returncode,0,r.stderr);self.assertFalse((self.root/'app/SnellExtension/Panel.php').exists())
        self.assertFalse((self.root/'app/Console/Commands/SnellNativeArchive.php').exists())
        for path,s in FIXTURES.items():self.assertEqual((self.root/path).read_text(),s)
    def test_check_restore_read_only_and_drift(self):
        r=self.run_patch('--apply');self.assertEqual(r.returncode,0,r.stderr)
        manifest=json.loads((self.backup/'manifest.json').read_text())
        before={p:(self.root/p).read_bytes() for p in manifest['files']}
        report=self.backup.parent/'restore-report.json'
        r=self.run_patch('--check-restore','--report',str(report));self.assertEqual(r.returncode,0,r.stderr)
        result=json.loads(report.read_text())
        self.assertTrue(result['source_restore_ready']);self.assertIsNone(result['runtime_drained'])
        self.assertIsNone(result['database_migration_verified']);self.assertFalse(result['production_ready'])
        self.assertEqual(before,{p:(self.root/p).read_bytes() for p in manifest['files']})
        original=self.backup/'original'/'app/Models/Server.php'
        original.write_bytes(original.read_bytes()+b'\n// backup damage\n')
        r=self.run_patch('--check-restore','--report',str(report));self.assertNotEqual(r.returncode,0)
        self.assertIn('backup corrupt',r.stderr);self.assertFalse(json.loads(report.read_text())['source_restore_ready'])
        self.assertEqual(before,{p:(self.root/p).read_bytes() for p in manifest['files']})
        original.write_text(FIXTURES['app/Models/Server.php'])
        modified=self.root/'app/Models/Server.php'
        modified.write_bytes(modified.read_bytes()+b'\n// external edit\n')
        r=self.run_patch('--check-restore');self.assertNotEqual(r.returncode,0)
        self.assertIn('changed since patch',r.stderr)
        self.assertIn('external edit',modified.read_text())
    def test_restore_refuses_truncated_manifest(self):
        r=self.run_patch('--apply');self.assertEqual(r.returncode,0,r.stderr)
        path=self.backup/'manifest.json';manifest=json.loads(path.read_text())
        before={p:(self.root/p).read_bytes() for p in manifest['files']}
        del manifest['files'][next(iter(manifest['files']))]
        path.write_text(json.dumps(manifest))
        for flag in ('--check-restore','--restore'):
            r=self.run_patch(flag);self.assertNotEqual(r.returncode,0)
            self.assertIn('incomplete source restore manifest',r.stderr)
        self.assertEqual(before,{p:(self.root/p).read_bytes() for p in before})
    def test_fail_closed(self):
        f=self.root/'app/Models/Server.php';f.write_text(f.read_text().replace('TYPE_MIERU','TYPE_CHANGED'));before=f.read_bytes();r=self.run_patch('--apply');self.assertNotEqual(r.returncode,0);self.assertEqual(f.read_bytes(),before);self.assertFalse(self.backup.exists())
    def test_restore_refuses_external_edit(self):
        r=self.run_patch('--apply');self.assertEqual(r.returncode,0,r.stderr);f=self.root/'app/Models/Server.php';f.write_text(f.read_text()+'\n// external edit\n');r=self.run_patch('--restore');self.assertNotEqual(r.returncode,0);self.assertIn('external edit',f.read_text())
    def test_unknown_and_unidentified_versions_fail_closed(self):
        for kwargs in ({'commit':'f'*40},{'commit':False},{'allow':False}):
            r=self.run_patch('--apply',**kwargs)
            self.assertNotEqual(r.returncode,0,r.stdout)
            self.assertFalse(self.backup.exists())
    def test_same_anchor_different_bytes_rejected(self):
        f=self.root/'app/Models/Server.php';f.write_text(f.read_text()+'\n// drift\n')
        report=pathlib.Path(self.tmp.name)/'report.json'
        r=self.run_patch('--check','--report',str(report))
        self.assertNotEqual(r.returncode,0)
        self.assertIn('fingerprint mismatch',r.stderr)
        self.assertEqual(json.loads(report.read_text())['status'],'blocked')
    def test_frontend_bytes_and_extra_assets_fail_closed(self):
        f=self.root/'public/assets/admin/manifest.json'
        f.write_text('{"changed":true}')
        self.assertNotEqual(self.run_patch('--apply').returncode,0)
        f.write_text('{}')
        extra=f.parent/'unexpected.js';extra.write_text('/* extra */')
        self.assertNotEqual(self.run_patch('--apply').returncode,0)
        extra.unlink();f.unlink()
        self.assertNotEqual(self.run_patch('--apply').returncode,0)
        self.assertFalse(self.backup.exists())
    def test_report_and_apply_restore_reapply(self):
        report=pathlib.Path(self.tmp.name)/'report.json'
        r=self.run_patch('--check','--report',str(report))
        self.assertEqual(r.returncode,0,r.stderr)
        result=json.loads(report.read_text())
        self.assertEqual(result['admin_assets'],'verified')
        self.assertEqual(result['upstream_commit'],self.commit)
        self.assertFalse(result['production_ready'])
        self.assertTrue(any('000020' in p for p in result['migration_files']))
        self.assertEqual(self.run_patch('--apply').returncode,0)
        first=json.loads((self.backup/'manifest.json').read_text())
        self.assertEqual(self.run_patch('--restore').returncode,0)
        self.backup=self.backup.with_name('second-backup')
        self.assertEqual(self.run_patch('--apply').returncode,0)
        second=json.loads((self.backup/'manifest.json').read_text())
        self.assertEqual(first['files'],second['files'])
    def test_git_checkout_cannot_bypass_unknown_commit(self):
        subprocess.run(['git','init','-q',str(self.root)],check=True)
        subprocess.run(['git','-C',str(self.root),'add','.'],check=True)
        subprocess.run(['git','-C',str(self.root),'-c','user.name=fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture'],check=True)
        r=self.run_patch('--apply')
        self.assertNotEqual(r.returncode,0)
        self.assertIn('differs from checkout',r.stderr)
        self.assertFalse(self.backup.exists())
    def test_unregistered_migration_and_symlink_rejected(self):
        m=self.root/'database/migrations/extra.php'
        m.parent.mkdir(parents=True)
        m.write_text('<?php')
        r=self.run_patch('--apply')
        self.assertNotEqual(r.returncode,0)
        self.assertIn('migration inventory mismatch',r.stderr)
        m.unlink()
        outside=pathlib.Path(self.tmp.name)/'outside';outside.mkdir()
        (self.root/'app/SnellExtension').symlink_to(outside,target_is_directory=True)
        r=self.run_patch('--apply')
        self.assertNotEqual(r.returncode,0)
        self.assertIn('symlink not permitted',r.stderr)
        self.assertEqual(list(outside.iterdir()),[])
        self.assertFalse(self.backup.exists())
    def test_unreadable_git_identity_not_a_source_export(self):
        (self.root/'.git').write_text('gitdir: /nonexistent/gitdir\n')
        r=self.run_patch('--apply')
        self.assertNotEqual(r.returncode,0)
        self.assertIn('checkout identity unreadable',r.stderr)
        self.assertFalse(self.backup.exists())
if __name__=='__main__': unittest.main(verbosity=2)
