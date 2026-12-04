<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Native authenticated subscription integration for explicitly approved loopback labs only. */
final class NativeShadowTLSSubscription
{
    private const TTL=25;
    private static function flag(string $k): bool {
        return filter_var(config('snell-extension.'.$k,false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function enabled(): bool {
        return NativeShadowTLS::enabled()&&self::flag('native_shadowtls_lab_subscription')&&
            self::flag('native_billing_preview')&&self::flag('native_billing_isolation');
    }
    private static function allowed(int $id): bool {
        foreach(['native_billing_users','native_shadowtls_lab_subscription_users'] as $key)
            if(!in_array((string)$id,array_map('trim',explode(',',(string)config('snell-extension.'.$key,''))),true))return false;
        return $id>0;
    }
    private static function key(int $scope,int $node,int $revision,int $runtime,int $transport): string {
        return 'xse:shadowtls:ready:v1:'.$scope.':'.$node.':'.$revision.':'.$runtime.':'.$transport;
    }
    private static function context(object $s,object $b,Server $n): ?object {
        if(!self::enabled()||!$s->enabled||!NativeProductMachine::active($s)||!$b->product_managed||
            !$b->enabled||!$b->billing_enabled||$b->product_ingress||$b->product_retired_at||
            (int)$b->scope_id!==(int)$s->id||$n->type!=='snell'||$n->show||$n->enabled||$n->machine_id||$n->parent_id||
            (string)$n->host!=='127.0.0.1'||(string)$n->port!==(string)$n->server_port||
            ($n->protocol_settings['backend']??'')!=='native_preview'||NativeProductPolicy::capped($n)||
            !hash_equals($b->endpoint_hash,hash('sha256','127.0.0.1:'.(int)$n->server_port))||
            NativeBillingMode::assertConfiguration()||NativeStrictEvidence::nodeLocked((int)$n->id))return null;
        $t=DB::table('xse_shadowtls_transport')->where('node_id',$n->id)->where('scope_id',$s->id)->where('enabled',true)->first();
        if(!$t||!NativeShadowTLS::admissible($s,(int)$n->id,(int)$n->server_port,
            ['handshake_port'=>(int)$t->handshake_port,'target_port'=>(int)$t->target_port]))return null;
        return $t;
    }
    private static function currentKey(object $s,object $b,object $t): string {
        return self::key((int)$s->id,(int)$b->node_id,(int)$b->product_revision,(int)$s->runtime_generation,(int)$t->generation);
    }
    private static function read(string $key): ?array {
        try{$v=Cache::get($key);}catch(\Throwable $e){return null;}
        if(!is_array($v)||!is_int($v['at']??null)||$v['at']>time()||time()-$v['at']>=self::TTL||
            !is_string($v['nonce']??null)||!is_array($v['offered']??null)||!array_key_exists('applied',$v))return null;
        return $v;
    }
    /** Replace prior evidence on every negotiated snapshot. No secret in cache. */
    public static function offerLocked(object $s,object $b,Server $n,string $nonce,array $users,int $now): bool {
        try{
            $t=self::context($s,$b,$n);if(!$t)return false;
            $offered=[];
            foreach($users as $u)if(self::allowed((int)$u['id'])&&preg_match('/^[a-f0-9]{64}$/D',(string)($u['grant_id']??'')))
                $offered[(string)$u['id']]=$u['grant_id'];
            return Cache::put(self::currentKey($s,$b,$t),['at'=>$now,'nonce'=>hash('sha256',$nonce),'offered'=>$offered,'applied'=>null],self::TTL);
        }catch(\Throwable $e){return false;} // publication failure never changes runtime grants
    }
    public static function readyLocked(object $s,array $v): void {
        abort_unless(self::enabled(),404);
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->lockForUpdate()->first();
        $n=$b?Server::where('type','snell')->lockForUpdate()->find($b->node_id):null;
        $t=$n?self::context($s,$b,$n):null;
        abort_unless($t&&(int)$t->generation===(int)$v['generation'],409,'Transport readiness unavailable');
        $key=self::currentKey($s,$b,$t);$offer=self::read($key);
        abort_unless($offer&&hash_equals($offer['nonce'],hash('sha256',$v['nonce'])),409,'Stale transport readiness');
        if(!$v['user_ids']){abort_unless(Cache::forget($key),503,'Readiness cache unavailable');return;}
        $applied=[];
        foreach($v['user_ids'] as $id){
            // Node may apply additional billing users. Publication remains a
            // subset of the explicit subscription allowlist, not a new grant.
            if(!self::allowed((int)$id))continue;
            $grant=$offer['offered'][(string)$id]??null;
            abort_unless(is_string($grant)&&preg_match('/^[a-f0-9]{64}$/D',$grant),409,'User outside offered snapshot');
            $applied[(string)$id]=$grant;
        }
        ksort($applied);
        abort_if($offer['applied']!==null&&$offer['applied']!==$applied,409,'Readiness already acknowledged');
        $offer['applied']=$applied;
        $ttl=self::TTL-(time()-$offer['at']);
        abort_unless($ttl>0&&Cache::put($key,$offer,$ttl),503,'Readiness cache unavailable');
    }
    private static function decision(int $node): ?object {
        return DB::table('xse_shadowtls_publications')->where('node_id',$node)->first();
    }
    private static function matches(?object $p,int $scope,int $revision,int $runtime,int $transport): bool {
        return $p&&(bool)$p->enabled&&(int)$p->scope_id===$scope&&(int)$p->product_revision===$revision&&
            (int)$p->runtime_generation===$runtime&&(int)$p->transport_generation===$transport;
    }
    /** Safe catalog metadata, never returns user IDs, grants or secrets. */
    public static function view(int $scope,int $node,int $revision,int $runtime,array $transport,bool $admission): array {
        if(!$transport['enabled'])return ['available'=>false,'ready'=>false,'enabled'=>false,'published'=>false,'sequence'=>(int)(self::decision($node)->sequence??0)];
        $p=self::decision($node);
        $available=self::enabled()&&$admission;
        $v=$available?self::read(self::key($scope,$node,$revision,$runtime,$transport['generation'])):null;
        $ready=!empty($v['applied']);
        $intent=self::matches($p,$scope,$revision,$runtime,$transport['generation']);
        return ['available'=>$available,'ready'=>$ready,'enabled'=>$intent,'published'=>$intent&&$ready,'sequence'=>(int)($p->sequence??0)];
    }
    public static function changeLocked(object $s,object $b,Server $n,array $v,int $operator): array {
        $p=self::decision((int)$n->id);$seq=(int)($p->sequence??0);
        abort_unless($seq===(int)$v['expected_sequence']&&$seq<PHP_INT_MAX,409,'Stale publication sequence');
        $publish=$v['action']==='publish';$t=NativeShadowTLS::publicView((int)$n->id);
        if($publish){
            $actual=self::context($s,$b,$n);
            $ready=$actual?self::read(self::currentKey($s,$b,$actual)):null;
            abort_unless($actual&&!empty($ready['applied']),409,'Fresh applied transport readiness required');
        }else abort_unless($p,409,'No publication decision');
        DB::table('xse_shadowtls_publications')->updateOrInsert(['node_id'=>$n->id],[
            'scope_id'=>$s->id,'enabled'=>$publish,'sequence'=>$seq+1,'product_revision'=>$b->product_revision,
            'runtime_generation'=>$s->runtime_generation,'transport_generation'=>$t['generation'],'operator_id'=>$operator,'updated_at'=>time()]);
        return ['node_id'=>(int)$n->id,'revision'=>(int)$b->product_revision,'sequence'=>$seq+1,'publication_enabled'=>$publish];
    }
    /** Only the existing authenticated user subscription, never admin preview/export. */
    public static function subscriptionNodes(Request $r,$user): array {
        if(!self::enabled()||$r->query('snell')!=='1'||$r->query('snell_preview')!=='1'||
            $r->query('snell_shadowtls_preview')!=='1'||$r->query('flag')!=='meta'||!($user instanceof User)||
            !($r->user() instanceof User)||(int)$r->user()->id!==(int)$user->id||!self::allowed((int)$user->id))return [];
        // Require native subscription token authentication and secure request.
        // Disposable HTTP CI alone may use a loopback test origin.
        if(!$r->route('token')&&!$r->query('token'))return [];
        if(!$r->secure()&&!(app()->environment('testing')&&$r->ip()==='127.0.0.1'))return [];
        $candidates=DB::table('xse_shadowtls_publications')->where('enabled',true)->orderBy('node_id')->limit(16)->get(['scope_id','node_id']);
        $out=[];
        foreach($candidates as $candidate){
            try{
                $entry=DB::transaction(function()use($candidate,$user){
                    $s=DB::table('xse_native_scopes')->where('id',$candidate->scope_id)->lockForUpdate()->first();
                    if(!$s)return null;
                    $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$candidate->node_id)->lockForUpdate()->first();
                    $n=$b?Server::where('type','snell')->lockForUpdate()->find($b->node_id):null;
                    if(!$n)return null;
                    $t=self::context($s,$b,$n);
                    if(!$t||!self::matches(self::decision((int)$n->id),(int)$s->id,(int)$b->product_revision,(int)$s->runtime_generation,(int)$t->generation))return null;
                    $proof=self::read(self::currentKey($s,$b,$t));
                    $grant=$proof['applied'][(string)$user->id]??null;if(!is_string($grant))return null;
                    $u=DB::table('v2_user')->where('id',$user->id)->lockForUpdate()->first();
                    if(!$u||!hash_equals((string)$u->token,(string)$user->token)||$u->banned||
                        ($u->expired_at!==null&&(int)$u->expired_at<=time())||
                        (int)$u->u>=(int)$u->transfer_enable||(int)$u->d>=(int)$u->transfer_enable-(int)$u->u||
                        !in_array((string)$u->group_id,array_map('strval',$n->group_ids??[]),true))return null;
                    if(!ServerService::getAvailableUsers($n)->first(fn($x)=>(int)$x->id===(int)$u->id&&hash_equals((string)$x->uuid,(string)$u->uuid)))return null;
                    $g=DB::table('xse_native_billing_grants')->where('grant_id',$grant)->where('scope_id',$s->id)->first();
                    if(!$g||!NativeBilling::isCurrentCompatibleGrantLocked($u,$g,$n))return null;
                    $key=Crypt::decryptString($b->derivation_key_enc);$outer=Crypt::decryptString($t->outer_key_enc);
                    $settings=$n->protocol_settings;$version=(int)$settings['version'];$mode=(string)$settings['mode'];
                    $name='Snell R5 Lab '.$n->id.' - '.$n->name;
                    $profile=R5SubscriptionPreview::mihomo((int)$n->id,(int)$u->id,(string)$u->uuid,$key,$name,(int)$n->server_port,$version,$version===5?'':$mode,(string)$t->sni,$outer);
                    return ['id'=>(int)$n->id,'type'=>'snell','name'=>$name,'host'=>'127.0.0.1','port'=>(int)$n->server_port,
                        'password'=>$profile['psk'],'rate'=>$n->getCurrentRate(),'tags'=>$n->tags??[],
                        'protocol_settings'=>['backend'=>'native_shadowtls_lab','version'=>$version,'mode'=>$mode,
                            'surge'=>false,'mihomo'=>true,'shadow_tls'=>true,'shadow_host'=>(string)$t->sni,'shadow_password'=>$outer]];
                },1);
                if($entry!==null)$out[]=$entry;
            }catch(\DomainException|\InvalidArgumentException|\JsonException|\Illuminate\Contracts\Encryption\DecryptException $e){
                continue;
            }
        }
        return $out;
    }
}
