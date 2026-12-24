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

/** Ordinary native subscription for negotiated network nodes, no lab query flags. */
final class NativeNetworkSubscription
{
    private const TTL=25;
    public static function enabled(): bool {
        return NativeNetworkMode::groupUsers()&&filter_var(config('snell-extension.native_network_subscription',false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function udpEnabled(): bool {
        return filter_var(getenv('XSE_NATIVE_UDP_RELAY'),FILTER_VALIDATE_BOOLEAN)&&NativeNetworkMode::enabled();
    }

    public static function udpReady(object $scope,object $binding,Server $node): bool {
        return self::udpEnabled()&&self::ready($scope,$binding,$node)&&
            (self::read(self::currentKey($scope,$binding))['udp']??false)===true;
    }
    public static function udpActive(object $row): bool {
        if(!self::udpEnabled()||!self::catalogReady($row))return false;
        return (self::read(self::key((int)$row->scope_id,(int)$row->node_id,(int)$row->product_revision,(int)$row->runtime_generation))['udp']??false)===true;
    }
    private static function key(int $scope,int $node,int $revision,int $runtime): string {
        return 'xse:network:ready:v1:'.$scope.':'.$node.':'.$revision.':'.$runtime;
    }
    private static function currentKey(object $s,object $b): string {
        return self::key((int)$s->id,(int)$b->node_id,(int)$b->product_revision,(int)$s->runtime_generation);
    }
    private static function context(object $s,object $b,Server $n): bool {
        return self::enabled()&&$s->enabled&&$b->product_network&&$b->product_managed&&$b->enabled&&$b->billing_enabled&&
            !$b->product_ingress&&!$b->product_retired_at&&(int)$b->scope_id===(int)$s->id&&
            $n->type==='snell'&&!$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&
            ($n->protocol_settings['backend']??'')==='native_preview'&&NativeNetworkMode::validHost((string)$n->host)&&
            (string)$n->port===(string)$n->server_port&&hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port))&&
            !NativeProductPolicy::capped($n)&&!NativeStrictEvidence::nodeLocked((int)$n->id)&&
            in_array((int)$n->id,NativeProductMachine::inventory($s,[(int)$n->id],null,true,NativeShadowTLS::configuredNetwork((int)$n->id)),true);
    }
    private static function read(string $key): ?array {
        try{$v=Cache::get($key);}catch(\Throwable $e){return null;}
        if(!is_array($v)||!is_int($v['at']??null)||$v['at']>time()||time()-$v['at']>=self::TTL||
            !is_string($v['nonce']??null)||!is_array($v['offered']??null)||!array_key_exists('applied',$v))return null;
        return $v;
    }
    public static function ready(object $s,object $b,Server $n): bool {
        if(!self::context($s,$b,$n))return false;
        return !empty(self::read(self::currentKey($s,$b))['applied']);
    }
    public static function catalogReady(object $row): bool {
        return self::enabled()&&$row->product_network&&$row->enabled&&$row->billing_enabled&&!$row->product_retired_at&&
            $row->scope_enabled&&$row->machine_admission_enabled&&$row->native_machine_active&&!NativeProductPolicy::capped($row)&&
            !empty(self::read(self::key((int)$row->scope_id,(int)$row->node_id,(int)$row->product_revision,(int)$row->runtime_generation))['applied']);
    }
    public static function offerLocked(object $s,object $b,Server $n,string $nonce,array $users,int $now,bool $udp=false): bool {
        try{
            if(!self::context($s,$b,$n))return false;
            $offered=[];
            foreach($users as $u)if(preg_match('/^[a-f0-9]{64}$/D',(string)($u['grant_id']??'')))$offered[(string)$u['id']]=$u['grant_id'];
            return Cache::put(self::currentKey($s,$b),['at'=>$now,'nonce'=>hash('sha256',$nonce),'offered'=>$offered,'applied'=>null,'udp'=>$udp],self::TTL);
        }catch(\Throwable $e){return false;}
    }
    public static function readyLocked(object $s,array $v): void {
        abort_unless(self::enabled(),404);
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->lockForUpdate()->first();
        $n=$b?Server::where('type','snell')->lockForUpdate()->find($b->node_id):null;
        abort_unless($n&&self::context($s,$b,$n),409,'Network readiness unavailable');
        $key=self::currentKey($s,$b);$proof=self::read($key);
        abort_unless($proof&&hash_equals($proof['nonce'],hash('sha256',$v['nonce'])),409,'Stale network snapshot');
        if(!$v['user_ids']){abort_unless(Cache::forget($key),503,'Readiness cache unavailable');return;}
        abort_unless(($proof['udp']??false)===(bool)($v['udp_relay']??false),409,'UDP relay readiness mismatch');
        $applied=[];
        foreach($v['user_ids'] as $id){
            $grant=$proof['offered'][(string)$id]??null;
            abort_unless(is_string($grant)&&preg_match('/^[a-f0-9]{64}$/D',$grant),409,'User outside offered snapshot');
            $applied[(string)$id]=$grant;
        }
        ksort($applied);
        abort_if($proof['applied']!==null&&$proof['applied']!==$applied,409,'Readiness already acknowledged');
        $proof['applied']=$applied;$ttl=self::TTL-(time()-$proof['at']);
        abort_unless($ttl>0&&Cache::put($key,$proof,$ttl),503,'Readiness cache unavailable');
    }
    public static function subscriptionNodes(Request $r,$user,string $protocol): array {
        if(!self::enabled()||!($user instanceof User)||!($r->user() instanceof User)||
            (int)$r->user()->id!==(int)$user->id||$r->query('snell')==='0')return [];
        $surge=$protocol===\App\Protocols\Surge::class&&filter_var(config('snell-extension.native_network_surge',false),FILTER_VALIDATE_BOOLEAN);
        $meta=$protocol===\App\Protocols\ClashMeta::class;
        if(!$meta&&!$surge)return [];
        $types=$r->input('types');
        if(is_string($types)&&trim($types)!==''&&$types!=='all'&&!in_array('snell',array_map('trim',preg_split('/[|,｜]+/',$types)),true))return [];
        if(!$r->route('token')&&!$r->query('token'))return [];
        if(!$r->secure()&&!(app()->environment('testing')&&$r->ip()==='127.0.0.1'))return [];
        $candidates=DB::table('xse_native_nodes')->where('product_network',true)->where('product_managed',true)
            ->where('product_publish',true)->where('enabled',true)->where('billing_enabled',true)->where('product_retired_at',0)
            ->orderBy('node_id')->limit(1001)->get(['scope_id','node_id']);
        if($candidates->count()>1000)return [];
        $out=[];
        foreach($candidates as $candidate){
            try{
                $entry=DB::transaction(function()use($candidate,$user,$surge,$meta){
                    $s=DB::table('xse_native_scopes')->where('id',$candidate->scope_id)->lockForUpdate()->first();
                    if(!$s)return null;
                    $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$candidate->node_id)->lockForUpdate()->first();
                    $n=$b?Server::where('type','snell')->lockForUpdate()->find($b->node_id):null;
                    if(!$n||!$b->product_publish||!self::context($s,$b,$n))return null;
                    $proof=self::read(self::currentKey($s,$b));
                    $grant=$proof['applied'][(string)$user->id]??null;if(!is_string($grant))return null;
                    $u=DB::table('v2_user')->where('id',$user->id)->lockForUpdate()->first();
                    if(!$u||!hash_equals((string)$u->token,(string)$user->token)||$u->banned||
                        ($u->expired_at!==null&&(int)$u->expired_at<=time())||(int)$u->u>=(int)$u->transfer_enable||
                        (int)$u->d>=(int)$u->transfer_enable-(int)$u->u||!in_array((string)$u->group_id,array_map('strval',$n->group_ids??[]),true))return null;
                    if(!ServerService::getAvailableUsers($n)->first(fn($x)=>(int)$x->id===(int)$u->id&&hash_equals((string)$x->uuid,(string)$u->uuid)))return null;
                    $g=DB::table('xse_native_billing_grants')->where('grant_id',$grant)->where('scope_id',$s->id)->first();
                    if(!$g||!NativeBilling::isCurrentCompatibleGrantLocked($u,$g,$n))return null;
                    $psk=NativePSKPreview::psk((int)$n->id,(int)$u->id,(string)$u->uuid,Crypt::decryptString($b->derivation_key_enc));
                    $p=$n->protocol_settings;$transport=NativeShadowTLS::configuredNetwork((int)$n->id);$outer=null;
                    $experimental=(int)$p['version']===4||!empty($p['obfs'])||!empty($p['obfs_host']);
                    if($experimental&&(!NativeControlController::v45Enabled()||!filter_var(getenv('XSE_NATIVE_V45_OBFS_SUBSCRIPTIONS'),FILTER_VALIDATE_BOOLEAN)||$transport!==null))return null;
                    if($transport!==null){
                        $record=DB::table('xse_shadowtls_transport')->where('node_id',$n->id)->where('scope_id',$s->id)->where('enabled',true)->first();
                        if(!$record)return null;$outer=Crypt::decryptString($record->outer_key_enc);
                        if(!preg_match('/^[a-f0-9]{64}$/D',$outer)||hash_equals($outer,$psk))return null;
                    }
                    return ['id'=>(int)$n->id,'type'=>'snell','name'=>'Snell '.$n->id.' - '.$n->name,
                        'host'=>$n->host,'port'=>(int)$n->server_port,'password'=>$psk,'rate'=>$n->getCurrentRate(),'tags'=>$n->tags??[],
                        'protocol_settings'=>['backend'=>'native_network','version'=>(int)$p['version'],'mode'=>(string)$p['mode'],
                            'surge'=>$surge,'mihomo'=>$meta,'shadow_tls'=>$transport!==null,
                            'udp_relay'=>self::udpEnabled()&&$transport===null&&($p['udp_relay']??false)===true&&($proof['udp']??false)===true]+($experimental?['v45_opt_in'=>true,'obfs'=>$p['obfs']??'','obfs_host'=>$p['obfs_host']??'']:[])+($transport!==null?['shadow_host'=>$transport['sni'],'shadow_password'=>$outer]:[])];
                },1);
                if($entry!==null)$out[]=$entry;
            }catch(\DomainException|\InvalidArgumentException|\JsonException|\Illuminate\Contracts\Encryption\DecryptException $e){continue;}
        }
        return NativeSubscriptionLabels::mark($out);
    }
}
