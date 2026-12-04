<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * A durable, rolling 24h minute ring per Scope. At most 1440 rows even
 * during frequent reporting. Latest observation of a minute wins.
 * Generation is historical metadata, never a current heartbeat or grant.
 */
final class NativeMachineHistory
{
    public const SLOTS=1440;
    public static function record(object $s,array $sample,int $at,int $interval,?array $native=null): void
    {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Machine history requires scope transaction');
        if($at<=0||$interval<10||$interval>600)throw new \DomainException('Invalid history time');
        $key=['scope_id'=>(int)$s->id,'minute_slot'=>intdiv($at,60)%self::SLOTS];
        $prior=DB::table('xse_machine_load_history')->where($key)->first(['recorded_at']);
        // A backward wall-clock jump cannot replace a newer observation.
        if($prior&&(int)$prior->recorded_at>$at)return;
        $n=NativeMachineRuntime::validateNative($native);
        $values=NativeMachineRuntime::validate($sample)+['runtime_generation'=>(int)$s->runtime_generation,
            'recorded_at'=>$at,'report_interval'=>$interval,'native_cpu_basis_points'=>$n['cpu_basis_points']??null,
            'native_rss_bytes'=>$n['rss_bytes']??null,'native_processes'=>$n['processes']??null];
        DB::table('xse_machine_load_history')->updateOrInsert($key,$values);
    }
    public static function read(int $scope,int $hours,int $now): array
    {
        if($scope<1||!in_array($hours,[1,6,12,24],true)||$now<=0)throw new \DomainException('Invalid history range');
        $rows=DB::table('xse_machine_load_history')->where('scope_id',$scope)
            ->where('recorded_at','>',$now-$hours*3600)->where('recorded_at','<=',$now)
            ->orderBy('recorded_at')->limit(self::SLOTS)->get();
        return $rows->map(function($r){
            $v=(array)$r;unset($v['scope_id'],$v['minute_slot']);
            return array_map(fn($x)=>$x===null?null:(int)$x,$v);
        })->all();
    }
}
