<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Support\Facades\DB;

/**
 * M5.3 gated UAT settlement. Every debit and both native daily stats
 * participate in the receipt transaction. Never dispatch native traffic jobs
 * for these reports. A report is a trusted node's measured delta, not a
 * client-supplied proof of traffic.
 */
final class NativeBilling
{
    public static function rateUnits(string $rate): int {
        if(!preg_match('/^([0-9]{1,3})(?:\.([0-9]{1,2}))?$/D',$rate,$m))throw new \DomainException('Invalid fixed rate');
        $n=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        if($n<1||$n>10000)throw new \DomainException('Rate outside preview bounds');
        return $n;
    }

    public static function weighted(int $bytes,int $units,int $remainder): array {
        if($bytes<0||$bytes>NativeReceipt::MAX_DELTA||$units<1||$units>10000||$remainder<0||$remainder>99)throw new \DomainException('Invalid weighted bytes');
        $n=$bytes*$units+$remainder;
        return [intdiv($n,100),$n%100];
    }

    // Delayed traffic cannot be assigned to a new plan/quota/credential
    // generation. Conservative rejection requires manual reconciliation.
    private static function epoch(object $u): string {
        return hash('sha256',json_encode([(string)$u->uuid,(int)($u->plan_id??0),
            (int)($u->group_id??0),(int)$u->transfer_enable,$u->expired_at===null?null:(int)$u->expired_at,
            (int)($u->reset_count??0),(int)($u->last_reset_at??0)],JSON_THROW_ON_ERROR));
    }

    // Expiry extension alone is not a quota reset. Keep a stable grant
    // within the same UUID, plan/group/quota, lifetime kind and reset period.
    // Legacy grants still use strict epoch matching.
    private static function period(object $u): string {
        return hash('sha256',json_encode([(string)$u->uuid,(int)($u->plan_id??0),
            (int)($u->group_id??0),(int)$u->transfer_enable,$u->expired_at===null,
            (int)($u->reset_count??0),(int)($u->last_reset_at??0)],JSON_THROW_ON_ERROR));
    }

