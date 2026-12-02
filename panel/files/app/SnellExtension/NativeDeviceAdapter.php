<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\DeviceStateService;
use App\Services\ServerService;
use Illuminate\Support\Facades\DB;

/**
 * Native-compatible scoped device adapter. Reuses Xboard's IP state,
 * normalization contract, online count and TTL. This is observational
 * synchronization, NOT distributed atomic admission.
 */
final class NativeDeviceAdapter
{
    private const MAX_USERS=2000;
    private const MAX_USER_IPS=128;
    private const MAX_IPS=8192;

    private static function ip(string $ip): string {
        $bin=@inet_pton($ip);
        if($bin===false)throw new \InvalidArgumentException('Invalid device IP');
        if(strlen($bin)===16&&substr($bin,0,12)===hex2bin('00000000000000000000ffff'))$bin=substr($bin,12);
        return inet_ntop($bin);
    }

    public static function syncLocked(int $scope,int $node,array $rows): array {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Device scope lock required');
        if(NativeBillingMode::assertConfiguration()||
            !filter_var(config('snell-extension.native_devices',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN))
            throw new \DomainException('Native-compatible device preview disabled');
        if(!array_is_list($rows)||count($rows)>self::MAX_USERS)throw new \InvalidArgumentException('Invalid device rows');
        $b=DB::table('xse_native_nodes')->where('scope_id',$scope)->where('node_id',$node)->where('enabled',true)->first();
        $n=Server::where('type','snell')->lockForUpdate()->find($node);
        if(!$b||!$b->billing_enabled||!$n||$n->show||$n->enabled||$n->machine_id||$n->parent_id||
            ($n->protocol_settings['backend']??'')!=='native_preview')
            throw new \DomainException('Device node outside scope');
        if(NativePeriodFence::generationLocked('node',$node,false)!==null)
            throw new \DomainException('Fenced node cannot use compatible devices');
        $eligible=ServerService::getAvailableUsers($n)->keyBy('id');
        $allowed=array_map('trim',explode(',',(string)config('snell-extension.native_billing_users','')));
        $parsed=[];$count=0;
        // Validate the entire request before any Redis side effect.
        foreach($rows as $r){
            if(!is_array($r)||count($r)!==3||!is_int($r['user_id']??null)||$r['user_id']<1||
                !is_string($r['grant_id']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['grant_id'])||
                !is_array($r['ips']??null)||!array_is_list($r['ips'])||count($r['ips'])>self::MAX_USER_IPS||
                isset($parsed[$r['user_id']]))throw new \InvalidArgumentException('Invalid device row');
            $uid=$r['user_id'];$ips=[];
            foreach($r['ips'] as $ip){
                if(!is_string($ip)||strlen($ip)>45)throw new \InvalidArgumentException('Invalid device IP');
                $ips[self::ip($ip)]=true;
            }
            $count+=count($ips);if($count>self::MAX_IPS)throw new \InvalidArgumentException('Device capacity exceeded');
            $parsed[$uid]=['grant'=>$r['grant_id'],'ips'=>array_keys($ips)];
        }
        ksort($parsed,SORT_NUMERIC);
        $read=[];
        foreach($parsed as $uid=>$r){
            $u=DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first();
            $g=DB::table('xse_native_billing_grants')->where('scope_id',$scope)->where('node_id',$node)
                ->where('user_id',$uid)->where('grant_id',$r['grant'])->first();
            if(!$u||!$g||$g->user_generation!==null||$g->node_generation!==null)
                throw new \DomainException('Unknown compatible device grant');
            // A known revoked user may clear ONLY this node's own IPs.
            // New observations require current native eligibility, allowlist,
            // current period and no old strict evidence.
            $ok=in_array((string)$uid,$allowed,true)&&$eligible->has($uid)&&
                !$u->banned&&($u->expired_at===null||(int)$u->expired_at>=time())&&
                (int)$u->u<(int)$u->transfer_enable&&(int)$u->d<(int)$u->transfer_enable-(int)$u->u&&
                in_array((string)$u->group_id,array_map('strval',$n->group_ids??[]),true)&&
                NativeBilling::isCurrentCompatibleGrantLocked($u,$g,$n);
            if(!$ok&&$r['ips'])throw new \DomainException('Revoked device grant');
            if($ok)$read[]=$uid;
        }
        $svc=app(DeviceStateService::class);
        // setDevices replaces only this node's fields, including explicit
        // empty reports; a lost process relies on native 300s field expiry.
        foreach($parsed as $uid=>$r)$svc->setDevices((int)$uid,$node,$r['ips']);
        $all=$svc->getUsersDevices($read);$reply=[];$count=0;
        foreach($read as $uid){
            $ips=[];foreach($all[$uid]??[] as $ip)$ips[self::ip($ip)]=true;
            $count+=count($ips);
            if(count($ips)>self::MAX_USER_IPS||$count>self::MAX_IPS)
                throw new \DomainException('Global device capacity exceeded');
            $values=array_keys($ips);sort($values,SORT_STRING);
            $reply[]=['user_id'=>$uid,'ips'=>$values];
        }
        return ['scope_id'=>$scope,'node_id'=>$node,'devices'=>$reply];
    }
}
