<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\ServerService;
use Illuminate\Support\Facades\DB;

/**
 * Read-only invalidation fingerprint. No authorization or lease is issued
 * by this service, and its digest is never sent to a client. Native HTTP
 * snapshot remains the sole authority. A bounded periodic read also
 * catches direct SQL changes and missed application events.
 */
final class NativeWatchState
{
    public static function enabled(): bool {
        return config('app.debug')===false
            &&filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)
            &&filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)
            &&filter_var(config('snell-extension.native_watch',false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function inspect(string $hash,int $node): array {
        if(!self::enabled()||!preg_match('/^[a-f0-9]{64}$/D',$hash)||$node<1)
            throw new \DomainException('Watch unavailable');
        $s=DB::table('xse_native_scopes')->where('token_hash',$hash)->where('enabled',true)->first();
        if(!$s)throw new \DomainException('Watch scope unavailable');
        if(NativeProductMachine::id($s)!==null&&!NativeProductMachine::active($s))
            throw new \DomainException('Watch Machine admission unavailable');
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$node)->where('enabled',true)->first();
        $n=Server::where('type','snell')->find($node);
        if(!$b||!$b->billing_enabled||!$n||$n->show||$n->enabled||$n->machine_id||$n->parent_id||
            ($n->protocol_settings['backend']??'')!=='native_preview')
            throw new \DomainException('Watch node unavailable');
        $strict=NativeBillingMode::assertConfiguration();
        if($strict&&$n->rate_time_enable)throw new \DomainException('Strict watch requires fixed rate');
        $policy=$strict?null:NativeCompatibleRate::policy($n);
        $allowed=array_map('trim',explode(',',(string)config('snell-extension.native_billing_users','')));
        $users=ServerService::getAvailableUsers($n)->filter(fn($u)=>in_array((string)$u->id,$allowed,true))->sortBy('id')->values();
        if($users->count()>2000)throw new \DomainException('Watch user capacity');
        $ids=$users->pluck('id')->all();
        // Usage changes do not cause a hint on every report: availability
        // crossing the quota boundary is already reflected in this list.
        $native=DB::table('v2_user')->whereIn('id',$ids)->orderBy('id')->get([
            'id','uuid','plan_id','group_id','transfer_enable','expired_at','banned','speed_limit','device_limit','reset_count','last_reset_at']);
        $generation=[];$nodeGeneration=null;$targets=[];
        // Compatible watcher has no dependency on strict drain targets or
        // quota runtime. Snapshot remains the authority for evidence guards.
        if($strict){
            $generation=DB::table('xse_native_period_fences')->where('kind','user')->whereIn('entity_id',$ids)
                ->orderBy('entity_id')->get(['entity_id','generation']);
            $nodeGeneration=DB::table('xse_native_period_fences')->where('kind','node')->where('entity_id',$node)->value('generation');
            $targets=DB::table('xse_native_reset_targets as t')->join('xse_native_reset_barriers as b','b.request_id','=','t.request_id')
                ->where('t.scope_id',$s->id)->where('t.node_id',$node)->where('b.state','pending')->orderBy('t.id')->limit(2001)
                ->get(['t.request_id','t.grant_id','t.revision','t.acked_at','t.conflicted']);
            if($targets->count()>2000)throw new \DomainException('Watch target capacity');
            $generation=$generation->all();$targets=$targets->all();
        }
        $body=[(int)$s->id,$node,(string)$n->rate,$n->server_port,$n->group_ids,$n->protocol_settings,
            $b->endpoint_hash,$b->derivation_key_enc,$nodeGeneration,$strict,$policy['policy_hash']??null,
            $strict&&NativePeriodFence::enabled(),$strict&&NativeResetBarrier::enabled(),$strict&&NativeQuotaReservation::enabled(),
            (string)config('snell-extension.native_quota_users',''),$users->all(),$native->all(),$generation,$targets];
        return ['scope_id'=>(int)$s->id,'node_id'=>$node,'fingerprint'=>hash('sha256',json_encode($body,JSON_THROW_ON_ERROR)),
            'runtime_allowed'=>!$strict&&(bool)($b->product_managed??false)&&!(bool)($b->product_retired_at??false)&&
                NativeProductMachine::id($s)!==null&&filter_var(config('snell-extension.native_product_admin',false),FILTER_VALIDATE_BOOLEAN),
            'runtime_generation'=>(int)($s->runtime_generation??0),'runtime_revision'=>(int)($b->product_revision??0)];
    }
}
