<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Support\Facades\DB;

/**
 * SQL-side weighted quota reservations. Every operation is serialized by
 * the authoritative user row, and report debits share the receipt transaction.
 * The allowance is a cumulative raw byte ceiling for exactly one grant,
 * not a renewable lease and never automatically reclaimed on timeout.
 * Preview only: the node-side byte gate and instance-bound accounting are required.
 */
final class NativeQuotaReservation
{
    private const TABLE='xse_native_quota_reservations';
    public static function enabled(): bool {
        return filter_var(config('snell-extension.native_quota_reservation',false),FILTER_VALIDATE_BOOLEAN);
    }
    private static function selected(int $uid): bool {
        return in_array((string)$uid,array_map('trim',explode(',',(string)config('snell-extension.native_quota_users',''))),true);
    }
    public static function requiredLocked(int $uid): bool {
        return (self::enabled()&&self::selected($uid))||
            DB::table(self::TABLE)->where('user_id',$uid)->lockForUpdate()->first()!==null;
    }
    /** Observational snapshots must never bypass the reserved-user contract. */
    public static function unreservedObservationLocked(array $users): array {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Observation requires scoped transaction');
        $out=[];
        foreach($users as $entry){
            $uid=(int)$entry['id'];
            if(!DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first())continue;
            if(!NativeBillingMode::assertConfiguration()&&!NativeBillingMode::compatibleUserLocked($uid))continue;
            if(!self::requiredLocked($uid))$out[]=$entry;
        }
        return $out;
    }

