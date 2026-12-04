<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\ServerService;
use App\Utils\CacheKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Observations only: never extend a grant, debit traffic or renew a Scope. */
final class NativeRuntimeTelemetry
{
    private const LEGACY_TTL=45;
    public static function interval(): int
    {
        // Inherit the native panel setting; bound diagnostic I/O.
        $v=(int)admin_setting('server_push_interval',60);
        return $v<=0?60:max(10,min(600,$v));
    }
    public static function ttl(int $interval): int
    {
        return max(300,$interval*3);
    }
    private static function key(int $scope,int $node,int $revision,int $generation): string
    {
        return 'xse:runtime:v2:'.$scope.':'.$node.':'.$revision.':'.$generation;
    }
    public static function forgetNative(int $node): void
    {
        // Native cache is merely a compatibility mirror. A cache outage
        // must never prevent administrative admission revocation.
        try{
            Cache::forget(CacheKey::get('SERVER_SNELL_METRICS',$node));
            Cache::forget(CacheKey::get('SERVER_SNELL_LAST_CHECK_AT',$node));
        }catch(\Throwable $e){}
    }
    /** Scope lock held: fence old observations even when cache is down. */
    public static function advanceScope(int $scope): void
    {
        DB::table('xse_native_scopes')->where('id',$scope)->increment('runtime_generation');
        $nodes=DB::table('xse_native_nodes')->where('scope_id',$scope)->where('product_managed',true)
            ->where('product_retired_at',0)->pluck('node_id');
        foreach($nodes as $id)self::forgetNative((int)$id);
    }
    public static function record(object $scope,Server $node,int $revision,int $users,int $connections,?array $metrics): array
    {
        $now=time();$interval=self::interval();
        $ttl=$metrics===null?self::LEGACY_TTL:self::ttl($interval);
        $v=['online_users'=>$users,'connections'=>$connections,'observed_at'=>$now,'metrics'=>$metrics,
            'report_interval'=>$metrics===null?15:$interval,'cache_ttl'=>$ttl];
        // Write the canonical native Metrics cache only for a complete v2
        // observation. No call to processTraffic or processAlive here.
        // DeviceState continues through the separate grant-checked adapter.
        if($metrics!==null){
            ServerService::updateMetrics($node,$metrics);
            ServerService::touchNode($node);
        }
        abort_unless(Cache::put(self::key((int)$scope->id,(int)$node->id,$revision,(int)$scope->runtime_generation),$v,$ttl),
            503,'Runtime cache unavailable');
        return $v;
    }
    public static function read(int $scope,int $node,int $revision,int $generation,bool $admission): ?array
    {
        if(!$admission)return null;
        try{$v=Cache::get(self::key($scope,$node,$revision,$generation));}catch(\Throwable $e){return null;}
        if(!is_array($v)||!is_int($v['observed_at']??null)||!is_int($v['online_users']??null)||
           !is_int($v['connections']??null)||!is_int($v['cache_ttl']??null)||!is_int($v['report_interval']??null))return null;
        $age=time()-$v['observed_at'];$m=$v['metrics']??null;
        $expected=$m===null?self::LEGACY_TTL:self::ttl($v['report_interval']);
        if($v['cache_ttl']!==$expected||$expected>1800||$age<0||$age>=$expected||$v['online_users']<0||$v['online_users']>2000||
           $v['connections']<$v['online_users']||$v['connections']>1000000)return null;
        if($m!==null&&(!is_array($m)||!is_int($m['active_users']??null)||!is_int($m['active_connections']??null)||
           !is_int($m['total_users']??null)||!is_bool($m['kernel_status']??null)||$v['report_interval']<10||$v['report_interval']>600||
           $m['active_users']<0||$m['active_users']>$v['online_users']||$m['active_connections']!==$v['connections']||
           $m['total_users']<0||$m['total_users']>2000||(!$m['kernel_status']&&($m['total_users']!==0||$v['connections']!==0))))return null;
        return $v;
    }
}
