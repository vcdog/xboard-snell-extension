<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\Cache;

/** Ephemeral, scope- and revision-bound, diagnostic observations only. */
final class NativeRuntimeTelemetry
{
    private const TTL=45;
    private static function key(int $scope,int $node,int $revision): string
    {
        return 'xse:runtime:v1:'.$scope.':'.$node.':'.$revision;
    }
    public static function record(int $scope,int $node,int $revision,int $users,int $connections): int
    {
        $now=time();
        Cache::put(self::key($scope,$node,$revision),['online_users'=>$users,'connections'=>$connections,'observed_at'=>$now],self::TTL);
        return $now;
    }
    public static function read(int $scope,int $node,int $revision,bool $admission): ?array
    {
        if(!$admission)return null;
        try{$v=Cache::get(self::key($scope,$node,$revision));}catch(\Throwable $e){return null;}
        if(!is_array($v)||!is_int($v['observed_at']??null)||!is_int($v['online_users']??null)||!is_int($v['connections']??null))return null;
        $age=time()-$v['observed_at'];
        if($age<0||$age>=self::TTL||$v['online_users']<0||$v['online_users']>2000||
           $v['connections']<$v['online_users']||$v['connections']>1000000)return null;
        return $v;
    }
}
