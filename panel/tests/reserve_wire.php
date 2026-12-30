<?php
use Illuminate\Support\Facades\DB;
use App\SnellExtension\NativeCapacity;
use App\SnellExtension\NativeReceiptReserve as Reserve;
use App\SnellExtension\NativeLedger;
require '/upstream-panel/vendor/autoload.php';
$app=require '/upstream-panel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function verifyWire(bool $ok): void { if(!$ok)exit(3); }
verifyWire(getenv('XSE_LOCAL_QUOTA')==='isolated'&&app()->environment('testing')&&
    DB::connection()->getDatabaseName()==='xse_http_ci'&&config('database.connections.mysql.host')==='127.0.0.1'&&Reserve::enabled());
if($argv[1]==='recover'){
    $id=(int)DB::table(Reserve::TABLE)->value('scope_id');
    $rows=Reserve::usage($id)['rows'];
    verifyWire($rows>=128&&DB::table('xse_native_receipts')->where('scope_id',$id)->where('archived_at',0)->count()===50000);
    $view=NativeLedger::capacity([$id])[0];
    verifyWire($view['archived']===0&&$view['reserve']['rows']===$rows&&$view['reserve']['enabled']);
    $before=DB::table('v2_user')->where('id',14)->first(['u','d']);
    verifyWire((int)$before->u===512&&(int)$before->d===512);
    // Retry against a failing destination and then a silent rewrite.
    try { Reserve::drain($id);exit(4); } catch(\Illuminate\Database\QueryException) {}
    verifyWire(Reserve::usage($id)['rows']===$rows);
    DB::statement('DROP TRIGGER archive_outage');
    DB::statement("CREATE TRIGGER archive_rewrite BEFORE INSERT ON xse_native_receipt_archive FOR EACH ROW SET NEW.payload='[]'");
    try { Reserve::drain($id);exit(5); } catch(DomainException) {}
    verifyWire(Reserve::usage($id)['rows']===$rows&&DB::table('xse_native_receipt_archive')->count()===0);
    DB::statement('DROP TRIGGER archive_rewrite');
    echo "PASS failed and corrupted archive copies rolled back, reserve retained\n";
    DB::table('xse_native_capacity')->where('scope_id',$id)->update(['next_at'=>0]);
    verifyWire(NativeCapacity::tick($id)==='archived'&&Reserve::usage($id)['rows']===0);
    $paid=DB::table('xse_native_receipts')->where('scope_id',$id)->where('charged',1)->get();
    verifyWire($paid->count()===$rows);
    foreach($paid as $r)NativeLedger::verifiedPayload($r);
    verifyWire(DB::table('v2_user')->where('id',14)->first(['u','d'])==$before);
    echo "PASS drained $rows reserve receipts and verified all digests without debit\n";
    exit;
}
verifyWire(ctype_digit($argv[1])&&(int)$argv[1]>0);
$id=(int)$argv[1];
NativeCapacity::configure($id,['limit'=>50000]);
DB::statement("CREATE TRIGGER archive_outage BEFORE INSERT ON xse_native_receipt_archive FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='archive outage'");
DB::insert("INSERT INTO xse_native_receipts(scope_id,node_id,report_id,digest,payload,received_at)
    SELECT ?,999999,MD5(CONCAT('pressure',seq)),SHA2('[]',256),'[]',? FROM seq_1_to_50000",[$id,time()-90000]);
verifyWire(NativeCapacity::tick($id)==='failed');
echo "PRESSURE_READY\n";
