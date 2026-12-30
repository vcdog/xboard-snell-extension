<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Caller holds the authenticated Scope lock for every transition.
 * The durable confirmed override survives a missed reply or a Machine restart.
 * Empty override means keep the operator's original configuration. */
final class NativeMachineTLS
{
    private const TABLE='xse_machine_tls_jobs';
    private const LIVE=['probing','applying'];
    private static function key(int $scope,int $machine): string {
        return "xse:managed-tls:v1:$scope:$machine";
    }
    private static function latest(int $scope,int $machine): ?object {
        return DB::table(self::TABLE)->where('scope_id',$scope)->where('machine_id',$machine)->orderByDesc('id')->first();
    }
    private static function capability(int $scope,int $machine): array {
        return Cache::get(self::key($scope,$machine),[]);
    }
    public static function view(int $scope,int $machine): ?array {
        try{
            $cap=self::capability($scope,$machine);
            if(!$cap||!NativeShadowTLS::networkEnabled()||!Schema::hasTable(self::TABLE))return null;
            $j=self::latest($scope,$machine);
            return ['allowed'=>$cap['allowed'],'revision'=>(int)($j->id??0),'state'=>$j->state??'idle',
                'sni'=>$j->sni??null,'action'=>$j->action??null,'reason'=>$j->reason??'',
                'probe_ms'=>$j->probe_ms??null,'deadline'=>$j->deadline??null,'confirmed'=>$j->confirmed??''];
        }catch(\Throwable $e){return null;}
    }
    private static function inUse(int $scope): bool {
        return DB::table('xse_shadowtls_transport as t')->join('xse_native_nodes as b','b.node_id','=','t.node_id')
            ->where('b.scope_id',$scope)->where('t.enabled',true)->where('b.product_retired_at',0)->exists();
    }
    public static function queue(object $scope,int $operator,int $expected,string $action,string $sni): int {
        $id=(int)$scope->id;$machine=(int)$scope->native_machine_id;
        abort_unless(DB::transactionLevel()>0&&$operator>0&&$scope->enabled&&NativeProductMachine::active($scope)
            &&NativeShadowTLS::networkEnabled()&&Schema::hasTable(self::TABLE),409,'Machine unavailable');
        NativeMaintenance::assertMutable($id);
        $cap=self::capability($id,$machine);
        $old=self::latest($id,$machine);
        abort_unless($cap&&$expected===(int)($old->id??0)&&!in_array($old->state??'',self::LIVE,true),409,'Refresh Machine TLS state');
        abort_unless(in_array($action,['probe','apply','restore'],true),422);
        if($action==='restore'){
            abort_unless(($old->confirmed??'')!==''&&$sni==='',409,'No override to restore');
        }else abort_unless(in_array($sni,$cap['allowed'],true),409,'Not approved by Machine');
        if($action!=='probe')abort_if(self::inUse($id),409,'Existing ShadowTLS nodes require maintenance');
        $now=time();
        return (int)DB::table(self::TABLE)->insertGetId(['scope_id'=>$id,'machine_id'=>$machine,'operator_id'=>$operator,
            'action'=>$action,'sni'=>$sni,'confirmed'=>$old->confirmed??'','state'=>$action==='restore'?'applying':'probing',
            'created_at'=>$now,'deadline'=>$now+180]);
    }
    public static function assertStable(int $scope,int $machine): void {
        if(!Schema::hasTable(self::TABLE))return;
        $job=self::latest($scope,$machine);
        abort_if($job&&$job->action!=='probe'&&in_array($job->state,self::LIVE,true),409,'Machine TLS update in progress');
    }
    // Never accept arbitrary targets or error strings from a runtime report.
    public static function exchange(object $scope,?array $actual,mixed $v): ?array {
        $id=(int)$scope->id;$machine=(int)$scope->native_machine_id;
        $key=self::key($id,$machine);
        if(!is_array($v)||!is_array($v['allowed']??null)||!array_is_list($v['allowed'])||
            !$v['allowed']||count($v['allowed'])>16||($actual!==null&&$actual['handshake_port']!==443)){
            Cache::forget($key);return null;
        }
        foreach($v['allowed'] as $name)if(!is_string($name)||!NativeShadowTLS::validSNI($name))return null;
        if(!Schema::hasTable(self::TABLE))return null;
        Cache::put($key,['allowed'=>$v['allowed']],180);
        $j=self::latest($id,$machine);
        if(!$j)return null;
        $rev=(int)$j->id;$now=time();
        $matches=($v['revision']??null)===$rev&&array_key_exists('sni',$v)&&($v['sni']??'')===$j->sni;
        $status=$matches?($v['status']??''):'';
        $change=[];
        if(in_array($j->state,self::LIVE,true)){
            if($now>=(int)$j->deadline || !$scope->machine_admission_enabled || NativeMaintenance::pending($id) ||
                ($j->action!=='restore'&&!in_array($j->sni,$v['allowed'],true)) ||
                ($j->action!=='probe'&&self::inUse($id))){
                $change=['state'=>'failed','reason'=>$now>=(int)$j->deadline?'timeout':'conflict'];
            }elseif($j->state==='probing'){
                if($status==='ok'&&is_int($v['ms']??null)&&$v['ms']>=0&&$v['ms']<=10000)
                    $change=['state'=>$j->action==='probe'?'verified':'applying','probe_ms'=>$v['ms']];
                elseif(in_array($status,['dns','certificate','timeout','tls','policy'],true))
                    $change=['state'=>'failed','reason'=>$status];
            }elseif(($j->action==='restore'&&$status==='synced'&&array_key_exists('base',$v)&&($actual['sni']??'')===($v['base']??''))||
                ($j->action==='apply'&&$status==='applied'&&($actual['sni']??null)===$j->sni)){
                $change=['state'=>'confirmed','confirmed'=>$j->sni];
            }
        }
        if($change){
            DB::table(self::TABLE)->where('id',$rev)->update($change);
            $j=(object)array_replace((array)$j,$change);
        }
        // A Machine may reboot during a read-only probe. Restore the last
        // confirmed backend before probing so existing listeners can return.
        if($j->action==='probe'&&$j->state==='probing'&&$j->confirmed!==''&&
            ($v['revision']??null)===0&&($actual['sni']??'')!==$j->confirmed){
            $prior=DB::table(self::TABLE)->where('scope_id',$id)->where('machine_id',$machine)
                ->where('state','confirmed')->where('id','<',$rev)->max('id');
            if($prior)return ['revision'=>(int)$prior,'action'=>'sync','sni'=>$j->confirmed,'deadline'=>0];
        }
        $directive=['revision'=>$rev,'deadline'=>(int)$j->deadline];
        if($j->state==='probing')return $directive+['action'=>'probe','sni'=>$j->sni];
        if($j->state==='applying')return $directive+['action'=>$j->action==='restore'?'sync':'commit','sni'=>$j->sni];
        return $directive+['action'=>'sync','sni'=>$j->confirmed];
    }
}