    private const HANDOFF='xse_native_quota_handoffs';
    private static function instancePattern(string $s): bool {
        return preg_match('/^[a-f0-9]{32}$/D',$s)===1;
    }
    /** The scope row serializes all admissions and handoffs for this node. */
    public static function assertInstanceActiveLocked(int $scope,int $node,string $instance): void {
        if(!self::instancePattern($instance)||DB::table(self::HANDOFF)->where('scope_id',$scope)
            ->where('node_id',$node)->where('from_instance',$instance)->lockForUpdate()->first())
            throw new \DomainException('Quota instance retired or invalid');
    }
    /**
     * Trusted runtime asserts an orderly, final, settled checkpoint.
     * Compare every supplied grant against the durable SQL raw_used counter.
     * An old instance is consumed once; only the identical handoff retry
     * succeeds. Omitted/unknown grants are NOT freed or reassigned.
     */
    public static function handoffLocked(int $scope,int $node,string $from,string $to,array $proofs): array {
        NativeBillingMode::requireStrict();
        if(DB::connection()->transactionLevel()<1||!self::enabled()||!NativeResetBarrier::enabled()||
            !NativePeriodFence::enabled()||!filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN))
            throw new \DomainException('Quota handoff not enabled');
        if(!self::instancePattern($from)||!self::instancePattern($to)||$from===$to||count($proofs)>2000)
            throw new \InvalidArgumentException('Invalid handoff identity or capacity');
        NativeLedger::requireTransactional(['v2_user','xse_native_scopes','xse_native_nodes',self::TABLE,self::HANDOFF]);
        $binding=DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$node)->where('enabled',true)->lockForUpdate()->first();
        if(!$binding||!$binding->billing_enabled)throw new \DomainException('Quota handoff node unavailable');
        $n=Server::where('id',$node)->lockForUpdate()->first();
        if(!$n||$n->type!=='snell'||$n->show||$n->enabled||$n->machine_id||$n->parent_id||$n->rate_time_enable||
            ($n->protocol_settings['backend']??'')!=='native_preview')throw new \DomainException('Quota handoff node invalid');
        $canonical=[];$ids=[];
        foreach($proofs as $p){
            if(!is_array($p)||count($p)!==3||!is_string($p['grant_id']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['grant_id'])||
                !is_int($p['user_id']??null)||$p['user_id']<1||!is_int($p['raw_used']??null)||$p['raw_used']<0||
                isset($canonical[$p['grant_id']]))throw new \InvalidArgumentException('Invalid quota handoff proof');
            $canonical[$p['grant_id']]=['grant_id'=>$p['grant_id'],'user_id'=>$p['user_id'],'raw_used'=>$p['raw_used']];
            $ids[$p['user_id']]=true;
        }
        ksort($canonical,SORT_STRING);
        $payload=json_encode(array_values($canonical),JSON_THROW_ON_ERROR);
        $digest=hash('sha256',$payload);
        $history=DB::table(self::HANDOFF)->where('scope_id',$scope)->where('node_id',$node);
        $previous=(clone $history)->where('from_instance',$from)->lockForUpdate()->first();
        self::assertInstanceActiveLocked($scope,$node,$to);
        $reply=['from_instance'=>$from,'to_instance'=>$to,'accepted'=>true];
        if($previous){
            if($previous->to_instance!==$to||!hash_equals($previous->digest,$digest))
                throw new \DomainException('Quota handoff already consumed');
            return $reply;
        }
        if((clone $history)->where('to_instance',$to)->lockForUpdate()->first()||
            DB::table(self::TABLE)->where('scope_id',$scope)->where('node_id',$node)->where('instance_id',$to)->lockForUpdate()->first())
            throw new \DomainException('New quota instance already used');
        if((clone $history)->count()>=100000)throw new \DomainException('Quota handoff capacity exhausted');
        // Match issuance and reset lock ordering: all user rows first,
        // then the individual reservation rows in deterministic order.
        $uids=array_keys($ids);sort($uids,SORT_NUMERIC);
        foreach($uids as $uid){
            self::requireGate((int)$uid);
            if(!DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first())
                throw new \DomainException('Quota handoff user unavailable');
        }
        foreach($canonical as $g=>$p){
            $r=self::rowLocked($g);
            if(!$r||(int)$r->scope_id!==$scope||(int)$r->node_id!==$node||(int)$r->user_id!==$p['user_id']||
                $r->instance_id!==$from||(int)$r->raw_used!==$p['raw_used']||$r->conflicted_at!==null)
                throw new \DomainException('Quota handoff proof mismatch');
            self::outstanding($r);
            if($r->closed_at===null)DB::table(self::TABLE)->where('grant_id',$g)
                ->update(['instance_id'=>$to,'updated_at'=>time()]);
        }
        DB::table(self::HANDOFF)->insert(['scope_id'=>$scope,'node_id'=>$node,'from_instance'=>$from,
            'to_instance'=>$to,'digest'=>$digest,'proofs'=>$payload,'created_at'=>time()]);
        return $reply;
    }

    private static function requireGate(int $uid): void {
        NativeBillingMode::requireStrict();
        if(!self::enabled()||!self::selected($uid)||!NativePeriodFence::enabled()||
            !NativeResetBarrier::enabled()||!filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN))
            throw new \DomainException('Reserved user requires isolated fenced billing and reset coordination');
    }
    private static function add(int $a,int $b): int {
        if($a<0||$b<0||$a>PHP_INT_MAX-$b)throw new \DomainException('Quota reservation overflow');
        return $a+$b;
    }
    private static function outstanding(object $r): int {
        if((int)$r->raw_used<0||(int)$r->raw_limit<(int)$r->raw_used||
            (int)$r->weighted_used<0||(int)$r->weighted_limit<(int)$r->weighted_used)
            throw new \DomainException('Invalid reservation balance');
        return (int)$r->weighted_limit-(int)$r->weighted_used;
    }
    private static function rowLocked(string $grant): ?object {
        return DB::table(self::TABLE)->where('grant_id',$grant)->lockForUpdate()->first();
    }
    private static function same(object $r,object $g): bool {
        foreach(['user_id','user_generation','scope_id','node_id','rate_units'] as $k){
            if((int)$r->$k!==(int)$g->$k)return false;
        }
        return true;
    }
    /** Deny shared legacy groups rather than pretending other protocols reserve. */
    private static function exclusiveGroup(int $group): bool {
        foreach(Server::query()->select(['id','type','group_ids','protocol_settings'])->get() as $n){
            if(!in_array((string)$group,array_map('strval',$n->group_ids??[]),true))continue;
            if($n->type!=='snell'||($n->protocol_settings['backend']??'')!=='native_preview')return false;
        }
        return true;
    }
    /** Caller holds user row; newGrant means the grant was inserted in this transaction. */
    public static function allocateLocked(object $u,object $g,bool $newGrant,string $instance): ?int {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Reservation requires user transaction');
        $uid=(int)$u->id;self::requireGate($uid);
        if(!preg_match('/^[a-f0-9]{32}$/D',$instance))throw new \DomainException('Invalid quota instance');
        if((int)$g->user_id!==$uid||(int)$g->user_generation<1)throw new \DomainException('Unfenced reservation');
        if(!self::exclusiveGroup((int)$u->group_id))return null;
        $units=(int)$g->rate_units;
        $window=(int)config('snell-extension.native_quota_window_raw',67108864);
        if($units<1||$units>10000||$window<1||$window>1073741824)
            throw new \DomainException('Invalid reservation rate or window');
        $r=self::rowLocked($g->grant_id);
        if(!$r){
            // A legacy grant may have in-flight traffic outside any reservation.
            // Only cold, never-issued grants may enter the reservation protocol.
            if(!$newGrant)throw new \DomainException('Existing unreserved grant requires cold migration');
            $unreserved=DB::table('xse_native_billing_grants as g')
                ->leftJoin(self::TABLE.' as r','g.grant_id','=','r.grant_id')
                ->where('g.user_id',$uid)->where('g.grant_id','!=',$g->grant_id)
                ->whereNull('r.grant_id')->lockForUpdate()->first(['g.grant_id'])!==null;
            if($unreserved)throw new \DomainException('Prior unreserved grants require reviewed migration');
            $now=time();
            DB::table(self::TABLE)->insert(['grant_id'=>$g->grant_id,'user_id'=>$uid,'user_generation'=>$g->user_generation,
                'scope_id'=>$g->scope_id,'node_id'=>$g->node_id,'rate_units'=>$units,'instance_id'=>$instance,'created_at'=>$now,'updated_at'=>$now]);
            $r=self::rowLocked($g->grant_id);
        }
        if(!self::same($r,$g))throw new \DomainException('Reservation identity mismatch');
        // An independently started process must not get the same ceiling.
        // Never reclaim/reattach an old allowance by timeout or new directory.
        if($r->instance_id===null||!hash_equals($r->instance_id,$instance))return null;
        if($r->closed_at!==null||$r->conflicted_at!==null)return null;
        $reserved=0;
        // Include unresolved older generations. No lease expiry can return
        // bytes which might already have been used by an offline node.
        $all=DB::table(self::TABLE)->where('user_id',$uid)->whereNull('closed_at')->orderBy('grant_id')->lockForUpdate()->get();
        foreach($all as $row)$reserved=self::add($reserved,self::outstanding($row));
        $spent=self::add((int)$u->u,(int)$u->d);
        $quota=(int)$u->transfer_enable;
        if($quota<0)throw new \DomainException('Invalid native quota');
        // A quota reduction or other-protocol traffic may violate the
        // previously safe budget. Stop allocating; never silently reclaim.
        if($spent>$quota||$reserved>$quota-$spent)return null;
        $available=$quota-$spent-$reserved;
        $remaining=(int)$r->raw_limit-(int)$r->raw_used;
        $want=max(0,$window-$remaining);
        // Cap multiplication before scaling; all math uses integers.
        $affordable=intdiv(min($available,intdiv($want*$units+99,100))*100,$units);
        $raw=min($want,$affordable);
        if($raw>0){
            $cost=intdiv($raw*$units+99,100); // conservative fractional ceiling
            $limit=self::add((int)$r->raw_limit,$raw);
            DB::table(self::TABLE)->where('grant_id',$g->grant_id)->update([
                'raw_limit'=>$limit,'weighted_limit'=>self::add((int)$r->weighted_limit,$cost),'updated_at'=>time()]);
            return $limit;
        }
        return $remaining>0?(int)$r->raw_limit:null;
    }
    /**
     * Charge raw and weighted balances only inside the same transaction as
     * the native debit. false means preserve the report as isolated evidence.
     * Old receipts are handled by the caller before reaching this method.
     */
    public static function consumeLocked(object $g,int $raw,int $weighted,bool $periodConflict): bool {
        $uid=(int)$g->user_id;
        $r=self::rowLocked($g->grant_id);
        if(!$r)return !self::requiredLocked($uid);
        if(!self::same($r,$g))throw new \DomainException('Reservation identity mismatch');
        $balance=self::outstanding($r);
        $bad=$periodConflict||$r->closed_at!==null||$r->conflicted_at!==null||
            $raw<0||$weighted<0||$raw>(int)$r->raw_limit-(int)$r->raw_used||$weighted>$balance;
        if($bad){
            if($r->conflicted_at===null)DB::table(self::TABLE)->where('grant_id',$g->grant_id)
                ->update(['conflicted_at'=>time(),'updated_at'=>time()]);
            return false;
        }
        DB::table(self::TABLE)->where('grant_id',$g->grant_id)->update([
            'raw_used'=>self::add((int)$r->raw_used,$raw),'weighted_used'=>self::add((int)$r->weighted_used,$weighted),'updated_at'=>time()]);
        return true;
    }
    /** ONLY after all exact drain ACKs, inside the native reset transaction. */
    public static function closeForResetLocked(int $uid,iterable $targets): void {
        foreach($targets as $t){
            $r=self::rowLocked($t->grant_id);
            if(!$r)continue;
            if((int)$r->user_id!==$uid||$r->conflicted_at!==null||$t->acked_at===null||$t->conflicted)
                throw new \DomainException('Reservation cannot be released without verified drain');
            if($r->closed_at===null)DB::table(self::TABLE)->where('grant_id',$t->grant_id)
                ->update(['closed_at'=>time(),'updated_at'=>time()]);
        }
    }
}
