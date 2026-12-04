<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Restricted private TCP lab. Never an implicit production subscription. */
final class NativeProductIngress
{
    public const READY_TTL=25;
    private static function flag(string $name): bool {
        return filter_var(config('snell-extension.'.$name,false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function enabled(): bool {
        return config('app.debug')===false&&self::flag('native_preview')&&self::flag('native_product_admin')&&
            self::flag('native_product_ingress')&&self::flag('native_billing_preview')&&self::flag('native_billing_isolation');
    }
    public static function subscriptionEnabled(): bool {
        return self::enabled()&&self::flag('native_product_subscription');
    }
    public static function privateIPv4(string $ip): bool {
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))return false;
        $a=explode('.',$ip);
        return (int)$a[0]===10||((int)$a[0]===172&&(int)$a[1]>=16&&(int)$a[1]<=31)||
            ((int)$a[0]===192&&(int)$a[1]===168);
    }
    public static function clearPublication(): array {
        return ['product_publish'=>false,'product_ingress_nonce'=>null,'product_ingress_at'=>0,
            'product_ingress_offer'=>null,'product_ready_at'=>0,'product_ready_grants'=>null];
    }
    public static function readyFresh(object $b): bool {
        $now=time();return !empty($b->product_ingress)&&(int)$b->product_ready_at>=$now-self::READY_TTL&&(int)$b->product_ready_at<=$now;
    }
    public static function publicationFresh(object $b): bool {
        return self::subscriptionEnabled()&&!empty($b->enabled)&&!empty($b->scope_enabled)&&empty($b->product_retired_at)&&
            !empty($b->product_publish)&&self::readyFresh($b);
    }
    public static function assertSnapshot(object $s,object $b,Server $n,?string $ip): void {
        if(empty($b->product_ingress)){abort_if($ip!==null,409,'No ingress approval');return;}
        abort_unless(self::enabled()&&$s->kind==='node'&&$b->product_managed&&$b->billing_enabled&&
            !$b->product_retired_at&&$ip!==null&&self::privateIPv4($ip)&&hash_equals((string)$n->host,$ip),
            409,'Restricted private ingress approval mismatch');
    }
    public static function offerLocked(object $b,string $nonce,array $users,int $now): void {
        $offer=[];
        foreach($users as $u)$offer[(string)$u['id']]=$u['grant_id'];
        DB::table('xse_native_nodes')->where('node_id',$b->node_id)->update([
            'product_ingress_nonce'=>hash('sha256',$nonce),'product_ingress_at'=>$now,
            'product_ingress_offer'=>json_encode((object)$offer,JSON_THROW_ON_ERROR)]);
    }
    public static function readyLocked(object $s,array $v): void {
        abort_unless(self::enabled(),404);
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->lockForUpdate()->first();
        abort_unless($b&&$b->enabled&&$b->product_ingress&&$b->product_managed,409);
        $n=Server::where('type','snell')->lockForUpdate()->find($b->node_id);
        abort_unless($n&&!$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&
            ($n->protocol_settings['backend']??'')==='native_preview'&&
            hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),409);
        self::assertSnapshot($s,$b,$n,$v['listen_ip']);
        $at=(int)$b->product_ingress_at;$now=time();
        abort_unless($at>=$now-self::READY_TTL&&$at<=$now&&is_string($b->product_ingress_nonce)&&
            hash_equals($b->product_ingress_nonce,hash('sha256',$v['nonce'])),409,'Stale ingress snapshot');
        $offer=json_decode($b->product_ingress_offer??'{}',true,512,JSON_THROW_ON_ERROR);
        $ready=[];
        foreach($v['user_ids'] as $id){
            $grant=$offer[(string)$id]??null;
            abort_unless(is_string($grant)&&preg_match('/^[a-f0-9]{64}$/D',$grant),409,'User outside offered snapshot');
            $ready[(string)$id]=$grant;
        }
        $change=['product_ready_at'=>$ready?$at:0,'product_ready_grants'=>$ready?json_encode((object)$ready,JSON_THROW_ON_ERROR):null];
        if(!$ready)$change+=['product_ingress_nonce'=>null,'product_ingress_offer'=>null];
        DB::table('xse_native_nodes')->where('node_id',$n->id)->update($change);
    }
    /** Reuse the existing native authenticated subscription and its group/user filters. */
    public static function subscriptionNodes(Request $r,$user): array {
        if(!self::subscriptionEnabled()||$r->query('snell')!=='1'||$r->query('snell_preview')!=='1'||
            !in_array($r->query('flag'),['surge','meta'],true)||!($user instanceof User)||
            !in_array((string)$user->id,array_map('trim',explode(',',(string)config('snell-extension.native_billing_users',''))),true))return [];
        try{if(NativeBillingMode::assertConfiguration())return [];}
        catch(\DomainException $e){return [];}
        $candidates=DB::table('xse_native_nodes')->where('product_managed',true)->where('product_ingress',true)
            ->where('product_publish',true)->where('enabled',true)->where('billing_enabled',true)
            ->where('product_retired_at',0)->where('product_ready_at','>=',time()-self::READY_TTL)
            ->orderBy('node_id')->limit(16)->get(['scope_id','node_id']);
        $result=[];
        foreach($candidates as $candidate){
            try{
                $entry=DB::transaction(function()use($candidate,$user){
                    $s=DB::table('xse_native_scopes')->where('id',$candidate->scope_id)->lockForUpdate()->first();
                    if(!$s||!$s->enabled||$s->kind!=='node')return null;
                    $b=DB::table('xse_native_nodes')->where('node_id',$candidate->node_id)->lockForUpdate()->first();
                    if(!$b||!$b->product_managed||!$b->product_publish||!$b->enabled||!$b->billing_enabled||$b->product_retired_at||!self::readyFresh($b))return null;
                    $n=Server::where('type','snell')->lockForUpdate()->find($b->node_id);
                    if(!$n||NativeProductPolicy::capped($n)||$n->show||$n->enabled||$n->machine_id||$n->parent_id||
                        ($n->protocol_settings['backend']??'')!=='native_preview'||!self::privateIPv4((string)$n->host)||
                        !hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port))||
                        NativeStrictEvidence::nodeLocked((int)$n->id))return null;
                    $ready=json_decode($b->product_ready_grants??'{}',true,512,JSON_THROW_ON_ERROR);
                    $grantId=$ready[(string)$user->id]??null;if(!is_string($grantId))return null;
                    $u=DB::table('v2_user')->where('id',$user->id)->lockForUpdate()->first();
                    if(!$u||$u->banned||($u->expired_at!==null&&(int)$u->expired_at<=time())||
                        (int)$u->u>=(int)$u->transfer_enable||(int)$u->d>=(int)$u->transfer_enable-(int)$u->u||
                        !in_array((string)$u->group_id,array_map('strval',$n->group_ids??[]),true))return null;
                    $allowed=ServerService::getAvailableUsers($n)->first(fn($x)=>(int)$x->id===(int)$u->id&&hash_equals((string)$x->uuid,(string)$u->uuid));
                    if(!$allowed)return null;
                    $g=DB::table('xse_native_billing_grants')->where('grant_id',$grantId)->where('scope_id',$s->id)->first();
                    if(!$g||!NativeBilling::isCurrentCompatibleGrantLocked($u,$g,$n))return null;
                    $psk=NativePSKPreview::psk((int)$n->id,(int)$u->id,(string)$u->uuid,Crypt::decryptString($b->derivation_key_enc));
                    $p=$n->protocol_settings;
                    return ['id'=>(int)$n->id,'type'=>'snell','name'=>'Snell UAT '.$n->id.' - '.$n->name,
                        'host'=>$n->host,'port'=>(int)$n->server_port,'password'=>$psk,'rate'=>$n->getCurrentRate(),'tags'=>$n->tags??[],
                        'protocol_settings'=>['backend'=>'native_product_ingress','version'=>(int)$p['version'],'mode'=>(string)$p['mode'],
                            'surge'=>true,'mihomo'=>true,'shadow_tls'=>false]];
                },1);
                if($entry!==null)$result[]=$entry;
            }catch(\DomainException|\InvalidArgumentException|\JsonException|\Illuminate\Contracts\Encryption\DecryptException $e){
                // Never expose an invalid derived credential or raw exception.
                continue;
            }
        }
        return $result;
    }
}
