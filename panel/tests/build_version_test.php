<?php
declare(strict_types=1);
require dirname(__DIR__).'/files/app/SnellExtension/NativeBuildVersion.php';
use App\SnellExtension\NativeBuildVersion as V;
$a=['tag'=>'m6.9-uat-r5-rc3','node'=>str_repeat('a',40),'core'=>str_repeat('b',40)];
function verify($ok){if(!$ok)throw new RuntimeException('build version contract');}
verify(V::valid($a));verify(!V::valid($a+['password'=>'forbidden']));
verify(V::compare($a,null)['status']==='unknown');
verify(V::compare([],$a)['status']==='unconfigured');
verify(V::compare($a,$a)===['status'=>'match','fields'=>[]]);
$b=$a;$b['core']=str_repeat('c',40);
verify(V::compare($a,$b)===['status'=>'different','fields'=>['core']]);
verify(!V::valid(['tag'=>$a['tag'],'node'=>'development','core'=>$a['core']]));
echo "PASS build version validation, exact match, unknown and per-field difference\n";
