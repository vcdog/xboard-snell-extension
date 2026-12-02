<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preview-only persistent pre-reset coordination. A node's ACK is a trusted
 * assertion of durable drain, not proof of packets on the wire. No timeout
 * implicitly completes a participant. All changes for one user serialize
 * on the authoritative v2_user row; no network wait occurs inside SQL.
 */
final class NativeResetBarrier
{
    public static function enabled(): bool {
        return filter_var(config('snell-extension.native_reset_barrier',false),FILTER_VALIDATE_BOOLEAN);
    }
    private static function allowed(int $uid): bool {
        return in_array((string)$uid,array_map('trim',explode(',',(string)config('snell-extension.native_billing_users',''))),true);
    }
    private static function requireGate(): void {
        NativeBillingMode::requireStrict();
        if(!self::enabled()||!filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN)||!NativePeriodFence::enabled())
            throw new \DomainException('Reset drain requires fenced isolated billing preview');
        NativeLedger::requireTransactional(['v2_user','xse_native_reset_barriers','xse_native_reset_targets','xse_native_billing_grants']);
    }
    private static function pendingLocked(int $uid): ?object {
        return DB::table('xse_native_reset_barriers')->where('user_id',$uid)->where('state','pending')->lockForUpdate()->first();
    }
    /** Native service uses this before locking/refetching the user. */
    public static function appliesTo(int $uid): bool {
        if(self::enabled()&&self::allowed($uid))return true;
        // An unfinished barrier cannot be bypassed by removing its allowlist
        // entry or disabling the switch. No impact before extension migration.
        return Schema::hasTable('xse_native_reset_barriers')&&
            DB::table('xse_native_reset_barriers')->where('user_id',$uid)->where('state','pending')->exists();
    }
    /** Caller holds native user row lock. Even a disabled feature blocks pending grants. */
    public static function blockedLocked(int $uid): bool {
        return self::pendingLocked($uid)!==null;
    }
    /**
     * Called ONLY inside native reset transaction with a freshly locked user.
     * false commits a pending request but no reset; cron/operator may retry.
     * true completes the barrier in the very same transaction as the reset.
     */
    public static function readyLocked(int $uid): bool {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Reset barrier requires a user transaction');
        $pending=self::pendingLocked($uid);
        self::requireGate();
        NativePeriodFence::assertInstalled();
        if(!self::allowed($uid))throw new \DomainException('Pending reset user outside preview allowlist');
        $generation=NativePeriodFence::generationLocked('user',$uid,false);
        if($pending){
            if($generation!==(int)$pending->user_generation)throw new \DomainException('Period mutated during drain; review required');
            $targets=DB::table('xse_native_reset_targets')->where('request_id',$pending->request_id)->orderBy('id')->lockForUpdate()->get();
            if($targets->isEmpty())throw new \DomainException('Reset barrier missing participants');
            foreach($targets as $t)if($t->conflicted||$t->acked_at===null)return false;
            NativeQuotaReservation::closeForResetLocked($uid,$targets);
            DB::table('xse_native_reset_barriers')->where('request_id',$pending->request_id)
                ->update(['state'=>'completed','completed_at'=>time()]);
            return true;
        }
        if($generation===null){
            if(DB::table('xse_native_billing_grants')->where('user_id',$uid)->exists())
                throw new \DomainException('Legacy grants require cold drain before fenced reset');
            return true;
        }
        // Include every current user generation grant, not just recently
        // connected/enabled nodes. An offline participant may have pending data.
        // Older generations remain in the historical reconciliation path.
        $grants=DB::table('xse_native_billing_grants')->where('user_id',$uid)->where('user_generation',$generation)
            ->orderBy('grant_id')->limit(2001)->lockForUpdate()->get(['grant_id','scope_id','node_id']);
        if($grants->isEmpty())return true;
        if($grants->count()>2000)throw new \DomainException('Reset participant capacity exceeded');
        $id=bin2hex(random_bytes(16));
        DB::table('xse_native_reset_barriers')->insert(['request_id'=>$id,'user_id'=>$uid,
            'user_generation'=>$generation,'state'=>'pending','created_at'=>time()]);
        foreach($grants->chunk(200) as $chunk){
            DB::table('xse_native_reset_targets')->insert($chunk->map(fn($g)=>['request_id'=>$id,
                'scope_id'=>$g->scope_id,'node_id'=>$g->node_id,'grant_id'=>$g->grant_id])->all());
        }
        return false;
    }
    /** New, not duplicate, receipt row: late usage invalidates any previous ACK. */
    public static function observeLocked(int $uid,string $grant,bool $conflict): void {
        $p=self::pendingLocked($uid);
        if(!$p)return;
        $t=DB::table('xse_native_reset_targets')->where('request_id',$p->request_id)->where('grant_id',$grant)->lockForUpdate()->first();
        if(!$t)return;
        if((int)$t->revision>=PHP_INT_MAX)throw new \DomainException('Reset participant revision exhausted');
        DB::table('xse_native_reset_targets')->where('id',$t->id)->update([
            'revision'=>(int)$t->revision+1,'acked_at'=>null,'conflicted'=>$conflict||(bool)$t->conflicted]);
    }
    /** Caller holds authenticated scope lock. Never disclose another scope's targets. */
    public static function targetsLocked(int $scope,int $node): array {
        self::requireGate();
        if(!DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$node)->exists())
            throw new \DomainException('Unknown reset participant node');
        $rows=DB::table('xse_native_reset_targets as t')->join('xse_native_reset_barriers as b','b.request_id','=','t.request_id')
            ->where('t.scope_id',$scope)->where('t.node_id',$node)->where('b.state','pending')->orderBy('t.id')->limit(2001)
            ->get(['t.request_id','b.user_id','t.grant_id','t.revision','t.acked_at','t.conflicted']);
        if($rows->count()>2000)throw new \DomainException('Reset target capacity exceeded');
        return $rows->map(fn($t)=>['request_id'=>$t->request_id,'user_id'=>(int)$t->user_id,
            'grant_id'=>$t->grant_id,'revision'=>(int)$t->revision,'acked'=>$t->acked_at!==null,'conflicted'=>(bool)$t->conflicted])->all();
    }
    /** Read-only operator view, no forced ACK or expiry-based release. */
    public static function status(int $uid): array {
        if($uid<1)throw new \InvalidArgumentException('Invalid reset user');
        return DB::transaction(function()use($uid){
            if(!DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first())
                throw new \DomainException('Unknown reset user');
            $p=DB::table('xse_native_reset_barriers')->where('user_id',$uid)->where('state','pending')->lockForUpdate()->first();
            if(!$p)return ['user_id'=>$uid,'pending'=>false];
            $targets=DB::table('xse_native_reset_targets')->where('request_id',$p->request_id)->orderBy('id')->lockForUpdate()->get();
            $current=NativePeriodFence::generationLocked('user',$uid,false);
            $remaining=0;$conflicts=0;$items=[];
            foreach($targets as $t){
                if($t->acked_at===null)$remaining++;
                if($t->conflicted)$conflicts++;
                $items[]=['scope_id'=>(int)$t->scope_id,'node_id'=>(int)$t->node_id,'grant_id'=>$t->grant_id,
                    'revision'=>(int)$t->revision,'acked_at'=>$t->acked_at===null?null:(int)$t->acked_at,'conflicted'=>(bool)$t->conflicted];
            }
            return ['user_id'=>$uid,'pending'=>true,'request_id'=>$p->request_id,
                'generation'=>(int)$p->user_generation,'generation_matches'=>$current===(int)$p->user_generation,
                'created_at'=>(int)$p->created_at,'remaining'=>$remaining,'conflicts'=>$conflicts,'targets'=>$items];
        },3);
    }
    /** ACK after local transport quiescence, durable final capture and settlement. */
    public static function acknowledgeLocked(int $scope,int $node,string $id,string $grant,int $revision): array {
        self::requireGate();
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$grant)||$revision<0)
            throw new \InvalidArgumentException('Invalid drain ACK');
        $identity=DB::table('xse_native_reset_barriers')->where('request_id',$id)->first();
        if(!$identity||!DB::table('v2_user')->where('id',$identity->user_id)->lockForUpdate()->first())
            throw new \DomainException('Unknown reset user');
        $p=DB::table('xse_native_reset_barriers')->where('request_id',$id)->lockForUpdate()->first();
        $t=DB::table('xse_native_reset_targets')->where('request_id',$id)->where('grant_id',$grant)
            ->where('scope_id',$scope)->where('node_id',$node)->lockForUpdate()->first();
        if(!$p||!$t||(int)$t->revision!==$revision||$t->conflicted)
            throw new \DomainException('Reset ACK conflict; refresh targets');
        if($p->state==='pending'){
            if(NativePeriodFence::generationLocked('user',(int)$p->user_id,false)!==(int)$p->user_generation)
                throw new \DomainException('Reset period changed during drain');
            if($t->acked_at===null)DB::table('xse_native_reset_targets')->where('id',$t->id)->update(['acked_at'=>time()]);
        }elseif($p->state!=='completed'||$t->acked_at===null){
            throw new \DomainException('Reset request unavailable');
        }
        return ['request_id'=>$id,'grant_id'=>$grant,'revision'=>$revision,'acked'=>true];
    }
}
