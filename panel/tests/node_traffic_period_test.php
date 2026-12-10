<?php
declare(strict_types=1);
require __DIR__.'/../files/app/SnellExtension/NativeNodeTrafficPeriod.php';
require __DIR__.'/../files/app/SnellExtension/NativeProductPolicy.php';
use App\SnellExtension\NativeNodeTrafficPeriod as Period;
use App\SnellExtension\NativeProductPolicy as Policy;
$calculate=new ReflectionMethod(Period::class,'calculate');
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Traffic period invariant failed');}
$node=(object)['id'=>9,'scope_id'=>3,'protocol_settings'=>['xse_traffic_reset_sequence'=>2],
    'u'=>'9007199254740993','d'=>'10','transfer_enable'=>'11'];
$event=(object)['node_id'=>9,'scope_id'=>3,'sequence'=>2,'baseline_upload'=>'9007199254740990','baseline_download'=>'2'];
$view=$calculate->invoke(null,$node,$event);
check($view['traffic_period_upload']==='3'&&$view['traffic_period_download']==='8'&&Policy::capped($node,$view));
$node->transfer_enable='12';check(!Policy::capped($node,$view));
foreach([null,(object)array_merge((array)$event,['scope_id'=>4]),(object)array_merge((array)$event,['baseline_download'=>'11'])] as $bad){
    $view=$calculate->invoke(null,$node,$bad);check(!$view['traffic_period_valid']&&$view['traffic_period_upload']===null&&Policy::capped($node,$view));
}
$node->protocol_settings=['xse_traffic_reset_sequence'=>'garbage'];
check(!$calculate->invoke(null,$node,$event)['traffic_period_valid']);
$node->protocol_settings=[];$node->u='9223372036854775807';$node->d='1';$node->transfer_enable='9223372036854775807';
$view=$calculate->invoke(null,$node,null);check($view['traffic_period_valid']&&Policy::capped($node,$view));
check(Period::preserve(['xse_traffic_reset_sequence'=>2],['version'=>6])===['version'=>6,'xse_traffic_reset_sequence'=>2]);
echo "PASS traffic period precision, overflow and corrupt baseline safety\n";
