<?php
declare(strict_types=1);

// Dependency-free contract regressions for the optional monthly dashboard branch.
$root=dirname(__DIR__).'/files/app/SnellExtension';
require $root.'/NativeReceipt.php';
require $root.'/NativeBilling.php';

use App\SnellExtension\NativeBilling;

function check(bool $ok,string $label): void {
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}

$controller=file_get_contents($root.'/NativeControlController.php');
$audit=file_get_contents($root.'/NativeBillingAudit.php');
$report=file_get_contents($root.'/NativeTrafficReport.php');
check(is_string($controller)&&is_string($audit)&&is_string($report),'report sources readable');
check(strpos($controller,"NativeBilling::monthly(\$v['kind'],(int)\$v['id'],strtotime(\$v['month'].'-01'))")!==false,
    'legacy monthly call preserved');
check(strpos($controller,"rawurldecode(\$header)")!==false&&strpos($controller,"NativeTrafficReport::inspect(\$v)")!==false,
    'encoded email header and dashboard dispatch');
check(strpos($audit,"'grant_id','scope_id','node_id','user_id','rate_units','settlement_policy_hash'")!==false,
    'audit grant projections include validated scope and node');
check(NativeBilling::weighted(7,100,0)===[7,0]&&NativeBilling::weighted(7,200,99)===[14,99],
    'integer-multiple legacy rates are remainder independent');
check(strpos($report,"array_chunk(\$receiptIds,500)")!==false&&strpos($report,"MAX_RECEIPTS=20000")!==false,
    'receipt payload materialization is bounded and chunked');
check(strpos($report,"all_protocol_upload")!==false&&strpos($report,"'today'=>date('Y-m-d')")!==false,
    'filtered comparison and today response fields');

require $root.'/NativeLedger.php';
foreach([0=>'normal',6999=>'normal',7000=>'notice',8499=>'notice',8500=>'warning',8999=>'warning',
    9000=>'critical',9999=>'critical',10000=>'full'] as $hot=>$level)
    check(App\SnellExtension\NativeLedger::level($hot)===$level,"capacity threshold $hot");
