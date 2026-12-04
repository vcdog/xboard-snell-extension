<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Independent supervisor observation; never overwrites native host history. */
final class NativeMachineRuntime
{
    private static function key(object $scope): string {
        return 'xse:machine-runtime:v1:'.(int)$scope->id.':'.(int)$scope->runtime_generation;
    }
    public static function validate(array $m): array {
        $keys=['cpu_basis_points','mem_used','mem_total','disk_used','disk_total',
            'component_cpu_basis_points','component_rss_bytes','child_processes'];
        abort_unless(count($m)===count($keys)&&!array_diff($keys,array_keys($m)),422,'Invalid Machine runtime fields');
        foreach(['cpu_basis_points','component_cpu_basis_points'] as $k)
            abort_unless($m[$k]===null||(is_int($m[$k])&&$m[$k]>=0&&$m[$k]<=10000),422,'Invalid CPU sample');
        foreach(['mem_used','mem_total','disk_used','disk_total','child_processes'] as $k)
            abort_unless(is_int($m[$k])&&$m[$k]>=0,422,'Invalid Machine runtime sample');
        abort_unless($m['component_rss_bytes']===null||(is_int($m['component_rss_bytes'])&&$m['component_rss_bytes']>=0),422,'Invalid process RSS');
        abort_unless($m['mem_total']>0&&$m['mem_used']<=$m['mem_total']&&$m['disk_total']>0&&
            $m['disk_used']<=$m['disk_total']&&$m['child_processes']<=NativeProductMachine::MAX_NODES,422,'Inconsistent Machine runtime sample');
        return array_intersect_key($m,array_flip($keys));
    }
    public static function validateNative(?array $v): ?array {
        if($v===null)return null;
        abort_unless(count($v)===3&&array_key_exists('cpu_basis_points',$v)&&
            ($v['cpu_basis_points']===null||(is_int($v['cpu_basis_points'])&&$v['cpu_basis_points']>=0&&$v['cpu_basis_points']<=10000))&&
            is_int($v['rss_bytes']??null)&&$v['rss_bytes']>=0&&is_int($v['processes']??null)&&$v['processes']>=0&&$v['processes']<=64&&
            ($v['processes']!==0||($v['rss_bytes']===0&&$v['cpu_basis_points']===null)),422,'Invalid native service census');
        return ['cpu_basis_points'=>$v['cpu_basis_points'],'rss_bytes'=>$v['rss_bytes'],'processes'=>$v['processes']];
    }
    public static function record(object $scope,array $m,?array $native=null): array {
        $interval=NativeRuntimeTelemetry::interval();$ttl=NativeRuntimeTelemetry::ttl($interval);$now=time();
        $sample=$m+['observed_at'=>$now,'report_interval'=>$interval,'cache_ttl'=>$ttl,'native_component'=>self::validateNative($native)];
        abort_unless(Cache::put(self::key($scope),$sample,$ttl),503,'Machine runtime cache unavailable');
        // A savepoint isolates a failed history write from the current
        // diagnostic response. Neither path changes admission or accounting.
        try{DB::transaction(fn()=>NativeMachineHistory::record($scope,$m,$now,$interval,$native),1);}
        catch(\Throwable $e){
            // Do not log SQL bindings or credentials. Report only bounded
            // failure state in the current diagnostic sample.
            $sample['history_available']=false;
            try{Cache::put(self::key($scope),$sample,$ttl);}catch(\Throwable $ignored){}
        }
        return ['scope_id'=>(int)$scope->id,'machine_id'=>(int)$scope->native_machine_id,
            'observed_at'=>$now,'report_interval'=>$interval,'cache_ttl'=>$ttl];
    }
    public static function read(?object $s): ?array {
        if(!$s||!$s->enabled)return null;
        try{
            $v=Cache::get(self::key($s));
            if(!is_array($v)||!is_int($v['observed_at']??null)||!is_int($v['report_interval']??null)||
                $v['report_interval']<10||$v['report_interval']>600||($v['cache_ttl']??null)!==NativeRuntimeTelemetry::ttl($v['report_interval'])||
                time()<$v['observed_at']||time()-$v['observed_at']>=$v['cache_ttl'])return null;
            self::validate(array_diff_key($v,array_flip(['observed_at','report_interval','cache_ttl','history_available','native_component'])));
            self::validateNative($v['native_component']??null);
            return $v;
        }catch(\Throwable $e){return null;}
    }
}
