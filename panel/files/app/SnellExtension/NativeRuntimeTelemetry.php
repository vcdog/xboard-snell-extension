<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\ServerService;
use App\Utils\CacheKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Observations only: never extend a grant, debit traffic or renew a Scope. */
final class NativeRuntimeTelemetry
{
    private const LEGACY_TTL=45;
    public static function interval(): int
    {
        // Inherit the native panel setting; bound diagnostic I/O.
        $v=(int)admin_setting('server_push_interval',60);
        return $v<=0?60:max(10,min(600,$v));
    }
    public static function ttl(int $interval): int
    {
        return max(300,$interval*3);
    }
    private static function key(int $scope,int $node,int $revision,int $generation): string
    {
        return 'xse:runtime:v2:'.$scope.':'.$node.':'.$revision.':'.$generation;
    }
    public static function forgetNative(int $node): void
    {
        // Native cache is merely a compatibility mirror. A cache outage
        // must never prevent administrative admission revocation.
        try{
            Cache::forget(CacheKey::get('SERVER_SNELL_METRICS',$node));
            Cache::forget(CacheKey::get('SERVER_SNELL_LAST_CHECK_AT',$node));
        }catch(\Throwable $e){}
    }
    /** Scope lock held: fence old observations even when cache is down. */
    public static function advanceScope(int $scope): void
    {
        DB::table('xse_native_scopes')->where('id',$scope)->increment('runtime_generation');
        $nodes=DB::table('xse_native_nodes')->where('scope_id',$scope)->where('product_managed',true)
            ->where('product_retired_at',0)->pluck('node_id');
        foreach($nodes as $id)self::forgetNative((int)$id);
    }
    /** Same authority for HTTP and opt-in WSS. Caller holds scope row lock. */
    public static function acceptLocked(object $s,int $node,int $users,int $connections,?array $metrics,string $transport,?array $watch=null): array
    {
        abort_unless(NativeProductMachine::active($s),409,'Machine admission unavailable');
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$node)
            ->where('product_managed',true)->where('enabled',true)->where('product_retired_at',0)->first();
        abort_unless($b,404);
        $n=Server::where('type','snell')->find($b->node_id);
        abort_unless($n&&!$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&($n->protocol_settings['backend']??'')==='native_preview',409);
        NativeProductMachine::assertPort($s,(int)$n->server_port,(int)$n->id);
        abort_if(NativeProductPolicy::capped($n),409,'Node admission limit reached');
        if($watch!==null){
            abort_unless((int)$s->id===$watch['scope_id']&&(int)$s->runtime_generation===$watch['runtime_generation']&&
                (int)$b->product_revision===$watch['runtime_revision']&&$watch['runtime_allowed'],409,'Watch generation changed');
        }
        $configured=NativeShadowTLS::publicView($node);$applied=$metrics['applied_transport']??null;
        $network=(bool)($b->product_network??false);$transportEnabled=$network?NativeShadowTLS::networkEnabled():NativeShadowTLS::enabled();
        if($applied!==null){
            abort_unless(self::validAppliedTransport($applied)&&$metrics['kernel_status']&&
                $transportEnabled&&$applied['generation']===$configured['generation']&&
                $applied['mode']===($configured['enabled']?'shadowtls-v3':'snell'),409,'Applied transport generation changed');
        }
        if($configured['enabled']){
            abort_unless($transportEnabled&&$metrics!==null&&
                (!$metrics['kernel_status']||$applied!==null)&&NativeShadowTLS::admissible($s,$node,(int)$n->server_port,
                    $network?null:['handshake_port'=>$configured['handshake_port'],'target_port'=>$configured['target_port']],$network?NativeShadowTLS::configuredNetwork($node):null),409,'ShadowTLS runtime evidence unavailable');
        }
        return self::record($s,$n,(int)$b->product_revision,$users,$connections,$metrics,$transport);
    }

    private static function validAppliedTransport(mixed $v): bool {
        if(!is_array($v)||count($v)!==(array_key_exists('outer',$v)?3:2)||
            !in_array($v['mode']??null,['snell','shadowtls-v3'],true)||
            !is_int($v['generation']??null)||$v['generation']<0||($v['mode']==='shadowtls-v3'&&$v['generation']===0))return false;
        if(!array_key_exists('outer',$v))return true;
        if($v['mode']!=='shadowtls-v3'||!is_array($v['outer']))return false;
        $o=$v['outer'];$keys=['active','pending','accepted_total','handshake_completed_total',
            'handshake_failed_total','handshake_canceled_total','admission_rejected_total'];
        $extended=array_key_exists('quality',$o);
        if(count($o)!==count($keys)+(int)$extended)return false;
        foreach($keys as $k)if(!is_int($o[$k]??null)||$o[$k]<0||$o[$k]>9007199254740991)return false;
        if($extended&&!self::validQuality($o))return false;
        return $o['active']<=1000000&&$o['pending']<=$o['active']&&
            $o['accepted_total']===$o['handshake_completed_total']+$o['handshake_failed_total']+$o['handshake_canceled_total']+$o['pending']&&
            $o['active']-$o['pending']<=$o['handshake_completed_total'];
    }
    /** Same closed schema for HTTPS, Watch and cache. Counts are per listener. */
    private static function validQuality(array $o): bool
    {
        $q=$o['quality'];
        $keys=['handshake_us_total','outer_timeout','outer_disconnect','outer_unverified',
            'inner_timeout','inner_disconnect','inner_rejected','tcp_sampled','tcp_retransmitted'];
        if(!is_array($q)||count($q)!==count($keys))return false;
        foreach($keys as $k)if(!is_int($q[$k]??null)||$q[$k]<0||$q[$k]>9007199254740991)return false;
        return ($o['handshake_completed_total']>0||$q['handshake_us_total']===0)&&
            $q['outer_timeout']+$q['outer_disconnect']+$q['outer_unverified']===$o['handshake_failed_total']&&
            $q['inner_timeout']+$q['inner_disconnect']+$q['inner_rejected']<=$o['handshake_completed_total']&&
            $q['tcp_retransmitted']<=$q['tcp_sampled']&&$q['tcp_sampled']<=$o['accepted_total']-$o['active'];
    }
    /** Only negotiated node.status frames, no control/traffic/user commands. */
    public static function watchReport(string $hash,int $node,array $watch,mixed $v): void
    {
        abort_unless(NativeWatchState::enabled()&&!NativeBillingMode::assertConfiguration()&&
            is_array($v)&&count($v)===5&&($v['node_id']??null)===$node&&($v['metrics_version']??null)===2&&
            is_int($v['online_users']??null)&&is_int($v['connections']??null)&&is_array($v['metrics']??null),422,'Invalid status frame');
        $u=$v['online_users'];$c=$v['connections'];$m=$v['metrics'];
        abort_unless(count($m)===(array_key_exists('applied_transport',$m)?5:4)&&
            (!array_key_exists('applied_transport',$m)||self::validAppliedTransport($m['applied_transport']))&&is_int($m['active_users']??null)&&is_int($m['active_connections']??null)&&
            is_int($m['total_users']??null)&&is_bool($m['kernel_status']??null)&&$u>=0&&$u<=2000&&$c>=$u&&$c<=1000000&&
            $m['active_users']>=0&&$m['active_users']<=$u&&$m['active_connections']===$c&&
            $m['total_users']>=0&&$m['total_users']<=2000&&($m['kernel_status']||($c===0&&$m['total_users']===0)),422,'Invalid status metrics');
        DB::transaction(function()use($hash,$node,$watch,$u,$c,$m){
            $s=DB::table('xse_native_scopes')->where('token_hash',$hash)->where('enabled',true)->lockForUpdate()->first();
            abort_unless($s,403);
            // Independently bounded: 6 expected frames/minute/node, never
            // consume the inventory, authorization, HTTP or billing bucket.
            $key='snell-native:scope:'.(int)$s->id.':ws-runtime:'.$node;
            abort_if(RateLimiter::tooManyAttempts($key,8),429,'Status rate limit');
            RateLimiter::hit($key,60);
            self::acceptLocked($s,$node,$u,$c,$m,'websocket',$watch);
        },1);
    }
    public static function record(object $scope,Server $node,int $revision,int $users,int $connections,?array $metrics,string $transport='http'): array
    {
        $now=time();$interval=self::interval();
        $ttl=$metrics===null?self::LEGACY_TTL:self::ttl($interval);
        $v=['online_users'=>$users,'connections'=>$connections,'observed_at'=>$now,'metrics'=>$metrics,
            'report_interval'=>$metrics===null?15:$interval,'cache_ttl'=>$ttl,'transport'=>$transport];
        // Write the canonical native Metrics cache only for a complete v2
        // observation. No call to processTraffic or processAlive here.
        // DeviceState continues through the separate grant-checked adapter.
        if($metrics!==null){
            ServerService::updateMetrics($node,array_diff_key($metrics,['applied_transport'=>true]));
            ServerService::touchNode($node);
        }
        abort_unless(Cache::put(self::key((int)$scope->id,(int)$node->id,$revision,(int)$scope->runtime_generation),$v,$ttl),
            503,'Runtime cache unavailable');
        return $v;
    }
    public static function read(int $scope,int $node,int $revision,int $generation,bool $admission): ?array
    {
        if(!$admission)return null;
        try{$v=Cache::get(self::key($scope,$node,$revision,$generation));}catch(\Throwable $e){return null;}
        if(!is_array($v)||!is_int($v['observed_at']??null)||!is_int($v['online_users']??null)||
           !is_int($v['connections']??null)||!is_int($v['cache_ttl']??null)||!is_int($v['report_interval']??null))return null;
        $age=time()-$v['observed_at'];$m=$v['metrics']??null;
        $expected=$m===null?self::LEGACY_TTL:self::ttl($v['report_interval']);
        if($v['cache_ttl']!==$expected||$expected>1800||$age<0||$age>=$expected||$v['online_users']<0||$v['online_users']>2000||
           $v['connections']<$v['online_users']||$v['connections']>1000000)return null;
        if($m!==null&&(!is_array($m)||!is_int($m['active_users']??null)||!is_int($m['active_connections']??null)||
           !is_int($m['total_users']??null)||!is_bool($m['kernel_status']??null)||$v['report_interval']<10||$v['report_interval']>600||
           $m['active_users']<0||$m['active_users']>$v['online_users']||$m['active_connections']!==$v['connections']||
           $m['total_users']<0||$m['total_users']>2000||(!$m['kernel_status']&&($m['total_users']!==0||$v['connections']!==0))))return null;
        if(is_array($m)&&array_key_exists('applied_transport',$m)&&(!self::validAppliedTransport($m['applied_transport'])||!$m['kernel_status']))return null;
        return $v;
    }
}
