<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * Read-only recovery evidence for an offline or crashed quota instance.
 * Outstanding reservation is a conservative bound, NOT observed traffic.
 * Never infer a process is dead from a stale timestamp; never release or
 * charge uncertain bytes from this endpoint.
 */
final class NativeQuotaRecovery
{
    public static function inspect(int $scope,int $node,string $instance,?int $uid=null,?string $after=null,int $limit=100): array {
        if($scope<1||$node<1||!preg_match('/^[a-f0-9]{32}$/D',$instance)||
            ($uid!==null&&$uid<1)||($after!==null&&!preg_match('/^[a-f0-9]{64}$/D',$after))||$limit<1||$limit>200)
            throw new \InvalidArgumentException('Invalid recovery lookup');
        return DB::transaction(function()use($scope,$node,$instance,$uid,$after,$limit){
            if(!DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$node)->exists())
                throw new \DomainException('Recovery scope/node mismatch');
            $history=DB::table('xse_native_quota_handoffs')->where('scope_id',$scope)->where('node_id',$node);
            $fields=['from_instance','to_instance','digest','created_at'];
            $in=(clone $history)->where('to_instance',$instance)->first($fields);
            $out=(clone $history)->where('from_instance',$instance)->first($fields);
            $query=DB::table('xse_native_quota_reservations')->where('scope_id',$scope)->where('node_id',$node)
                ->where('instance_id',$instance)->whereNull('closed_at');
            if($uid!==null)$query->where('user_id',$uid);
            if($after!==null)$query->where('grant_id','>',$after);
            $rows=$query->orderBy('grant_id')->limit($limit+1)->get();
            $more=$rows->count()>$limit;
            $rows=$rows->take($limit);
            $ids=$rows->pluck('grant_id')->all();
            $targets=DB::table('xse_native_reset_targets as t')->join('xse_native_reset_barriers as b','b.request_id','=','t.request_id')
                ->where('t.scope_id',$scope)->where('t.node_id',$node)->whereIn('t.grant_id',$ids)->where('b.state','pending')
                ->get(['t.grant_id','t.request_id','t.revision','t.acked_at','t.conflicted'])->groupBy('grant_id');
            $items=[];
            foreach($rows as $r){
                $raw=(int)$r->raw_limit-(int)$r->raw_used;$weighted=(int)$r->weighted_limit-(int)$r->weighted_used;
                if($raw<0||$weighted<0||(int)$r->raw_used<0||(int)$r->weighted_used<0)
                    throw new \DomainException('Invalid recovery balance');
                $pending=$targets->get($r->grant_id,collect());
                if($pending->count()>1)throw new \DomainException('Multiple pending reset targets require inspection');
                $t=$pending->first();
                $items[]=['grant_id'=>$r->grant_id,'user_id'=>(int)$r->user_id,'user_generation'=>(int)$r->user_generation,
                    'raw_limit'=>(int)$r->raw_limit,'raw_settled'=>(int)$r->raw_used,'raw_outstanding'=>$raw,
                    'weighted_limit'=>(int)$r->weighted_limit,'weighted_settled'=>(int)$r->weighted_used,'weighted_outstanding'=>$weighted,
                    'conflicted_at'=>$r->conflicted_at===null?null:(int)$r->conflicted_at,
                    'last_ledger_update'=>(int)$r->updated_at,
                    'pending_reset'=>$t?['request_id'=>$t->request_id,'revision'=>(int)$t->revision,'acked'=>$t->acked_at!==null,'conflicted'=>(bool)$t->conflicted]:null];
            }
            return ['scope_id'=>$scope,'node_id'=>$node,'instance_id'=>$instance,'retired'=>$out!==null,
                'handoff_in'=>$in,'handoff_out'=>$out,'read_only'=>true,'auto_release'=>false,
                'outstanding_is_observed_usage'=>false,'items'=>$items,'next_after'=>$more?$rows->last()->grant_id:null];
        },3);
    }
}
