<?php
declare(strict_types=1);
require __DIR__.'/../files/app/SnellExtension/NativeReceipt.php';
use App\SnellExtension\NativeReceipt;
function ok($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$a=['user_id'=>1,'upload'=>3,'download'=>9];$b=['user_id'=>2,'upload'=>7,'download'=>19];
$canonical=NativeReceipt::canonical([$b,$a]);
ok($canonical==='[{"user_id":1,"upload":3,"download":9},{"user_id":2,"upload":7,"download":19}]','canonical row order');
foreach ([[],[$a,$a],[array_replace($a,['upload'=>-1])],[array_replace($a,['download'=>'9'])],[array_replace($a,['download'=>1099511627777])],[['user_id'=>1,'upload'=>0,'download'=>0]],[array_merge($a,['extra'=>1])]] as $rows) {
    try { NativeReceipt::canonical($rows); throw new RuntimeException('invalid accepted'); }
    catch (InvalidArgumentException $e) { echo "PASS invalid row rejected\n"; }
}