    private static function requireGate(object $binding,Server $node): array {
        if(!$binding->billing_enabled||!filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)
            ||$node->type!=='snell'||$node->show||$node->enabled||$node->machine_id||$node->parent_id
            ||($node->protocol_settings['backend']??'')!=='native_preview') {
            throw new \DomainException('Billing preview not enabled');
        }
        $strict=NativeBillingMode::assertConfiguration();
        if($strict&&($binding->product_managed??false))throw new \DomainException('Managed product requires compatible billing');
        if($strict&&$node->rate_time_enable)throw new \DomainException('Strict billing requires fixed rate');
        if($strict){
            $units=self::rateUnits((string)$node->rate);
            $policy=['base_units'=>$units,'rate_units'=>$units,'policy_hash'=>null,'filters'=>false];
        }else $policy=NativeCompatibleRate::policy($node);
        $driver=DB::connection()->getDriverName();
        if(!in_array($driver,['mysql','sqlite'],true))throw new \DomainException('Unsupported billing database');
        NativeBillingMode::requireLedger($strict);
        self::requireStatPrecision($policy['base_units']);
        self::requireStatPrecision($policy['rate_units']);
        return $policy;
    }
    /** Preflight every configured schedule rate, not only the current minute. */
    public static function validateUsedPolicy(object $binding,Server $node,array $ranges): void {
        self::requireGate($binding,$node);
        foreach($ranges as $r)self::requireStatPrecision(self::rateUnits((string)$r['rate']));
    }
    private static function requireStatPrecision(int $units): void {
        if(DB::connection()->getDriverName()==='mysql'&&$units%100!==0){
            // Older deployed DECIMAL columns may silently round server_rate.
            // Never change production native schema automatically.
            $col=DB::selectOne("SELECT NUMERIC_SCALE AS scale_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='v2_stat_user' AND COLUMN_NAME='server_rate'");
            if(!$col||(int)$col->scale_value<2)throw new \DomainException('Native stat rate column requires two decimal places');
        }
    }

    /** Only for a scoped compatible device observation, under the user lock. */
    public static function isCurrentCompatibleGrantLocked(object $u,object $g,Server $n): bool {
        if(NativeBillingMode::assertConfiguration())return false;
        $policy=NativeCompatibleRate::policy($n);
        return NativeBillingMode::compatibleUserLocked((int)$u->id)
            &&(int)$g->user_id===(int)$u->id&&(int)$g->node_id===(int)$n->id
            &&$g->user_generation===null&&$g->node_generation===null
            &&(int)($g->policy_generation??0)===(int)(DB::table('xse_native_nodes')->where('node_id',$n->id)->first()->policy_generation??0)
            &&($g->settlement_policy_hash??null)===$policy['policy_hash']
            &&(int)$g->rate_units===$policy['base_units']
            &&is_string($g->period_hash)&&hash_equals($g->period_hash,self::period($u));
    }

    /** Caller holds authenticated scope lock and has obtained native eligible users. */
    public static function issueLocked(object $binding,Server $node,array $users,bool $reservationCapable=false,?string $quotaInstance=null): array {
        // Lock the authoritative node before registering its rate epoch.
        $node=Server::where('id',$node->id)->lockForUpdate()->first();
        if(!$node||(int)$node->id!==(int)$binding->node_id)throw new \DomainException('Billing node changed');
        $policy=self::requireGate($binding,$node);$units=$policy['base_units'];
        $strict=NativeBillingMode::assertConfiguration();
        if($reservationCapable&&!$strict)throw new \DomainException('Strict quota requires strict mode');
        $fence=$strict&&NativePeriodFence::enabled();
        if($fence)NativePeriodFence::assertInstalled();
        $nodeGeneration=$strict?NativePeriodFence::generationLocked('node',(int)$node->id,$fence):null;
        if((!$strict&&NativeStrictEvidence::nodeLocked((int)$node->id))||(!$fence&&$nodeGeneration!==null))
            throw new \DomainException('Cannot disable an active period fence');
        if($reservationCapable&&(!NativeQuotaReservation::enabled()||$quotaInstance===null||!preg_match('/^[a-f0-9]{32}$/D',$quotaInstance)))
            throw new \DomainException('Quota runtime requires enabled instance-bound contract');
        if($reservationCapable)NativeQuotaReservation::assertInstanceActiveLocked((int)$binding->scope_id,(int)$node->id,$quotaInstance);
        $out=[];
        // Stable grants across refreshes; users outside explicit UAT list are not served.
        foreach($users as $entry){
            $uid=(int)$entry['id'];
            if(!NativeNetworkMode::admitUser($binding,$uid))continue;
            $u=DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first();
            if(!$u||!hash_equals((string)$u->uuid,(string)$entry['uuid'])||$u->banned
                ||($u->expired_at!==null&&(int)$u->expired_at<time())
                ||(int)$u->u >= (int)$u->transfer_enable
                ||(int)$u->d >= (int)$u->transfer_enable-(int)$u->u
                ||!in_array((string)$u->group_id,array_map('strval',$node->group_ids??[]),true))continue;
            if(!$strict&&!NativeBillingMode::compatibleUserLocked($uid))continue;
            if($strict&&NativeResetBarrier::blockedLocked($uid))continue;
            $epoch=self::epoch($u);
            $period=self::period($u);
            $userGeneration=$strict?NativePeriodFence::generationLocked('user',$uid,$fence):null;
            if(!$fence&&$userGeneration!==null)throw new \DomainException('Cannot disable an active period fence');
            $identity=['v2',(int)$binding->scope_id,(int)$binding->node_id,$uid,$period,$units];
            if($fence){$identity[0]='v3';$identity[]=$userGeneration;$identity[]=$nodeGeneration;}
            elseif($policy['policy_hash']!==null){$identity[0]='v4';$identity[]=$policy['policy_hash'];}
            $policyGeneration=(int)($binding->policy_generation??0);
            if($policyGeneration>0){$identity[0]='v5';$identity[]=$policyGeneration;}
            $id=hash('sha256',implode(':',$identity));
            $reserved=$strict&&NativeQuotaReservation::requiredLocked($uid);
            if($reserved!==$reservationCapable)continue; // dedicated quota-only contract
            $newGrant=!DB::table('xse_native_billing_grants')->where('grant_id',$id)->exists();
            if($newGrant){
                if(DB::table('xse_native_billing_grants')->where('node_id',$binding->node_id)->count()>=100000)throw new \OverflowException('Grant capacity exhausted');
                DB::table('xse_native_billing_grants')->insert(['grant_id'=>$id,'scope_id'=>$binding->scope_id,'node_id'=>$binding->node_id,
                    'user_id'=>$uid,'epoch_hash'=>$epoch,'period_hash'=>$period,'rate_units'=>$units,'created_at'=>time(),
                    'user_generation'=>$userGeneration,'node_generation'=>$nodeGeneration,'settlement_policy_hash'=>$policy['policy_hash']]+
                    ($policyGeneration>0?['policy_generation'=>$policyGeneration]:[]));
            }
            if($reserved){
                $g=DB::table('xse_native_billing_grants')->where('grant_id',$id)->lockForUpdate()->first();
                $limit=NativeQuotaReservation::allocateLocked($u,$g,$newGrant,$quotaInstance);
                if($limit===null){
                    // No authorization was delivered. Avoid creating a legacy
                    // unreserved grant for a denied exclusive-group check.
                    if($newGrant&&!DB::table('xse_native_quota_reservations')->where('grant_id',$id)->exists())
                        DB::table('xse_native_billing_grants')->where('grant_id',$id)->delete();
                    continue;
                }
                $entry['quota_raw_limit']=$limit;
            }
            $entry['grant_id']=$id;
            $out[]=$entry;
        }
        return $out;
    }

    public static function canonical(array $rows,array $grants): string {
        $ordered=json_decode(NativeReceipt::canonical($rows),true,512,JSON_THROW_ON_ERROR);
        if(count($grants)!==count($ordered))throw new \InvalidArgumentException('Grant count mismatch');
        foreach($ordered as &$row){
            $g=$grants[$row['user_id']]??null;
            if(!is_string($g)||!preg_match('/^[a-f0-9]{64}$/D',$g))throw new \InvalidArgumentException('Invalid grant');
            $row['grant_id']=$g;
        }
        unset($row);
        return json_encode($ordered,JSON_THROW_ON_ERROR);
    }

    private static function addStats(string $table,array $key,int $u,int $d,int $now): void {
        $q=DB::table($table)->where($key);
        $rows=(clone $q)->lockForUpdate()->get();
        if($rows->count()>1)throw new \DomainException('Duplicate native stat buckets require reconciliation');
        if($rows->count()===1){
            $old=$rows[0];
            if($old->record_type!=='d'||(int)$old->u>PHP_INT_MAX-$u||(int)$old->d>PHP_INT_MAX-$d)throw new \DomainException('Native stat bucket conflict or overflow');
            DB::table($table)->where('id',$old->id)->incrementEach(['u'=>$u,'d'=>$d],['updated_at'=>$now]);
        }else{
            DB::table($table)->insert($key+['record_type'=>'d','u'=>$u,'d'=>$d,'created_at'=>$now,'updated_at'=>$now]);
        }
    }

    /** Caller holds scope row lock in same transaction. */
    public static function settleLocked(int $scope,int $nodeId,string $reportId,array $rows,array $grants,bool $isolate=false): array {
        if($isolate&&!filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN))throw new \DomainException('Billing isolation disabled');
        if($scope<1||$nodeId<1||!preg_match('/^[a-f0-9]{32}$/D',$reportId))throw new \InvalidArgumentException('Invalid report ID');
        $b=DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$nodeId)->first();
        if(!$b)throw new \DomainException('Wrong scope');
        $payload=self::canonical($rows,$grants);
        $digest=hash('sha256',$payload);
        $old=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('report_id',$reportId)->first();
        if($old){
            if((int)$old->node_id!==$nodeId||!hash_equals($old->digest,$digest))throw new \DomainException('Report identity conflict');
            if(!hash_equals(NativeLedger::verifiedPayload($old),$payload))throw new \DomainException('Receipt payload conflict');
            NativeLedger::effects($old); // verify immutable transformed evidence on replay, never rerun filters
            if(($old->isolated_user_ids??null)!==null){
                if(!$isolate||$old->charged)throw new \DomainException('Isolated report requires isolation contract');
                $ids=NativeReconciliation::isolatedUsersLocked($scope,$nodeId,$reportId,$digest,$payload);
                if($old->isolated_user_ids!==json_encode($ids,JSON_THROW_ON_ERROR))throw new \DomainException('Isolated receipt mismatch');
                return ['node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,'status'=>'isolated','charged'=>false,'isolated_users'=>$ids];
            }
            if(!$old->charged)throw new \DomainException('Report identity conflict');
            return ['node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,'status'=>'duplicate','charged'=>true];
        }
        $staged=NativeReconciliation::assertIdentityLocked($scope,$nodeId,$reportId,$digest);
        // A previously staged legacy report may have an unknown historical
        // conflict even if its current period hash has returned to the old value.
        // Do not debit it automatically. Isolation hands off all its rows.
        if($staged&&(!$isolate||$staged->state!=='pending'||($staged->isolated_user_ids??null)!==null))
            throw new \DomainException('Prior reconciliation requires review');
        $v2=class_exists(NativeCapacity::class)&&NativeCapacity::enabled();
        $reserve=$v2&&NativeCapacity::full($scope);
        if($reserve)NativeReceiptReserve::admit($scope,$payload);
        elseif(!$v2&&
            DB::table('xse_native_receipts')->where('scope_id',$scope)->where('archived_at',0)->count()>=NativeReceipt::MAX_RECEIPTS)
            throw new \OverflowException('Receipt capacity exhausted');
        $node=Server::where('id',$nodeId)->lockForUpdate()->first();
        if(!$node)throw new \DomainException('Unknown node');
        $policy=self::requireGate($b,$node);
        $strict=NativeBillingMode::assertConfiguration();
        $fence=$strict&&NativePeriodFence::enabled();
        if($fence)NativePeriodFence::assertInstalled();
        $nodeGeneration=$strict?NativePeriodFence::generationLocked('node',$nodeId,false):null;
        if((!$strict&&NativeStrictEvidence::nodeLocked($nodeId))||(!$fence&&$nodeGeneration!==null))
            throw new \DomainException('Cannot disable an active period fence');
        $now=time();$day=strtotime(date('Y-m-d',$now));
        $rawU=0;$rawD=0;$isolated=[];$prepared=[];$effects=[];
        // Canonical ascending user IDs give cross-scope row lock order.
        foreach(json_decode($payload,true,512,JSON_THROW_ON_ERROR) as $r){
            $uid=$r['user_id'];
            if(!NativeNetworkMode::historicalBinding($b,$uid))throw new \DomainException('User outside billing admission profile');
            // Same user -> grant lock order as issuance and reset barriers.
            $u=DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first();
            $g=DB::table('xse_native_billing_grants')->where('grant_id',$r['grant_id'])->where('scope_id',$scope)
                ->where('node_id',$nodeId)->where('user_id',$uid)->lockForUpdate()->first();
            if(!$g)throw new \DomainException('Unknown billing grant');
            if(!$strict&&!NativeBillingMode::compatibleUserLocked($uid))
                throw new \DomainException('Existing strict evidence prevents compatible settlement');
            $userGeneration=$strict?NativePeriodFence::generationLocked('user',$uid,false):null;
            $gUser=isset($g->user_generation)?(int)$g->user_generation:null;
            $gNode=isset($g->node_generation)?(int)$g->node_generation:null;
            if(!$fence&&($userGeneration!==null||$gUser!==null||$gNode!==null))
                throw new \DomainException('Cannot disable an active period fence');
            $wrongGeneration=$fence&&($gUser===null||$gNode===null||$userGeneration!==$gUser||$nodeGeneration!==$gNode);
            $conflict=$staged||$wrongGeneration||!$u||(int)($g->policy_generation??0)!==(int)($b->policy_generation??0)||
                (int)$g->rate_units!==$policy['base_units']||
                ($g->settlement_policy_hash??null)!==$policy['policy_hash']||
                !(($g->period_hash??null)!==null?hash_equals($g->period_hash,self::period($u)):hash_equals($g->epoch_hash,self::epoch($u)));
            if($conflict){
                if($strict){
                    NativeQuotaReservation::consumeLocked($g,0,0,true);
                    if($u)NativeResetBarrier::observeLocked($uid,$g->grant_id,true);
                }
                if(!$isolate)throw new NativeBillingPeriodConflict('Changed billing grant; reconcile pending report');
                $isolated[]=$uid;
                continue;
            }
            $prepared[]=[$r,$u,$g];
        }
        // A batch-sensitive filter must not receive a different subset when
        // another row is stale. Hand off the whole report for reviewed custody.
        if($policy['filters']&&$isolated){
            foreach($prepared as [$r])$isolated[]=$r['user_id'];
            $prepared=[];
        }
        [$units,$transformed]=NativeCompatibleRate::transform($node,$policy,array_column($prepared,0));
        self::requireStatPrecision($units);
        $rate=sprintf('%d.%02d',intdiv($units,100),$units%100);
        foreach($prepared as [$r,$u,$g]){
            $uid=$r['user_id'];[$rawUp,$rawDown]=$transformed[$uid];
            [$up,$ur]=self::weighted($rawUp,$units,(int)$g->up_remainder);
            [$down,$dr]=self::weighted($rawDown,$units,(int)$g->down_remainder);
            $conflict=$strict&&!NativeQuotaReservation::consumeLocked($g,$rawUp+$rawDown,$up+$down,false);
            if($strict)NativeResetBarrier::observeLocked($uid,$g->grant_id,$conflict);
            if($conflict){
                if(!$isolate)throw new NativeBillingPeriodConflict('Changed billing grant; reconcile pending report');
                $isolated[]=$uid;continue;
            }
            if($policy['policy_hash']!==null)$effects[]=['user_id'=>$uid,'grant_id'=>$g->grant_id,
                'upload'=>$rawUp,'download'=>$rawDown,'weighted_upload'=>$up,'weighted_download'=>$down,
                'up_remainder_before'=>(int)$g->up_remainder,'down_remainder_before'=>(int)$g->down_remainder,
                'up_remainder_after'=>$ur,'down_remainder_after'=>$dr];
            if((int)$u->u<0||(int)$u->d<0||(int)$u->u>PHP_INT_MAX-$up||(int)$u->d>PHP_INT_MAX-$down)throw new \DomainException('User counter overflow');
            // A revoked user may have legitimate outstanding traffic from its
            // prior grant. Charge actual bytes even if the quota is now exceeded.
            DB::table('v2_user')->where('id',$uid)->incrementEach(['u'=>$up,'d'=>$down],['t'=>$now]);
            self::addStats('v2_stat_user',['user_id'=>$uid,'server_rate'=>$rate,'record_at'=>$day],$up,$down,$now);
            DB::table('xse_native_billing_grants')->where('grant_id',$g->grant_id)->update(['up_remainder'=>$ur,'down_remainder'=>$dr]);
            DB::table('xse_native_quota_pending')->upsert([['user_id'=>$uid,'updated_at'=>$now]],['user_id'],['updated_at']);
            $rawU+=$rawUp;$rawD+=$rawDown;
        }
        if($rawU!==0||$rawD!==0){
            if((int)$node->u>PHP_INT_MAX-$rawU||(int)$node->d>PHP_INT_MAX-$rawD)throw new \DomainException('Node counter overflow');
            DB::table('v2_server')->where('id',$nodeId)->incrementEach(['u'=>$rawU,'d'=>$rawD],['updated_at'=>date('Y-m-d H:i:s',$now)]);
            self::addStats('v2_stat_server',['server_id'=>$nodeId,'server_type'=>'snell','record_at'=>$day],$rawU,$rawD,$now);
        }
        $receipt=['scope_id'=>$scope,'node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,
            'payload'=>$payload,'received_at'=>$now,'charged'=>!$isolated];
        sort($isolated,SORT_NUMERIC);
        if($policy['policy_hash']!==null){
            $effect=json_encode(['policy_hash'=>$policy['policy_hash'],'native_rate_units'=>$policy['rate_units'],
                'applied_rate_units'=>$units,'record_day'=>$day,'rows'=>$effects,'isolated_users'=>$isolated],JSON_THROW_ON_ERROR);
            $receipt['settlement_effects']=$effect;
            $receipt['settlement_effects_digest']=hash('sha256',$effect);
        }
        if($isolated){
            // The good rows, the evidence for the remaining rows and the
            // immutable mixed outcome are committed together or not at all.
            NativeReconciliation::stageLocked($scope,$nodeId,$reportId,$rows,$grants);
            NativeReconciliation::setIsolatedUsersLocked($scope,$nodeId,$reportId,$digest,$payload,$isolated);
            $receipt['isolated_user_ids']=json_encode($isolated,JSON_THROW_ON_ERROR);
        }
        if($reserve)NativeReceiptReserve::store($receipt);
        else DB::table('xse_native_receipts')->insert($receipt);
        if($isolated)return ['node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,'status'=>'isolated','charged'=>false,'isolated_users'=>$isolated];
        return ['node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,'status'=>'recorded','charged'=>true];
    }

    // Called only by the authenticated historical review transaction,
    // after scope, server, grant and user locks. Never touch v2_user.u/d.
    public static function postHistoricalLocked(object $node,object $grant,array $row,int $day,int $now,?array $adjustment=null): array {
        $binding=DB::table('xse_native_nodes')->where('node_id',$node->id)->where('scope_id',$grant->scope_id)->first();
        if(!$binding||!NativeNetworkMode::historicalBinding($binding,(int)$row['user_id'])||$node->type!=='snell'||
            (int)$grant->node_id!==(int)$node->id||(int)$grant->user_id!==(int)$row['user_id'])
            throw new \DomainException('Historical review outside isolated allowlist or grant');
        $policy=$grant->settlement_policy_hash??null;
        if(($policy!==null)!==($adjustment!==null)||
            ($adjustment!==null&&!hash_equals((string)$policy,$adjustment['policy_hash'])))
            throw new \DomainException('Enhanced historical grant requires matching reviewed policy');
        $units=$adjustment['rate_units']??(int)$grant->rate_units;
        $rawUp=$adjustment['upload']??$row['upload'];$rawDown=$adjustment['download']??$row['download'];
        self::requireStatPrecision($units);
        [$up,$ur]=self::weighted($rawUp,$units,(int)$grant->up_remainder);
        [$down,$dr]=self::weighted($rawDown,$units,(int)$grant->down_remainder);
        $rate=sprintf('%d.%02d',intdiv($units,100),$units%100);
        if((int)$node->u<0||(int)$node->d<0||(int)$node->u>PHP_INT_MAX-$rawUp||(int)$node->d>PHP_INT_MAX-$rawDown)
            throw new \DomainException('Historical node counter overflow');
        self::addStats('v2_stat_user',['user_id'=>$row['user_id'],'server_rate'=>$rate,'record_at'=>$day],$up,$down,$now);
        if($rawUp!==0||$rawDown!==0){
            self::addStats('v2_stat_server',['server_id'=>$node->id,'server_type'=>'snell','record_at'=>$day],$rawUp,$rawDown,$now);
            DB::table('v2_server')->where('id',$node->id)->incrementEach(['u'=>$rawUp,'d'=>$rawDown],['updated_at'=>date('Y-m-d H:i:s',$now)]);
        }
        DB::table('xse_native_billing_grants')->where('grant_id',$grant->grant_id)->update(['up_remainder'=>$ur,'down_remainder'=>$dr]);
        return [$up,$down,$adjustment===null?null:[
            'approved'=>$adjustment,'up_remainder_before'=>(int)$grant->up_remainder,'down_remainder_before'=>(int)$grant->down_remainder,
            'up_remainder_after'=>$ur,'down_remainder_after'=>$dr]];
    }

    // Native readers often sum all records in the time range, and unique
    // keys omit record_type. Derive monthly totals from DAILY records only.
    public static function monthly(string $kind,int $id,int $at): array {
        if($id<1||!in_array($kind,['user','server'],true))throw new \InvalidArgumentException('Invalid aggregate');
        $start=strtotime(date('Y-m-01',$at));$end=strtotime('+1 month',$start);
        $q=DB::table($kind==='user'?'v2_stat_user':'v2_stat_server')
            ->where($kind==='user'?'user_id':'server_id',$id)->where('record_type','d')->where('record_at','>=',$start)->where('record_at','<',$end);
        if($kind==='server')$q->where('server_type','snell');
        return ['upload'=>(int)(clone $q)->sum('u'),'download'=>(int)(clone $q)->sum('d')];
    }
}
