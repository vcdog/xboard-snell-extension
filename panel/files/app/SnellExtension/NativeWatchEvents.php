<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\NodeSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Native event producers still own user and group changes. Snell preview
 * nodes use the existing node:push channel, but send only a wake hint.
 * Never impersonate a native NodeRegistry entry or distribute user lists.
 */
final class NativeWatchEvents
{
    public static function enabled(): bool {
        return NativeWatchState::enabled()&&filter_var(config('snell-extension.native_watch_events',false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function accepts(string $event): bool {
        return in_array($event,['sync.users','sync.user.delta','sync.config'],true);
    }
    public static function routeId(int $node,string $event): bool {
        if(!self::enabled())return false;
        $server=Server::find($node);
        return $server!==null&&self::route($server,$event);
    }
    public static function route(Server $server,string $event): bool {
        if($server->type!=='snell')return false;
        if(!self::enabled()||!self::accepts($event)||$server->show||$server->enabled||$server->machine_id||$server->parent_id||
            ($server->protocol_settings['backend']??'')!=='native_preview')return true;
        try{
            $exists=DB::table('xse_native_nodes as n')->join('xse_native_scopes as s','s.id','=','n.scope_id')
                ->where('n.node_id',$server->id)->where('n.enabled',true)->where('n.billing_enabled',true)
                ->where('s.enabled',true)->exists();
            if($exists)NodeSyncService::push((int)$server->id,$event,[]);
        }catch(\Throwable $e){
            // Optional advisory path must never fail the native order or
            // user-sync job. Periodic authoritative reads repair misses.
            Log::warning('[SnellWatch] Native event hint unavailable',['node_id'=>(int)$server->id]);
        }
        return true;
    }
}
