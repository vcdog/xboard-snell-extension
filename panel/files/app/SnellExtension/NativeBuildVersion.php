<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\Cache;

/** Authenticated observations only. Never selects binaries or grants admission. */
final class NativeBuildVersion
{
    public static function valid(mixed $v): bool {
        return is_array($v)&&count($v)===3&&is_string($v['tag']??null)&&is_string($v['node']??null)&&is_string($v['core']??null)&&
            preg_match('/^m6\.9-uat-r5-[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D',$v['tag'])===1&&
            preg_match('/^[a-f0-9]{40}$/D',$v['node'])===1&&preg_match('/^[a-f0-9]{40}$/D',$v['core'])===1;
    }
    public static function approved(): array {
        return ['tag'=>(string)config('snell-extension.candidate_release_tag',''),
            'node'=>(string)config('snell-extension.candidate_node_revision',''),
            'core'=>(string)config('snell-extension.candidate_core_revision','')];
    }
    public static function observe(int $scope,mixed $v): void {
        try {
            if(!self::valid($v)){Cache::forget("xse:build:$scope");return;}
            Cache::put("xse:build:$scope",['build'=>$v,'observed_at'=>time()],75);
        }catch(\Throwable $e){}
    }
    public static function compare(array $approved,?array $actual): array {
        if(!self::valid($approved))return ['status'=>'unconfigured','fields'=>[]];
        if(!self::valid($actual))return ['status'=>'unknown','fields'=>[]];
        $fields=[];
        foreach(['tag','node','core'] as $key)if($approved[$key]!==$actual[$key])$fields[]=$key;
        return ['status'=>$fields?'different':'match','fields'=>$fields];
    }
    public static function view(?int $scope): array {
        $approved=self::approved();$sample=null;
        try{if($scope)$sample=Cache::get("xse:build:$scope");}catch(\Throwable $e){}
        $at=is_array($sample)?($sample['observed_at']??0):0;
        $fresh=is_int($at)&&$at>time()-75&&$at<=time();
        $actual=$fresh&&self::valid($sample['build']??null)?$sample['build']:null;
        return ['approved'=>$approved,'actual'=>$actual,'observed_at'=>$actual?$at:null,
            'comparison'=>self::compare($approved,$actual),'source'=>'authenticated_machine_report'];
    }
}
