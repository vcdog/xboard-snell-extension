<?php
namespace App\SnellExtension;

/** Pure formatters. No client support is assumed merely from a frontend version. */
final class Format
{
    private static function fields(array $s): ?array
    {
        $p = $s['protocol_settings'] ?? [];
        $name = (string)($s['name'] ?? ''); $host = (string)($s['host'] ?? '');
        $port = (int)($s['port'] ?? 0); $psk = (string)($s['password'] ?? '');
        $version = (int)($p['version'] ?? 0); $mode = (string)($p['mode'] ?? 'default');
        if ($name === '' || preg_match('/[\x00-\x1f,=\[\]]/u', $name) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D', $host)
            || $port < 1 || $port > 65535 || !preg_match('/^[A-Za-z0-9]{24,64}$/D', $psk)
            || !in_array($version,[4,5,6],true) || !in_array($mode,['default','unshaped'],true) || ($version!==6 && $mode!=='default')) return null;
        if (!empty($p['shadow_tls']) && (!preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D', (string)($p['shadow_host'] ?? ''))
            || !preg_match('/^[A-Za-z0-9]{24,64}$/D', (string)($p['shadow_password'] ?? '')))) return null;
        return [$name,$host,$port,$psk,$version,$mode,$p];
    }
    public static function surge(array $s): ?string
    {
        $f=self::fields($s); if (!$f) return null;
        [$name,$host,$port,$psk,$v,$mode,$p]=$f;
        $managed=in_array($p['backend']??'',['native_product_ingress','native_network'],true);
        if(($p['backend']??'')==='native_shadowtls_lab')return null;
        if($managed&&(!in_array($v,[5,6],true)||(!empty($p['shadow_tls'])&&($p['backend']??'')!=='native_network')))return null;
        $line="$name = snell, $host, $port, psk=$psk, version=$v, ".($managed?'reuse=false, tfo=false, udp-relay=false':'reuse=true, tfo=true');
        if ($v===6) $line.=", mode=$mode";
        if (!empty($p['shadow_tls'])) $line.=', shadow-tls-version=3, shadow-tls-sni='.$p['shadow_host'].', shadow-tls-password='.$p['shadow_password'];
        return $line."\n";
    }
    public static function mihomo(array $s): ?array
    {
        $f=self::fields($s); if (!$f) return null;
        [$name,$host,$port,$psk,$v,$mode,$p]=$f;
        $managed=in_array($p['backend']??'',['native_product_ingress','native_network'],true);
        if($managed&&(!in_array($v,[5,6],true)||(!empty($p['shadow_tls'])&&($p['backend']??'')!=='native_network')))return null;
        $lab=($p['backend']??'')==='native_shadowtls_lab';
        if($lab&&($host!=='127.0.0.1'||!in_array($v,[5,6],true)||empty($p['shadow_tls'])||
            !preg_match('/^[a-f0-9]{64}$/D',$psk)||!preg_match('/^[a-f0-9]{64}$/D',(string)$p['shadow_password'])||
            hash_equals($psk,$p['shadow_password'])||filter_var($p['shadow_host'],FILTER_VALIDATE_IP)!==false))return null;
        $managed=$managed||$lab;
        $out=['name'=>$name,'type'=>'snell','server'=>$host,'port'=>$port,'psk'=>$psk,'version'=>$v,'udp'=>!$managed,'reuse'=>!$managed,'tfo'=>!$managed];
        if ($v===6) $out['mode']=$mode;
        if (!empty($p['shadow_tls'])) {
            $out['client-fingerprint']='chrome';
            $out['obfs-opts']=['mode'=>'shadow-tls','host'=>$p['shadow_host'],'password'=>$p['shadow_password'],'version'=>3,'alpn'=>['h2','http/1.1']];
            if($lab||($p['backend']??'')==='native_network')$out['obfs-opts']['skip-cert-verify']=false;
        }
        return $out;
    }
}
