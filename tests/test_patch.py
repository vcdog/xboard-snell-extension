#!/usr/bin/env python3
"""Synthetic PHP fixture tests. Exact upstream anchors separately checked through GitHub."""
import pathlib, subprocess, sys, tempfile, unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
FIXTURES={
'app/Http/Controllers/V1/Client/ClientController.php':'''<?php
class ClientController {function a($request,$user,$protocolInstance) {
            $servers = ServerService::getAvailableServers($user);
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
'app/Http/Controllers/V2/Admin/Server/MachineController.php':'''<?php
class MachineController {
    public function save(Request $request)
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
    def tearDown(self): self.tmp.cleanup()
    def run_patch(self,mode):
        return subprocess.run([sys.executable,str(ROOT/'panel/apply.py'),str(self.root),'--backup',str(self.backup),'--allow-non-git',mode],capture_output=True,text=True)
    def test_apply_restore(self):
        r=self.run_patch('--check');self.assertEqual(r.returncode,0,r.stderr);self.assertFalse(self.backup.exists())
        r=self.run_patch('--apply');self.assertEqual(r.returncode,0,r.stderr);self.assertTrue((self.root/'app/SnellExtension/Panel.php').exists());self.assertIn('TYPE_SNELL',(self.root/'app/Models/Server.php').read_text())
        self.assertIn("@include('snell-extension.product')",(self.root/'resources/views/admin.blade.php').read_text())
        self.assertTrue((self.root/'resources/views/snell-extension/product.blade.php').is_file())
        self.assertTrue((self.root/'public/snell-extension/product.js').is_file())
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
    def test_fail_closed(self):
        f=self.root/'app/Models/Server.php';f.write_text(f.read_text().replace('TYPE_MIERU','TYPE_CHANGED'));before=f.read_bytes();r=self.run_patch('--apply');self.assertNotEqual(r.returncode,0);self.assertEqual(f.read_bytes(),before);self.assertFalse(self.backup.exists())
    def test_restore_refuses_external_edit(self):
        r=self.run_patch('--apply');self.assertEqual(r.returncode,0,r.stderr);f=self.root/'app/Models/Server.php';f.write_text(f.read_text()+'\n// external edit\n');r=self.run_patch('--restore');self.assertNotEqual(r.returncode,0);self.assertIn('external edit',f.read_text())
if __name__=='__main__': unittest.main(verbosity=2)
