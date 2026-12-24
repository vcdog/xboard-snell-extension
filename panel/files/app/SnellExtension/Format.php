<?php
namespace App\SnellExtension;

/** Pure formatters. No client support is assumed merely from a frontend version. */
final class Format
{
    public static function validObfsHost(string $value): bool
    {
        return strlen($value)<=253&&preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/iD',$value)===1;
    }

    private static function managedTransportValid(array $p,int $version): bool
    {
        $obfs=(string)($p['obfs']??'');$host=(string)($p['obfs_host']??'');
        if($version===4||$obfs!==''||$host!==''){
            if(($p['backend']??'')!=='native_network'||($p['v45_opt_in']??false)!==true||
                !in_array($version,[4,5],true)||!empty($p['shadow_tls']))return false;
        }
        return ($obfs===''&&$host==='')||($obfs==='http'&&($host===''||self::validObfsHost($host)));
    }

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
        if(!$managed&&(!empty($p['obfs'])||!empty($p['obfs_host'])))return null;
        if($managed&&(!self::managedTransportValid($p,$v)||(!empty($p['shadow_tls'])&&($p['backend']??'')!=='native_network')))return null;
        if(($p['obfs']??'')==='http')$httpObfs=', obfs=http'.(!empty($p['obfs_host'])?', obfs-host='.$p['obfs_host']:'');
        else $httpObfs='';
        $shadowTLS=!empty($p['shadow_tls']);
        $options=($managed&&!$shadowTLS)?'reuse=false, tfo=false':'reuse=true, tfo=true';
        $line="$name = snell, $host, $port, psk=$psk, version=$v, ".$options.($managed&&!self::managedUDP($p)?', udp-relay=false':'');
        $line.=$httpObfs;
        if ($v===6) $line.=", mode=$mode";
        if ($shadowTLS) {
            $line.=', shadow-tls-version=3, shadow-tls-sni='.$p['shadow_host'].', shadow-tls-password='.$p['shadow_password'];
            $line.=', test-url=http://www.gstatic.com/generate_204, test-timeout=10';
        }
        return $line."\n";
    }
    private static function managedUDP(array $settings): bool {
        return ($settings['backend']??'')==='native_network'&&!($settings['shadow_tls']??false)&&($settings['udp_relay']??false)===true;
    }

    public static function mihomo(array $s): ?array
    {
        $f=self::fields($s); if (!$f) return null;
        [$name,$host,$port,$psk,$v,$mode,$p]=$f;
        $managed=in_array($p['backend']??'',['native_product_ingress','native_network'],true);
        if($managed&&(!self::managedTransportValid($p,$v)||(!empty($p['shadow_tls'])&&($p['backend']??'')!=='native_network')))return null;
        if(!$managed&&(!empty($p['obfs'])||!empty($p['obfs_host'])))return null;
        $lab=($p['backend']??'')==='native_shadowtls_lab';
        if($lab&&($host!=='127.0.0.1'||!in_array($v,[5,6],true)||empty($p['shadow_tls'])||
            !preg_match('/^[a-f0-9]{64}$/D',$psk)||!preg_match('/^[a-f0-9]{64}$/D',(string)$p['shadow_password'])||
            hash_equals($psk,$p['shadow_password'])||filter_var($p['shadow_host'],FILTER_VALIDATE_IP)!==false))return null;
        $managed=$managed||$lab;
        $out=['name'=>$name,'type'=>'snell','server'=>$host,'port'=>$port,'psk'=>$psk,'version'=>$v,'udp'=>!$managed||self::managedUDP($p),'reuse'=>!$managed,'tfo'=>!$managed];
        if ($v===6) $out['mode']=$mode;
        if(($p['obfs']??'')==='http')$out['obfs-opts']=['mode'=>'http']+(!empty($p['obfs_host'])?['host'=>$p['obfs_host']]:[]);
        if (!empty($p['shadow_tls'])) {
            $out['client-fingerprint']='chrome';
            $out['obfs-opts']=['mode'=>'shadow-tls','host'=>$p['shadow_host'],'password'=>$p['shadow_password'],'version'=>3,'alpn'=>['h2','http/1.1']];
            if($lab||($p['backend']??'')==='native_network')$out['obfs-opts']['skip-cert-verify']=false;
        }
        return $out;
    }
}
