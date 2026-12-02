<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/** Audited manual disposition of only the uncharged rows of a durable receipt. */
final class NativeHistoricalReview
{
    public static function pending(int $scope,int $after=0,int $limit=100): array {
        if($scope<1||$after<0||$limit<1||$limit>200)throw new \InvalidArgumentException('Invalid pending query');
        return DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('state','pending')
            ->where('id','>',$after)->orderBy('id')->limit($limit)
            ->get(['id','node_id','report_id','digest','reason','state','created_at','isolated_user_ids'])->all();
    }
    public static function decisions(int $scope,string $id): array {
        return DB::table('xse_native_reconciliation_decisions')->where('scope_id',$scope)->where('report_id',$id)->orderBy('user_id')
            ->get()->map(function($r){self::reviewEffects($r);return (array)$r;})->all();
    }
    private static function day(?string $date): ?int {
        if($date===null)return null;
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if(!$d||$d->format('Y-m-d')!==$date||$d->getTimestamp()<0)throw new \InvalidArgumentException('Invalid historical day');
        return $d->getTimestamp();
    }
    private static function normalizeAdjustment(?array $a): ?array {
        if($a===null)return null;
        if(count($a)!==4||!is_string($a['policy_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$a['policy_hash'])||
            !is_int($a['rate_units']??null)||$a['rate_units']<1||$a['rate_units']>10000||
            !is_int($a['upload']??null)||$a['upload']<0||$a['upload']>NativeReceipt::MAX_DELTA||
            !is_int($a['download']??null)||$a['download']<0||$a['download']>NativeReceipt::MAX_DELTA)
            throw new \InvalidArgumentException('Invalid historical adjustment');
        return ['policy_hash'=>$a['policy_hash'],'rate_units'=>$a['rate_units'],'upload'=>$a['upload'],'download'=>$a['download']];
    }
    private static function reviewEffects(object $r): ?array {
        $body=$r->review_effects??null;$digest=$r->review_effects_digest??null;
        if($body===null&&$digest===null&&$r->action!=='adjusted')return null;
        if($r->action!=='adjusted'||!is_string($body)||!is_string($digest)||!hash_equals($digest,hash('sha256',$body)))
            throw new \DomainException('Historical adjustment evidence mismatch');
        $effects=json_decode($body,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($effects)||!is_array($effects['approved']??null))
            throw new \DomainException('Historical adjustment evidence invalid');
        return $effects;
    }
    public static function resolve(int $scope,string $id,int $uid,string $digest,string $action,?string $date,string $reason,int $operator,?array $adjustment=null): array {
        if(!filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_historical_review',false),FILTER_VALIDATE_BOOLEAN))
            throw new \DomainException('Historical review disabled');
        $reason=trim($reason);
        $day=self::day($date);$adjustment=self::normalizeAdjustment($adjustment);
        if($scope<1||$uid<1||$operator<1||!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||
            !in_array($action,['historical','waive','adjusted'],true)||($action!=='waive')!==($day!==null)||
            ($action==='adjusted')!==($adjustment!==null)||
            $reason===''||strlen($reason)>500)
            throw new \InvalidArgumentException('Invalid review identity or decision');
        return DB::transaction(function()use($scope,$id,$uid,$digest,$action,$day,$reason,$operator,$adjustment){
            NativeLedger::requireTransactional(['xse_native_scopes','xse_native_nodes','xse_native_receipts','xse_native_reconciliation',
                'xse_native_reconciliation_decisions','xse_native_billing_grants','v2_user','v2_server','v2_stat_user','v2_stat_server']);
            if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first())
                throw new \DomainException('Unknown scope');
            $r=DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$id)->first();
            $receipt=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('report_id',$id)->first();
            if(!$r||!$receipt||$receipt->charged||(int)$receipt->node_id!==(int)$r->node_id||
                !hash_equals((string)$r->digest,$digest)||!hash_equals((string)$receipt->digest,$digest)||
                !hash_equals($digest,hash('sha256',(string)$r->payload)))
                throw new \DomainException('Durable isolated evidence required');
            $ids=NativeReconciliation::isolatedUsersLocked($scope,(int)$r->node_id,$id,$digest,$r->payload);
            if($receipt->isolated_user_ids!==json_encode($ids,JSON_THROW_ON_ERROR)||!in_array($uid,$ids,true))
                throw new \DomainException('User is not an isolated row');
            $old=DB::table('xse_native_reconciliation_decisions')->where('scope_id',$scope)->where('report_id',$id)->where('user_id',$uid)->first();
            if($old){
                if($old->action!==$action||($old->record_day===null?null:(int)$old->record_day)!==$day||
                    $old->reason!==$reason||(int)$old->operator_id!==$operator||!hash_equals($old->digest,$digest)||
                    (self::reviewEffects($old)['approved']??null)!==$adjustment)
                    throw new \DomainException('Immutable decision conflict');
                return (array)$old;
            }
            if($r->state!=='pending')throw new \DomainException('Reconciliation is not pending');
            $row=null;
            foreach(json_decode($r->payload,true,512,JSON_THROW_ON_ERROR) as $candidate){
                if($candidate['user_id']===$uid){$row=$candidate;break;}
            }
            if(!$row)throw new \DomainException('Missing isolated row');
            $node=DB::table('v2_server')->where('id',$r->node_id)->lockForUpdate()->first();
            $grant=DB::table('xse_native_billing_grants')->where('scope_id',$scope)->where('node_id',$r->node_id)
                ->where('user_id',$uid)->where('grant_id',$row['grant_id'])->lockForUpdate()->first();
            if(!$grant)throw new \DomainException('Historical grant missing');
            $now=time();$up=0;$down=0;$effects=null;
            if($action!=='waive'){
                if((($grant->settlement_policy_hash??null)!==null)!==($action==='adjusted'))
                    throw new \DomainException('Enhanced historical evidence requires explicit reviewed adjustment; fixed grant requires historical action');
                if(!$node||!DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$r->node_id)->exists()||
                    !DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first())
                    throw new \DomainException('Historical node or user unavailable');
                // The original report does not contain per-byte timestamps.
                // A human must confirm the accounting day. Bound it to the
                // grant lifetime and evidence creation date, never the future.
                if($day<strtotime(date('Y-m-d',(int)$grant->created_at))||$day>strtotime(date('Y-m-d',(int)$r->created_at)))
                    throw new \DomainException('Historical day outside evidence window');
                [$up,$down,$effects]=NativeBilling::postHistoricalLocked($node,$grant,$row,$day,$now,$adjustment);
            }
            $decision=['scope_id'=>$scope,'report_id'=>$id,'node_id'=>(int)$r->node_id,'user_id'=>$uid,
                'digest'=>$digest,'grant_id'=>$row['grant_id'],'action'=>$action,'record_day'=>$day,'rate_units'=>$adjustment['rate_units']??(int)$grant->rate_units,
                'raw_upload'=>$row['upload'],'raw_download'=>$row['download'],'weighted_upload'=>$up,'weighted_download'=>$down,
                'operator_id'=>$operator,'reason'=>$reason,'decided_at'=>$now];
            if($effects!==null){
                $decision['review_effects']=json_encode($effects,JSON_THROW_ON_ERROR);
                $decision['review_effects_digest']=hash('sha256',$decision['review_effects']);
            }
            $pk=DB::table('xse_native_reconciliation_decisions')->insertGetId($decision);
            $done=DB::table('xse_native_reconciliation_decisions')->where('scope_id',$scope)->where('report_id',$id)->count();
            if($done===count($ids)){
                DB::table('xse_native_reconciliation')->where('id',$r->id)->update(['state'=>'resolved','settled_at'=>$now]);
            }
            return (array)DB::table('xse_native_reconciliation_decisions')->where('id',$pk)->first();
        },3);
    }
}
