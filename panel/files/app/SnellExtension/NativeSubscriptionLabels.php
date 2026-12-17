<?php
declare(strict_types=1);

namespace App\SnellExtension;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class NativeSubscriptionLabels
{
    private const KEY = 'xse_snell_subscription_labels';
    private const VERSIONS = [4=>'⁴', 5=>'⁵', 6=>'⁶'];

    // A long-lived worker must see the next subscription's current setting.
    private static function configured(): ?bool
    {
        try {
            $value = DB::table('v2_settings')->where('name', self::KEY)->value('value');
            return $value === null ? true : (string) $value === '1';
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function settings(Request $request)
    {
        NativeProductController::gate();
        abort_unless(Auth::guard('sanctum')->user()?->is_admin, 403);
        $current = self::configured();
        abort_if($current === null, 503);
        if ($request->isMethod('POST')) {
            $enabled = $request->input('enabled');
            abort_unless(is_bool($enabled) && count($request->all()) === 1, 422);
            admin_setting([self::KEY => $enabled ? '1' : '0']);
            $current = self::configured();
            abort_unless($current === $enabled, 503);
        }
        return response()->json(['enabled'=>$current])->header('Cache-Control', 'no-store, private');
    }

    // Run once per export, after authorization. Only the per-request copies change.
    public static function mark(array $nodes): array
    {
        if (!$nodes || self::configured() !== true) return $nodes;
        foreach ($nodes as &$node) {
            if (($node['type'] ?? '') === 'snell' && ($node['protocol_settings']['backend'] ?? '') === 'native_network') {
                $node['protocol_settings']['subscription_labels'] = true;
            }
        }
        unset($node);
        return $nodes;
    }

    // Compact-name adapters call this after normalizing the base and before deduplication.
    public static function name(array $node, string $base): ?string
    {
        $p = $node['protocol_settings'] ?? [];
        if (($node['type'] ?? '') !== 'snell' || ($p['backend'] ?? '') !== 'native_network' ||
            ($p['subscription_labels'] ?? false) !== true) return null;
        $label = self::VERSIONS[(int) ($p['version'] ?? 0)] ?? null;
        if ($label === null) return null;
        if (!empty($p['shadow_tls'])) $label .= 'ˢ';
        elseif (($p['obfs'] ?? '') === 'http') $label .= 'ᴴ';

        $prefix = 'Snell '.(int) ($node['id'] ?? 0).' - ';
        if (str_starts_with($base, $prefix)) $base = substr($base, strlen($prefix));
        $base = preg_replace('/(?:[\x{1F1E6}-\x{1F1FF}]{2}\x{FE0F}?)+/u', '', $base);
        if ($base === null) return null;
        // Strip both legacy long labels and compact labels before appending one.
        $base = preg_replace('/(?:\h*(?:ᵛ[⁴⁵⁶](?:·(?:ˢᵗˡˢ³|ʰᵗᵗᵖ))?|[⁴⁵⁶][ˢᴴ]?))+$/uD', '', trim($base, " \t"));
        return $base === null || $base === '' ? null : $base.$label;
    }
}
