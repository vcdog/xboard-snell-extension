"""Version-pinned events adapter; anchor edits preserved from R4 baseline."""

def apply(patch):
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
            if (filter_var(config('snell-extension.capacity_v2', false), FILTER_VALIDATE_BOOLEAN)) {
                $schedule->command('snell:capacity')->everyFifteenSeconds()->withoutOverlapping(3)->runInBackground();
            } elseif (filter_var(config('snell-extension.native_archive', false), FILTER_VALIDATE_BOOLEAN)) {
                $schedule->command('snell:native-archive --days=30 --limit=200')->hourly()->onOneServer()->withoutOverlapping(60);
            }
            if (filter_var(config('snell-extension.native_quota_schedule', false), FILTER_VALIDATE_BOOLEAN)
                && filter_var(config('snell-extension.native_quota_bridge', false), FILTER_VALIDATE_BOOLEAN)) {
                $schedule->command('snell:native-quota-bridge --limit=200')->everyMinute()->onOneServer()->withoutOverlapping(5);
            }
        }
        // reset
''')])
