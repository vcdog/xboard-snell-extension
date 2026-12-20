<?php
declare(strict_types=1);

namespace App\SnellExtension;

use App\Models\Server;
use App\Models\ServerMachine;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Machine policy is durable. Runtime is a short-lived authenticated observation. */
final class NativeNodeKernel
{
    private const MODES = ['auto', 'singbox', 'xray'];
    private const PREFIX = 'xse_node_kernel_';

    private static function cacheKey(int $machine): string
    {
        return 'xse:native-kernels:v1:'.$machine;
    }

    private static function policies($nodes): array
    {
        $keys = $nodes->map(fn($n) => self::PREFIX.$n->id)->all();
        if (!$keys) return [];
        return DB::table('v2_settings')->whereIn('name', $keys)->pluck('value', 'name')->all();
    }

    private static function policy(Server $node, array $values): array
    {
        $raw = $values[self::PREFIX.$node->id] ?? 'auto';
        $mode = explode(':', $raw, 2)[0];
        abort_unless(in_array($mode, self::MODES, true), 503);
        $s = $node->protocol_settings ?? [];
        $network = strtolower(trim((string)($s['network'] ?? '')));
        $encrypted = $node->type === 'vless' && !empty($s['encryption']['enabled']);
        $revision = substr(hash('sha256', json_encode([
            $node->id, $node->machine_id, $node->type, $raw, $network, $s['version'] ?? null,
            $s['tls'] ?? null, $s['flow'] ?? null, $encrypted,
        ], JSON_THROW_ON_ERROR)), 0, 24);
        $allowed = self::MODES;
        if (in_array($network, ['xhttp', 'splithttp'], true) || $encrypted) {
            $allowed = ['auto', 'xray'];
        } elseif (in_array($node->type, ['hysteria2', 'tuic', 'anytls', 'naive', 'mieru', 'socks', 'http'], true) ||
            ($node->type === 'hysteria' && (int)($s['version'] ?? 1) !== 2)) {
            $allowed = ['auto', 'singbox'];
        }
        return compact('mode', 'revision', 'allowed');
    }

    // Called only after the native Machine controller has authenticated the request.
    public static function discovery($nodes)
    {
        $values = self::policies($nodes);
        return $nodes->map(function (Server $node) use ($values) {
            $p = self::policy($node, $values);
            return ['id'=>$node->id, 'name'=>$node->name, 'type'=>$node->type,
                'kernel_mode'=>$p['mode'], 'kernel_revision'=>$p['revision']];
        })->values();
    }

    public static function observe(int $machine, $reports): void
    {
        // No special trust in reported IDs. A snapshot is scoped to the authenticated
        // machine, then matched to current membership and the policy revision on read.
        $rows = [];
        if (is_array($reports) && count($reports) <= 4096) {
            foreach ($reports as $r) {
                if (!is_array($r)) continue;
                $id = $r['node_id'] ?? null;
                $state = $r['state'] ?? null;
                $kernel = $r['kernel'] ?? '';
                $mode = $r['mode'] ?? null;
                $revision = $r['revision'] ?? null;
                if (!is_int($id) || $id < 1 || isset($rows[$id]) ||
                    !is_string($revision) || !preg_match('/^[0-9a-f]{24}$/D', $revision) ||
                    !in_array($mode, self::MODES, true) ||
                    !in_array($state, ['running','starting','failed','incompatible'], true) ||
                    ($state === 'running' ? !in_array($kernel, ['singbox','xray'], true) : $kernel !== '') ||
                    ($state === 'running' && $mode !== 'auto' && $mode !== $kernel)) continue;
                $rows[$id] = compact('state', 'kernel', 'mode', 'revision');
            }
        }
        $ttl = max(90, min(900, 3 * (int)admin_setting('server_push_interval', 60)));
        Cache::put(self::cacheKey($machine), ['at'=>time(), 'rows'=>$rows], $ttl);
    }

    private static function describe(Server $node, array $values, ?array $sample, bool $active): array
    {
        $p = self::policy($node, $values);
        $r = $sample['rows'][$node->id] ?? null;
        $row = ['node_id'=>(int)$node->id, 'machine_id'=>(int)$node->machine_id,
            'state'=>!$active || !$node->enabled ? 'disabled' : 'unknown', 'kernel'=>null, 'reported_at'=>null] + $p;
        if ($row['state'] === 'disabled' || !$r) return $row;
        $row['reported_at'] = $sample['at'];
        if ($r['revision'] !== $p['revision'] || $r['mode'] !== $p['mode']) {
            $row['state'] = 'pending';
        } else {
            $row['state'] = $r['state'];
            $row['kernel'] = $r['state'] === 'running' ? $r['kernel'] : null;
        }
        return $row;
    }

    public function admin(Request $request)
    {
        NativeProductController::gate();
        abort_unless(Auth::guard('sanctum')->user()?->is_admin, 403);
        if ($request->isMethod('POST')) {
            $id = $request->input('node_id');
            $mode = $request->input('mode');
            $expected = $request->input('revision');
            abort_unless(count($request->all()) === 3 && is_int($id) && $id > 0 &&
                in_array($mode, self::MODES, true) && is_string($expected), 422);
            $result = DB::transaction(function () use ($id, $mode, $expected) {
                $node = Server::whereKey($id)->where('type', '!=', 'snell')
                    ->where('machine_id', '>', 0)->lockForUpdate()->firstOrFail();
                $values = self::policies(collect([$node]));
                $old = self::policy($node, $values);
                abort_unless($old['revision'] === $expected, 409, 'Node changed. Refresh first.');
                abort_unless(in_array($mode, $old['allowed'], true), 422, 'Incompatible kernel');
                if ($old['mode'] !== $mode) {
                    $key = self::PREFIX.$id;
                    $values[$key] = $mode.':'.bin2hex(random_bytes(8));
                    Setting::createOrUpdate($key, $values[$key]);
                }
                return self::policy($node, $values);
            });
        } else {
            $nodes = Server::where('type', '!=', 'snell')->where('machine_id', '>', 0)
                ->get(['id','machine_id','type','enabled','protocol_settings']);
            $values = self::policies($nodes);
            $ids = $nodes->pluck('machine_id')->unique()->values();
            $active = ServerMachine::whereIn('id', $ids)->pluck('is_active', 'id');
            $samples = $ids->isEmpty() ? [] : Cache::many($ids->map(fn($id) => self::cacheKey((int)$id))->all());
            $result = ['nodes'=>$nodes->map(function ($node) use ($samples, $values, $active) {
                $id = (int)$node->machine_id;
                return self::describe($node, $values, $samples[self::cacheKey($id)] ?? null, (bool)($active[$id] ?? false));
            })->values()];
        }
        return response()->json($result)->header('Cache-Control', 'no-store, private');
    }
}
