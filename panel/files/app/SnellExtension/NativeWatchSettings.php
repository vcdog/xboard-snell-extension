<?php
declare(strict_types=1);

namespace App\SnellExtension;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class NativeWatchSettings
{
    private const KEY = 'xse_snell_watch_enabled';
    private const HEARTBEAT = 'xse:watch:worker:v1';

    // Workerman lives across requests. Read the persisted value directly so a
    // request-local settings cache cannot keep a disabled socket alive.
    private static function configured(): ?bool
    {
        if (!NativeWatchState::enabled()) return false;
        try {
            $value = DB::table('v2_settings')->where('name', self::KEY)->value('value');
            // Preserve installations that explicitly enabled Watch via Compose.
            return $value === null || (string)$value === '1';
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function enabled(): bool
    {
        return self::configured() === true;
    }

    public static function heartbeat(int $connected): void
    {
        try {
            Cache::put(self::HEARTBEAT, ['at'=>time(), 'connected'=>$connected], 15);
        } catch (\Throwable $e) {
            // A diagnostic outage must not terminate existing connections.
        }
    }

    private static function connected(): ?int
    {
        try {
            $sample = Cache::get(self::HEARTBEAT);
            $at = $sample['at'] ?? null;
            $count = $sample['connected'] ?? null;
            if (is_int($at) && $at <= time() && time()-$at < 15 && is_int($count) && $count >= 0)
                return $count;
        } catch (\Throwable $e) {}
        return null;
    }

    public static function advertise(): bool
    {
        return self::enabled() && self::connected() !== null;
    }

    public function settings(Request $request)
    {
        NativeProductController::gate();
        abort_unless(Auth::guard('sanctum')->user()?->is_admin, 403);
        $available = NativeWatchState::enabled();
        $connected = $available ? self::connected() : null;
        if ($request->isMethod('POST')) {
            $enabled = $request->input('enabled');
            abort_unless(is_bool($enabled) && count($request->all()) === 1, 422);
            abort_unless($available && (!$enabled || $connected !== null), 409, 'Watch worker unavailable');
            admin_setting([self::KEY => $enabled ? '1' : '0']);
            abort_unless(self::configured() === $enabled, 503);
        }
        $current = self::configured();
        abort_if($current === null, 503);
        return response()->json([
            'available'=>$available, 'enabled'=>$current,
            'worker_ready'=>$connected !== null, 'connected_nodes'=>$connected,
        ])->header('Cache-Control','no-store, private');
    }
}
