<?php
declare(strict_types=1);
use App\SnellExtension\NativeRuntimeTelemetry;
require_once __DIR__.'/../files/app/SnellExtension/NativeRuntimeTelemetry.php';

$check=new ReflectionMethod(NativeRuntimeTelemetry::class,'validAppliedTransport');
$outer=['active'=>2,'pending'=>1,'accepted_total'=>9,'handshake_completed_total'=>4,
    'handshake_failed_total'=>3,'handshake_canceled_total'=>1,'admission_rejected_total'=>2];
$sample=['mode'=>'shadowtls-v3','generation'=>4,'outer'=>$outer];
$quality=['handshake_us_total'=>350000,'outer_timeout'=>1,'outer_disconnect'=>1,'outer_unverified'=>1,
    'inner_timeout'=>1,'inner_disconnect'=>0,'inner_rejected'=>1,'tcp_sampled'=>7,'tcp_retransmitted'=>2];
function expectSample(array $v,bool $expected): void {
    global $check;
    if($check->invoke(null,$v)!==$expected)throw new RuntimeException('transport schema mismatch');
}
expectSample($sample,true);
$sample['outer']['quality']=$quality;
expectSample($sample,true);
foreach([null,[],false,$quality+['psk'=>'forbidden'],array_slice($quality,1)] as $bad){
    $v=$sample;$v['outer']['quality']=$bad;expectSample($v,false);
}
foreach(['tcp_sampled'=>8,'tcp_retransmitted'=>8,'inner_rejected'=>4,'outer_unverified'=>2,
         'outer_disconnect'=>-1,'handshake_us_total'=>9007199254740992,'inner_timeout'=>'1'] as $key=>$bad){
    $v=$sample;$v['outer']['quality'][$key]=$bad;expectSample($v,false);
}
$v=$sample;$v['mode']='snell';expectSample($v,false);
$v=$sample;$v['outer']['extra']=0;expectSample($v,false);
$v=$sample;$v['outer']=array_fill_keys(array_keys($outer),0);
$v['outer']['quality']=array_fill_keys(array_keys($quality),0);expectSample($v,true);
$v['outer']['quality']['handshake_us_total']=1;expectSample($v,false);
echo "PASS Shadow-TLS quality, legacy schema, counter bounds and data isolation\n";
