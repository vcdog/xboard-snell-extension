<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/** Durable evidence. Only an atomic isolated receipt acknowledges custody, never full charge. */
final class NativeReconciliation
{
    public static function assertIdentityLocked(int $scope,int $node,string $id,string $digest): ?object {
        $r=DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$id)->first();
        if($r&&((int)$r->node_id!==$node||!hash_equals((string)$r->digest,$digest)))
            throw new \DomainException('Reconciliation identity conflict');
        return $r;
    }
    public static function stageLocked(int $scope,int $node,string $id,array $rows,array $grants): void {
        NativeLedger::requireTransactional(['xse_native_scopes','xse_native_nodes','xse_native_receipts',
            'xse_native_billing_grants','xse_native_reconciliation']);
        if($scope<1||$node<1||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('Invalid conflict identity');
        if(!DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$node)->exists())
            throw new \DomainException('Wrong scope');
        $payload=NativeBilling::canonical($rows,$grants);$digest=hash('sha256',$payload);
        if(self::assertIdentityLocked($scope,$node,$id,$digest))return;
        if(DB::table('xse_native_receipts')->where('scope_id',$scope)->where('report_id',$id)->exists())
            throw new \DomainException('Report already recorded');
        // No unbound/arbitrary grant is accepted, even into the evidence queue.
        foreach(json_decode($payload,true,512,JSON_THROW_ON_ERROR) as $row){
            if(!DB::table('xse_native_billing_grants')->where('grant_id',$row['grant_id'])
                ->where('scope_id',$scope)->where('node_id',$node)->where('user_id',$row['user_id'])->exists())
                throw new \DomainException('Unknown reconciliation grant');
        }
        if(DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('state','pending')->count()>=2000)
            throw new \OverflowException('Reconciliation capacity exhausted');
        DB::table('xse_native_reconciliation')->insert(['scope_id'=>$scope,'node_id'=>$node,
            'report_id'=>$id,'digest'=>$digest,'payload'=>$payload,'reason'=>'period_or_rate_changed','created_at'=>time()]);
    }
    private static function validateIsolatedUsers(string $payload,array $ids): void {
        $users=array_column(json_decode($payload,true,512,JSON_THROW_ON_ERROR),'user_id');
        if(!$ids||!array_is_list($ids))throw new \DomainException('Invalid isolated users');
        $last=0;
        foreach($ids as $uid){
            if(!is_int($uid)||$uid<=$last||!in_array($uid,$users,true))throw new \DomainException('Invalid isolated user identity');
            $last=$uid;
        }
    }
    public static function setIsolatedUsersLocked(int $scope,int $node,string $id,string $digest,string $payload,array $ids): void {
        self::validateIsolatedUsers($payload,$ids);
        $r=self::assertIdentityLocked($scope,$node,$id,$digest);
        if(!$r||$r->state!=='pending'||$r->payload!==$payload||($r->isolated_user_ids??null)!==null)
            throw new \DomainException('Prior isolation outcome conflict');
        DB::table('xse_native_reconciliation')->where('id',$r->id)->update(['isolated_user_ids'=>json_encode($ids,JSON_THROW_ON_ERROR)]);
    }
    public static function isolatedUsersLocked(int $scope,int $node,string $id,string $digest,string $payload): array {
        $r=self::assertIdentityLocked($scope,$node,$id,$digest);
        if(!$r||$r->payload!==$payload||!is_string($r->isolated_user_ids??null))
            throw new \DomainException('Missing isolated report evidence');
        $ids=json_decode($r->isolated_user_ids,true,512,JSON_THROW_ON_ERROR);
        self::validateIsolatedUsers($payload,$ids);
        return $ids;
    }
    public static function markSettledLocked(int $scope,string $id): void {
        DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$id)
            ->where('state','pending')->update(['state'=>'settled','settled_at'=>time()]);
    }
    public static function detail(int $scope,string $id): array {
        $r=DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$id)->first();
        if(!$r||!hash_equals((string)$r->digest,hash('sha256',(string)$r->payload)))throw new \DomainException('Conflict missing or corrupt');
        $rows=json_decode($r->payload,true,512,JSON_THROW_ON_ERROR);
        $ids=isset($r->isolated_user_ids)?self::isolatedUsersLocked($scope,(int)$r->node_id,$id,$r->digest,$r->payload):null;
        $policies=[];
        if($ids!==null){
            $wanted=array_filter($rows,fn($row)=>in_array($row['user_id'],$ids,true));
            foreach(array_chunk(array_column($wanted,'grant_id'),200) as $chunk){
                foreach(DB::table('xse_native_billing_grants')->where('scope_id',$scope)->where('node_id',$r->node_id)
                    ->whereIn('grant_id',$chunk)->get(['grant_id','user_id','rate_units','settlement_policy_hash']) as $g)
                    $policies[$g->grant_id]=['user_id'=>(int)$g->user_id,'base_rate_units'=>(int)$g->rate_units,'policy_hash'=>$g->settlement_policy_hash];
            }
            foreach($wanted as $row)if(($policies[$row['grant_id']]['user_id']??null)!==$row['user_id'])
                throw new \DomainException('Historical grant policy missing');
        }
        return ['scope_id'=>(int)$r->scope_id,'node_id'=>(int)$r->node_id,'report_id'=>$r->report_id,
            'digest'=>$r->digest,'reason'=>$r->reason,'state'=>$r->state,'created_at'=>(int)$r->created_at,
            'settled_at'=>(int)$r->settled_at,'decisions'=>$ids!==null?NativeHistoricalReview::decisions($scope,$id):[],'isolated_users'=>$ids,'rows'=>$rows,'review_policies'=>$policies];
    }
}
