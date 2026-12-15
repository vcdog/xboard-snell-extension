<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\Cache;

/** Diagnostic only. Never renew a Scope, authorize a node, or derive connectivity from telemetry. */
final class NativeWatchPresence
{
    // The single loopback worker emits a heartbeat at least every five seconds.
    private const FRESH_SECONDS=15;
    private static function key(int $scope,int $node,int $generation,int $revision): string
    {
        return "xse:watch:v1:$scope:$node:$generation:$revision";
    }

    public static function record(array $state,int $activity,bool $connected): void
    {
        try{
            $key=self::key($state['scope_id'],$state['node_id'],$state['runtime_generation'],$state['runtime_revision']);
            Cache::put($key,['at'=>$activity,'connected'=>$connected],86400);
        }catch(\Throwable $e){
            // Cache outages must not interrupt a live control connection.
        }
    }

    public static function summary(?object $scope,bool $admitted,array $nodes): array
    {
        $enabled=NativeWatchSettings::enabled();
        $keys=[];
        if($admitted&&$scope){
            foreach($nodes as $node){
                if($node['activated'])$keys[]=self::key((int)$scope->id,$node['id'],(int)$scope->runtime_generation,$node['revision']);
            }
        }
        $connected=0;$last=null;$now=time();
        if($enabled&&$keys){
            try{
                foreach(Cache::many($keys) as $sample){
                    $at=$sample['at']??null;
                    if(!is_int($at)||$at<=0||$at>$now)continue;
                    $last=max($last??0,$at);
                    if(($sample['connected']??false)===true&&$now-$at<self::FRESH_SECONDS)$connected++;
                }
            }catch(\Throwable $e){$connected=null;$last=null;}
        }
        return ['watch_enabled'=>$enabled,'connected_nodes'=>$connected,'eligible_nodes'=>count($keys),
            'last_watch_at'=>$last,'https_last_seen_at'=>(int)($scope->last_seen??0)?:null,
            'refresh_seconds'=>15,'report_seconds'=>NativeRuntimeTelemetry::interval()];
    }
}
