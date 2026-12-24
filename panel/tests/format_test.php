<?php
require __DIR__.'/../files/app/SnellExtension/Format.php';
require __DIR__.'/../files/app/SnellExtension/Panel.php';
use App\SnellExtension\Format;
use App\SnellExtension\Panel;
function check($condition,$label) { if (!$condition) { fwrite(STDERR,"FAIL $label\n");exit(1); } echo "PASS $label\n"; }
$s=['name'=>'Test Snell','host'=>'node.example.com','port'=>43001,'password'=>str_repeat('a',32),'protocol_settings'=>['version'=>6,'mode'=>'default','shadow_tls'=>true,'shadow_host'=>'example.com','shadow_password'=>str_repeat('b',32)]];
check(str_contains(Format::surge($s),'version=6')&&str_contains(Format::surge($s),'shadow-tls-version=3'),'Surge v6 + STLS');
$m=Format::mihomo($s);check($m['mode']==='default'&&$m['obfs-opts']['version']===3&&$m['port']===43001,'Mihomo v6 + STLS');
foreach([5,6] as $v){
    $stls=['name'=>'Native STLS','host'=>'unrelated.example.net','port'=>45123,'password'=>str_repeat('c',32),'protocol_settings'=>[
        'backend'=>'native_network','version'=>$v,'mode'=>'default','shadow_tls'=>true,'shadow_host'=>'shadow.example.org','shadow_password'=>str_repeat('d',32)
    ]];
    $line=Format::surge($stls);$yaml=Format::mihomo($stls);
    check(is_string($line)&&str_contains($line,'psk='.str_repeat('c',32))&&
        str_contains($line,'reuse=true, tfo=true, udp-relay=false')&&
        str_contains($line,'shadow-tls-version=3, shadow-tls-sni=shadow.example.org, shadow-tls-password='.str_repeat('d',32))&&
        str_contains($line,", test-url=http://www.gstatic.com/generate_204, test-timeout=10\n")&&
        ($v===6?str_contains($line,', mode=default'):!str_contains($line,', mode='))&&
        $yaml['reuse']===false&&$yaml['tfo']===false&&$yaml['udp']===false&&$yaml['obfs-opts']['version']===3,"native STLS v$v overrides");
}
$legacyLine=Format::surge($s);
check(is_string($legacyLine)&&str_contains($legacyLine,", test-url=http://www.gstatic.com/generate_204, test-timeout=10\n")&&
    !str_contains($legacyLine,'udp-relay='),'legacy STLS test parameters');
$legacyPlain=$s;
$legacyPlain['protocol_settings']=['version'=>5];
check(Format::surge($legacyPlain)==="Test Snell = snell, node.example.com, 43001, psk={$s['password']}, version=5, reuse=true, tfo=true\n",'legacy plain format');
foreach([4,5] as $v){$s['protocol_settings']['version']=$v;check(!str_contains(Format::surge($s),'mode=')&&!isset(Format::mihomo($s)['mode']),"Snell v$v mode omission");}
$s['protocol_settings']['mode']='unsafe-raw';check(Format::surge($s)===null&&Format::mihomo($s)===null,'reject unsafe-raw');
$s['protocol_settings']['mode']='default';$s['name']="name\n[Rule]";check(Format::surge($s)===null,'reject multiline policy');
check(Panel::delta(100,100)===0,'idempotent counter replay');check(Panel::delta(100,150)===50,'delta');
try{Panel::delta(101,100);check(false,'counter regression');}catch(DomainException $e){check(true,'counter regression rejected');}
check(Panel::unused(43000,43002,[43000=>true,43001=>true])===43002,'port allocation');check(Panel::unused(43000,43000,[43000=>true])===null,'pool exhaustion');

foreach([4,5] as $v)foreach(['','http'] as $obfs){
    $p=['backend'=>'native_network','version'=>$v,'mode'=>'default','v45_opt_in'=>true,'obfs'=>$obfs,'obfs_host'=>$obfs?'fixture.example':''];
    $row=['name'=>'Snell fixture','host'=>'node.example.com','port'=>43311,'password'=>str_repeat('c',64),'protocol_settings'=>$p];
    $line=Format::surge($row);$yaml=Format::mihomo($row);
    check(is_string($line)&&is_array($yaml)&&$yaml['version']===$v&&str_contains($line,"version=$v,")&&
        str_contains($line,'reuse=false, tfo=false, udp-relay=false')&&!str_contains($line,'test-url=')&&!str_contains($line,'test-timeout=')&&
        $yaml['reuse']===false&&$yaml['tfo']===false&&$yaml['udp']===false&&
        ($obfs?(str_contains($line,'obfs=http, obfs-host=fixture.example')&&$yaml['obfs-opts']===['mode'=>'http','host'=>'fixture.example']):
        (!str_contains($line,'obfs=')&&!isset($yaml['obfs-opts']))),"managed v$v $obfs format");
    if($obfs){
        $row['protocol_settings']['obfs_host']='fixture.example, psk=bad';
        check(Format::surge($row)===null&&Format::mihomo($row)===null,'reject injected obfs host');
    }
    if($v===4||$obfs){
        $row['protocol_settings']=$p;
        unset($row['protocol_settings']['v45_opt_in']);
        check(Format::surge($row)===null&&Format::mihomo($row)===null,'require managed transport opt-in');
    }
}
$p=['backend'=>'native_network','version'=>6,'mode'=>'unshaped','v45_opt_in'=>false,'obfs'=>'','obfs_host'=>''];
$row=['name'=>'Snell v6 fixture','host'=>'node.example.com','port'=>43312,'password'=>str_repeat('c',64),'protocol_settings'=>$p];
$line=Format::surge($row);$yaml=Format::mihomo($row);
check(is_string($line)&&str_contains($line,'reuse=false, tfo=false, udp-relay=false')&&str_contains($line,", mode=unshaped\n")&&
    !str_contains($line,'test-url=')&&!str_contains($line,'test-timeout=')&&
    $yaml['reuse']===false&&$yaml['tfo']===false&&$yaml['udp']===false&&!isset($yaml['obfs-opts']),'managed v6 plain format');

foreach([4,5,6] as $v){
    $row['protocol_settings']=['backend'=>'native_network','version'=>$v,'mode'=>'default',
        'udp_relay'=>true,'v45_opt_in'=>true]+($v===6?[]:['obfs'=>'http']);
    $line=Format::surge($row);$yaml=Format::mihomo($row);
    check(is_string($line)&&str_contains($line,'reuse=false, tfo=false')&&!str_contains($line,'udp-relay=')&&
        ($v===6||str_contains($line,'obfs=http'))&&$yaml['udp']===true&&$yaml['reuse']===false&&$yaml['tfo']===false,
        "managed v$v opted-in UDP preserves transport settings");
    $row['protocol_settings']['udp_relay']='true';
    check(Format::mihomo($row)['udp']===false,"managed v$v requires boolean readiness");
}
