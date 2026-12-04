<?php
declare(strict_types=1);
require __DIR__.'/../files/app/SnellExtension/NativePSKPreview.php';
require __DIR__.'/../files/app/SnellExtension/R5SubscriptionPreview.php';
use App\SnellExtension\R5SubscriptionPreview as R5;
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$uuid='123e4567-e89b-42d3-a456-426614174000';$key=str_repeat('ab',32);$outer=str_repeat('cd',32);
foreach([[5,''],[6,'default'],[6,'unshaped']] as [$v,$mode]){
    $args=[60,1,$uuid,$key,'Snell R5 fixture',24011,$v,$mode,'example.com',$outer];
    $m=R5::mihomo(...$args);$s=R5::surge(...$args);
    check($m['server']==='127.0.0.1'&&$m['version']===$v&&$m['udp']===false&&$m['reuse']===false&&$m['tfo']===false&&
        $m['obfs-opts']['version']===3&&$m['obfs-opts']['skip-cert-verify']===false&&$m['obfs-opts']['password']===$outer,
        "R5 Mihomo local v$v $mode fixture");
    check(str_contains($s,'shadow-tls-version=3')&&str_contains($s,'shadow-tls-sni=example.com')&&str_contains($s,'udp-relay=false')&&
        !str_contains($s,$key)&&!str_contains($s,$uuid)&&!str_contains(json_encode($m),$key)&&!str_contains(json_encode($m),$uuid),
        "R5 Surge local v$v $mode no derivation secret");
    check(($v===6)===isset($m['mode'])&&($v===6)===str_contains($s,', mode='),'version-specific mode');
    $b=$args;$b[1]=2;check(R5::mihomo(...$b)['psk']!==$m['psk'],'independent inner credentials');
}
foreach([[8,"example.com\n[Proxy]"],[9,$key],[9,'short'],[4,"x\n[Rule]"],[6,4],[7,'unsafe-raw'],[5,0]] as [$i,$value]){
    $args=[60,1,$uuid,$key,'Snell R5 fixture',24011,6,'default','example.com',$outer];$args[$i]=$value;
    try{R5::mihomo(...$args);throw new RuntimeException('invalid fixture accepted');}
    catch(InvalidArgumentException $e){echo "PASS rejected invalid R5 format\n";}
}

// The actual native formatter must retain the same restrictive fields.
require __DIR__.'/../files/app/SnellExtension/Format.php';
$entry=['type'=>'snell','name'=>'R5 local','host'=>'127.0.0.1','port'=>24011,
    'password'=>str_repeat('ef',32),'protocol_settings'=>['backend'=>'native_shadowtls_lab','version'=>6,'mode'=>'default',
    'shadow_tls'=>true,'shadow_host'=>'example.com','shadow_password'=>$outer]];
$m=\App\SnellExtension\Format::mihomo($entry);
check($m&&$m['udp']===false&&$m['tfo']===false&&$m['reuse']===false&&$m['obfs-opts']['skip-cert-verify']===false,
    'native lab formatter preserves TCP and certificate safety');
check(\App\SnellExtension\Format::surge($entry)===null,'unverified Surge runtime is not published');
foreach(['host'=>'192.0.2.1','password'=>$outer] as $k=>$v){
    $bad=$entry;$bad[$k]=$v;check(\App\SnellExtension\Format::mihomo($bad)===null,'refuse nonlocal or overlapping credential');
}
