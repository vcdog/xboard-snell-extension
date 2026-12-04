<?php
declare(strict_types=1);
namespace App\SnellExtension;

/**
 * Offline fixture formatter only. No HTTP route or production subscription
 * dispatches to this class. Caller supplies synthetic entitlement inputs.
 */
final class R5SubscriptionPreview
{
    private static function entry(int $node,int $user,string $uuid,string $key,string $name,int $port,int $version,string $mode,string $sni,string $outer): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$outer)||hash_equals($key,$outer)||
            preg_match('/[\x00-\x1f\x7f,=\[\]"]/u',$name)!==0||
            strlen($sni)>253||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$sni)||
            filter_var($sni,FILTER_VALIDATE_IP)!==false)
            throw new \InvalidArgumentException('Invalid local R5 subscription fixture');
        $p=NativePSKPreview::mihomo($node,$user,$uuid,$key,$name,'127.0.0.1',$port,$version,$mode);
        if(hash_equals($p['psk'],$outer))throw new \InvalidArgumentException('Credential overlap');
        return $p;
    }

    public static function mihomo(int $node,int $user,string $uuid,string $key,string $name,int $port,int $version,string $mode,string $sni,string $outer): array
    {
        $p=self::entry($node,$user,$uuid,$key,$name,$port,$version,$mode,$sni,$outer);
        $p['tfo']=false;
        $p['client-fingerprint']='chrome';
        $p['obfs-opts']=['mode'=>'shadow-tls','host'=>$sni,'password'=>$outer,'version'=>3,
            'alpn'=>['h2','http/1.1'],'skip-cert-verify'=>false];
        return $p;
    }
    public static function surge(int $node,int $user,string $uuid,string $key,string $name,int $port,int $version,string $mode,string $sni,string $outer): string
    {
        self::entry($node,$user,$uuid,$key,$name,$port,$version,$mode,$sni,$outer);
        return NativePSKPreview::surge($node,$user,$uuid,$key,$name,'127.0.0.1',$port,$version,$mode).
            ', tfo=false, udp-relay=false, shadow-tls-version=3, shadow-tls-sni='.$sni.', shadow-tls-password='.$outer;
    }
}
