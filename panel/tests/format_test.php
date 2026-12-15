<?php
require __DIR__.'/../files/app/SnellExtension/Format.php';
require __DIR__.'/../files/app/SnellExtension/Panel.php';
use App\SnellExtension\Format;
use App\SnellExtension\Panel;
function check($condition,$label) { if (!$condition) { fwrite(STDERR,"FAIL $label\n");exit(1); } echo "PASS $label\n"; }
$s=['name'=>'Test Snell','host'=>'node.example.com','port'=>43001,'password'=>str_repeat('a',32),'protocol_settings'=>['version'=>6,'mode'=>'default','shadow_tls'=>true,'shadow_host'=>'example.com','shadow_password'=>str_repeat('b',32)]];
check(str_contains(Format::surge($s),'version=6')&&str_contains(Format::surge($s),'shadow-tls-version=3'),'Surge v6 + STLS');
$m=Format::mihomo($s);check($m['mode']==='default'&&$m['obfs-opts']['version']===3&&$m['port']===43001,'Mihomo v6 + STLS');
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
