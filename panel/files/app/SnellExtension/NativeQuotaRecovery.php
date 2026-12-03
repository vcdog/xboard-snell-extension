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
    private const MAX_USER_RESERVATIONS=10000;

    private static function number(mixed $v): int {
        if(is_int($v)&&$v>=0)return $v;
        if(is_string($v)&&preg_match('/^(0|[1-9][0-9]*)$/D',$v)&&
            strlen($v)<=strlen((string)PHP_INT_MAX)&&(string)(int)$v===$v)return (int)$v;
        throw new \DomainException('Invalid or overflowing recovery integer');
    }

    private static function add(int $a,int $b): int {
        if($a<0||$b<0||$a>PHP_INT_MAX-$b)throw new \DomainException('Recovery balance overflow');
        return $a+$b;
    }

    private static function balance(object $r): array {
        $raw=self::number($r->raw_limit);$rawUsed=self::number($r->raw_used);
        $weighted=self::number($r->weighted_limit);$weightedUsed=self::number($r->weighted_used);
        if($rawUsed>$raw||$weightedUsed>$weighted)throw new \DomainException('Invalid recovery balance');
        return ['raw_limit'=>$raw,'raw_settled'=>$rawUsed,'raw_outstanding'=>$raw-$rawUsed,
            'weighted_limit'=>$weighted,'weighted_settled'=>$weightedUsed,'weighted_outstanding'=>$weighted-$weightedUsed];
    }

    /** All scopes and unresolved generations count against the SAME native
     * user budget. Caller holds that user's row lock; no data is changed.
     * Never return a partial aggregate as an available allowance. */
    private static function userBudget(int $uid,?object $user): array {
        $rows=DB::table('xse_native_quota_reservations')->where('user_id',$uid)->whereNull('closed_at')
            ->orderBy('grant_id')->limit(self::MAX_USER_RESERVATIONS+1)->get();
        if($rows->count()>self::MAX_USER_RESERVATIONS)throw new \DomainException('Recovery user scan capacity exceeded');
        $fence=DB::table('xse_native_period_fences')->where('kind','user')->where('entity_id',$uid)->first();
        $generation=$fence?self::number($fence->generation):null;
        if($generation===0||$generation===PHP_INT_MAX)throw new \DomainException('Invalid recovery generation');
        $outstanding=0;$prior=0;$conflicts=0;
        foreach($rows as $r){
            $balance=self::balance($r);
            $outstanding=self::add($outstanding,$balance['weighted_outstanding']);
            if($generation===null||self::number($r->user_generation)!==$generation)
                $prior=self::add($prior,$balance['weighted_outstanding']);
            if($r->conflicted_at!==null)$conflicts++;
        }
        $spent=$user?self::add(self::number($user->u),self::number($user->d)):null;
        $quota=$user?self::number($user->transfer_enable):null;
        $within=$user!==null&&$spent<=$quota&&$outstanding<=$quota-$spent;
        return ['user_id'=>$uid,'current_generation'=>$generation,'native_user_present'=>$user!==null,
            'native_spent'=>$spent,'native_quota'=>$quota,'open_reservations'=>$rows->count(),
            'weighted_outstanding_all_scopes'=>$outstanding,'weighted_outstanding_other_generations'=>$prior,
            'conflicted_reservations'=>$conflicts,
            'budget_status'=>$user===null?'native_user_missing':($within?'within_quota':'overcommitted'),
            'unallocated_weighted_bound'=>$within?$quota-$spent-$outstanding:null,
            'allocation_authorized'=>false,'recovery_release_authorized'=>false];
    }

    public static function inspect(int $scope,int $node,string $instance,?int $uid=null,?string $after=null,int $limit=100): array {
        if($scope<1||$node<1||!preg_match('/^[a-f0-9]{32}$/D',$instance)||
            ($uid!==null&&$uid<1)||($after!==null&&!preg_match('/^[a-f0-9]{64}$/D',$after))||$limit<1||$limit>200)
            throw new \InvalidArgumentException('Invalid recovery lookup');
        return DB::transaction(function()use($scope,$node,$instance,$uid,$after,$limit){
            NativeLedger::requireTransactional(['v2_user','xse_native_scopes','xse_native_nodes',
                'xse_native_quota_reservations','xse_native_quota_handoffs','xse_native_period_fences',
                'xse_native_billing_grants','xse_native_reset_targets','xse_native_reset_barriers']);
            // Same scope -> user ordering as issuance/settlement/handoff.
            if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first()||
                !DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$node)->exists())
                throw new \DomainException('Recovery scope/node mismatch');
            $user=$uid===null?null:DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first(['id','u','d','transfer_enable']);
            // Explicit user filter is required for the bounded cross-scope
            // aggregate, not the size of this page or its continuation cursor.
            $budget=$uid===null?null:self::userBudget($uid,$user);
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
            $grants=DB::table('xse_native_billing_grants')->whereIn('grant_id',$ids)->get()->keyBy('grant_id');
            $targets=DB::table('xse_native_reset_targets as t')->join('xse_native_reset_barriers as b','b.request_id','=','t.request_id')
                ->where('t.scope_id',$scope)->where('t.node_id',$node)->whereIn('t.grant_id',$ids)->where('b.state','pending')
                ->get(['t.grant_id','t.request_id','t.revision','t.acked_at','t.conflicted',
                    'b.user_id as barrier_user_id','b.user_generation as barrier_generation'])->groupBy('grant_id');
            $items=[];
            foreach($rows as $r){
                $g=$grants->get($r->grant_id);
                if(!$g)throw new \DomainException('Recovery reservation grant missing');
                foreach(['user_id','user_generation','scope_id','node_id','rate_units'] as $field){
                    if(self::number($r->$field)!==self::number($g->$field))
                        throw new \DomainException('Recovery reservation grant identity mismatch');
                }
                $balance=self::balance($r);
                $pending=$targets->get($r->grant_id,collect());
                if($pending->count()>1)throw new \DomainException('Multiple pending reset targets require inspection');
                $t=$pending->first();
                if($t&&(self::number($t->barrier_user_id)!==self::number($r->user_id)||
                    self::number($t->barrier_generation)!==self::number($r->user_generation)))
                    throw new \DomainException('Recovery reset target identity mismatch');
                $items[]=['grant_id'=>$r->grant_id,'user_id'=>self::number($r->user_id),'user_generation'=>self::number($r->user_generation),
                    'rate_units'=>self::number($r->rate_units),
                    'conflicted_at'=>$r->conflicted_at===null?null:self::number($r->conflicted_at),
                    'last_ledger_update'=>self::number($r->updated_at),
                    'pending_reset'=>$t?['request_id'=>$t->request_id,'revision'=>self::number($t->revision),'acked'=>$t->acked_at!==null,
                        'conflicted'=>(bool)$t->conflicted,'user_generation'=>self::number($t->barrier_generation)]:null]+$balance;
            }
            return ['scope_id'=>$scope,'node_id'=>$node,'instance_id'=>$instance,'retired'=>$out!==null,
                'handoff_in'=>$in,'handoff_out'=>$out,'read_only'=>true,'auto_release'=>false,
                'outstanding_is_observed_usage'=>false,'user_budget'=>$budget,'items'=>$items,'next_after'=>$more?$rows->last()->grant_id:null];
        },3);
    }
}
