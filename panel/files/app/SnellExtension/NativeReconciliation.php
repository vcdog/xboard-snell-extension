<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/** Evidence only. A staged conflict is NEVER an accepted billing ACK. */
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
        if(DB::table('xse_native_reconciliation')->where('scope_id',$scope)->count()>=2000)
            throw new \OverflowException('Reconciliation capacity exhausted');
        DB::table('xse_native_reconciliation')->insert(['scope_id'=>$scope,'node_id'=>$node,
            'report_id'=>$id,'digest'=>$digest,'payload'=>$payload,'reason'=>'period_or_rate_changed','created_at'=>time()]);
    }
    public static function markSettledLocked(int $scope,string $id): void {
        DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$id)
            ->where('state','pending')->update(['state'=>'settled','settled_at'=>time()]);
    }
    public static function detail(int $scope,string $id): array {
        $r=DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$id)->first();
        if(!$r||!hash_equals((string)$r->digest,hash('sha256',(string)$r->payload)))throw new \DomainException('Conflict missing or corrupt');
        return ['scope_id'=>(int)$r->scope_id,'node_id'=>(int)$r->node_id,'report_id'=>$r->report_id,
            'digest'=>$r->digest,'reason'=>$r->reason,'state'=>$r->state,'created_at'=>(int)$r->created_at,
            'settled_at'=>(int)$r->settled_at,'rows'=>json_decode($r->payload,true,512,JSON_THROW_ON_ERROR)];
    }
}
