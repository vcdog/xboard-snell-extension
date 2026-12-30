<?php
use App\SnellExtension\NativeCapacity as C;
use App\SnellExtension\NativeLedger as L;
use App\SnellExtension\NativeReceipt as R;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
require __DIR__.'/vendor/autoload.php';
$app=require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function check($ok,string $msg): void {
    if(!$ok)throw new RuntimeException("FAIL $msg");
}
check(app()->environment('testing')&&getenv('XSE_LOCAL_CAPACITY')==='isolated'&&
    DB::connection()->getDatabaseName()==='xse_capacity_ci'&&config('database.connections.mysql.host')==='127.0.0.1'&&C::enabled(),'fixture');
function seed(int $id,int $count,int $age=90000): void {
    DB::table('xse_native_scopes')->insert(['id'=>$id,'name'=>"ci$id",'kind'=>'machine','token_hash'=>hash('sha256',"ci$id")]);
    DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>$id,'endpoint_hash'=>hash('sha256',"node$id"),'derivation_key_enc'=>'fixture']);
    $body=R::canonical(rows());
    for($n=0;$n<$count;$n+=10000){
        $size=min(10000,$count-$n);
        DB::insert("INSERT INTO xse_native_receipts(scope_id,node_id,report_id,digest,payload,received_at)
            SELECT ?,?,LPAD(HEX(seq+$n),32,'0'),?,?,? FROM seq_1_to_$size",[$id,$id,hash('sha256',$body),$body,time()-$age]);
    }
}
function rows(): array {return [['user_id'=>1,'upload'=>1,'download'=>2]];}
function writeReport(int $id,int $num): string {
    return DB::transaction(function()use($id,$num){
        DB::table('xse_native_scopes')->where('id',$id)->lockForUpdate()->first();
        return R::recordLocked($id,$id,sprintf('%032x',$num),rows())['status'];
    });
}
function due(int $id): string {
    DB::table('xse_native_capacity')->where('scope_id',$id)->update(['next_at'=>0]);
    return C::tick($id);
}
function hot(int $id): int {
    return DB::table('xse_native_receipts')->where('scope_id',$id)->where('archived_at',0)->count();
}

if(($argv[1]??'')==='worker'){
    echo due((int)$argv[2]),"\n";
    exit;
}
$p=C::validate([]);
foreach([[29999,86400],[30000,43200],[35000,21600],[42500,3600],[45000,900],[47500,300],[49999,300],[50000,0]] as [$hot,$seconds]){
    check(C::retention($hot,$p)===$seconds&&C::retention($hot,['dynamic_retention'=>false]+$p)===86400,"retention $hot");
}
echo "PASS dynamic and fixed age boundaries at 60/70/85/90/95/100 percent\n";
foreach([[59,'normal',600,500],[60,'normal',300,1000],[70,'notice',60,1000],[85,'warning',60,2000],
    [90,'critical',30,2000],[95,'protection',15,2000],[100,'full',15,2000]] as [$pct,$level,$delay,$budget])
    check(array_slice(C::tier($pct*500,$p,false),0,3)===[$level,$delay,$budget],"tier $pct");
foreach([['limit'=>50001,'max_limit'=>50001],['max_limit'=>50001],['dynamic_retention'=>1],['target'=>71],['mode'=>'fail'],['retention_hours'=>23],['batch'=>501],['limit'=>'50000'],['other'=>1]] as $patch){
    try { C::validate($patch);throw new RuntimeException('bad policy accepted'); } catch(InvalidArgumentException) {}
}
seed(1,10000);
C::configure(1,['limit'=>10000]);
try { writeReport(1,10001);throw new RuntimeException('admission over capacity'); } catch(OverflowException) {}
check(writeReport(1,1)==='duplicate','full duplicate');
check(due(1)==='archived'&&hot(1)===8000&&C::view(1,8000)['draining'],'drain latch');
check(due(1)==='archived'&&hot(1)===6000&&!C::view(1,6000)['draining'],'target');
check(writeReport(1,1)==='duplicate'&&writeReport(1,10001)==='recorded','replay after recovery');
echo "PASS tier, policy, overflow, low water, duplicate and recovery\n";
seed(2,10000,30);
C::configure(2,['limit'=>10000]);
check(due(2)==='no_eligible'&&C::policy(2)['limit']===10000,'recommend only');
$view=C::view(2,10000);
check($view['eta_seconds']===0&&$view['recommended']===50000&&$view['over_budget']&&$view['alert']==='full_no_eligible','forecast');
C::configure(2,['mode'=>'auto','max_limit'=>11000]);
check(due(2)==='no_eligible'&&C::policy(2)['limit']===11000&&hot(2)===10000,'bounded expansion');
check(C::policy(1)['limit']===10000,'scope isolation');
seed(3,501);
C::configure(3,['retention_hours'=>48]);
check(due(3)==='idle'&&hot(3)===501,'retention');
C::configure(3,['retention_hours'=>24]);
DB::statement("CREATE TRIGGER xse_fail BEFORE UPDATE ON xse_native_receipts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='private-synthetic-fault'");
$prior=DB::table('xse_native_receipt_archive')->count();
check(due(3)==='failed'&&hot(3)===501&&DB::table('xse_native_receipt_archive')->count()===$prior,'transaction rollback');
DB::statement('DROP TRIGGER xse_fail');
check(C::tick(3)==='waiting'&&!str_contains(json_encode(C::view(3,501)),'private-synthetic'),'redaction and retry');
DB::table('xse_native_receipts')->where('scope_id',3)->where('report_id',sprintf('%032x',1))->update(['digest'=>str_repeat('0',64)]);
check(due(3)==='failed'&&hot(3)===501&&C::view(3,501)['failures']===2,'digest fail closed');
DB::table('xse_native_receipts')->where('scope_id',3)->update(['digest'=>hash('sha256',R::canonical(rows()))]);
DB::table('xse_native_receipts')->where('scope_id',3)->where('report_id',sprintf('%032x',1))->update(['isolated_user_ids'=>'[1]']);
$lease=Cache::lock('xse:capacity:scope:3',60);
check($lease->get()&&due(3)==='busy','worker lock');
$lease->release();
DB::table('xse_native_capacity')->where('scope_id',3)->update(['status'=>'running','next_at'=>time()-1]);
check(C::tick(3)==='archived'&&hot(3)===1&&C::view(3,1)['jobs'][1]['error_code']==='interrupted','stale job restart');
check(due(3)==='idle'&&hot(3)===1,'isolation evidence');
$views=L::capacity([1,2,3]);
check(count($views)===3&&isset($views[0]['policy'],$views[0]['jobs']),'admin capacity contract');
$slots=[Cache::lock('xse:capacity:slot:0',30),Cache::lock('xse:capacity:slot:1',30)];
check($slots[0]->get()&&$slots[1]->get()&&due(3)==='busy','global slot limit');
foreach($slots as $slot)$slot->release();
C::configure(3,['automatic'=>false]);
check(due(3)==='disabled','pause');
echo "PASS scope isolation, bounded growth, injected DB failure, digest, retry, lock, interrupted worker, held evidence\n";
function sampleWrites(int $id,int $offset,int $count): array {
    $times=[];
    for($i=0;$i<$count;$i++){
        $start=hrtime(true);
        check(writeReport($id,$offset+$i)==='recorded','load receipt');
        $times[]=(hrtime(true)-$start)/1e6;
    }
    sort($times);
    return [$times[(int)ceil(.95*$count)-1],array_sum($times)];
}
seed(4,49999);
check(Artisan::call('snell:capacity',['--scope'=>'4','--policy'=>'{"mode":"fixed","limit":50000}'])===0
    &&C::policy(4)['mode']==='fixed','CLI per scope policy');
check(Artisan::call('snell:capacity',['--scope'=>'4','--policy'=>'{"limit":45000}'])!==0,'reject unsafe shrink');
$start=microtime(true);
check(Artisan::call('schedule:test',['--name'=>'snell:capacity'])===0,'scheduler execution');
for($i=0;$i<100&&hot(4)>47999;$i++)usleep(100000);
check(hot(4)===47999,'scheduled first cycle');
$generated=0;
while(microtime(true)-$start<18){
    writeReport(4,100001+$generated++);
    usleep(80000);
}
check(C::tick(4)==='archived','scheduled delay recovery');
$elapsed=microtime(true)-$start;
$removed=49999+$generated-hot(4);
check($removed===4000&&$generated>100&&$removed>=2*$generated,'sustained catch-up');
printf("CYCLES removed=%d generated=%d wall=%.2fs\n",$removed,$generated,$elapsed);
$latencyOK=true;
check($p['limit']===50000&&$p['max_limit']===50000,'default ceiling');
seed(6,50000,5);
C::configure(6,['mode'=>'auto']);
check(due(6)==='no_eligible'&&C::policy(6)['limit']===50000,'auto at hard ceiling');
try { writeReport(6,50001);throw new RuntimeException('50001 admitted'); } catch(OverflowException) {}
check(writeReport(6,1)==='duplicate','duplicate at hard ceiling');
echo "PASS 50000 hard ceiling, auto cap, duplicate at full\n";
// The same five-second-old observational rows do not qualify. Mark a
// synthetic completed subset, retaining an isolated row and a review hold.
$recent=DB::table('xse_native_receipts')->where('scope_id',6);
(clone $recent)->where('report_id','<=',sprintf('%032x',150))->update(['charged'=>true]);
(clone $recent)->where('report_id',sprintf('%032x',1))->update(['isolated_user_ids'=>'[1]']);
DB::table('xse_native_reconciliation')->insert(['scope_id'=>6,'node_id'=>6,'report_id'=>sprintf('%032x',2),
    'digest'=>hash('sha256',R::canonical(rows())),'payload'=>R::canonical(rows()),'reason'=>'fixture',
    'state'=>'pending','created_at'=>time()]);
check(C::view(6,50000)['eligible']===148,'exclude held and observational');
try { L::archive(6,time(),50);throw new RuntimeException('manual override'); } catch(InvalidArgumentException) {}
$beforeRows=(clone $recent)->orderBy('id')->limit(152)->get()->keyBy('id');
$oldPolicy=C::policy(6);
C::configure(6,['dynamic_retention'=>false]);
check(L::archiveDue(6,50,$oldPolicy)===0&&due(6)==='no_eligible','stale job and fixed retention');
C::configure(6,['dynamic_retention'=>true]);
$bad=(clone $recent)->where('report_id',sprintf('%032x',3));
$bad->update(['settlement_effects'=>'{}','settlement_effects_digest'=>str_repeat('a',64)]);
check(due(6)==='failed'&&hot(6)===50000,'effect digest blocks emergency');
$bad->update(['settlement_effects'=>null,'settlement_effects_digest'=>null]);
DB::statement("CREATE TRIGGER reject_emergency BEFORE UPDATE ON xse_native_receipts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic'");
$archiveCount=DB::table('xse_native_receipt_archive')->count();
check(due(6)==='failed'&&hot(6)===50000&&DB::table('xse_native_receipt_archive')->count()===$archiveCount,'emergency rollback');
DB::statement('DROP TRIGGER reject_emergency');
check(due(6)==='no_eligible'&&hot(6)===49950,'release one batch then enforce five minutes');
$view=C::view(6,49950);
check($view['retention_seconds']===300&&$view['jobs'][0]['retention_seconds']===0&&$view['jobs'][0]['moved']===50,'audit cutoff change');
foreach((clone $recent)->orderBy('id')->limit(152)->get() as $row){
    $prior=$beforeRows[$row->id];
    check($row->digest===$prior->digest&&$row->report_id===$prior->report_id&&L::verifiedPayload($row)===$prior->payload,'evidence intact');
    if(in_array($row->report_id,[sprintf('%032x',1),sprintf('%032x',2)],true))check(!$row->archived_at,'hold preserved');
}
check(writeReport(6,50001)==='recorded'&&writeReport(6,50001)==='duplicate','automatic readmission');
echo "PASS emergency holds, disabled policy, stale worker, effects digest, rollback, 50000 -> 49950 -> 49951 and exact replay\n";
foreach([48000] as $count){
    $id=7;
    seed($id,$count,1800);
    DB::table('xse_native_receipts')->where('scope_id',$id)->where('report_id','<>',sprintf('%032x',1))->update(['charged'=>true]);
    C::configure($id,['limit'=>50000,'max_limit'=>50000,'mode'=>'fixed']);
    sampleWrites($id,$count+1,10);
    [$base]=sampleWrites($id,$count+11,100);
    $start=microtime(true);
    $worker=proc_open([PHP_BINARY,__FILE__,'worker',(string)$id],[1=>['pipe','w']],$pipes);
    [$loaded,$ms]=sampleWrites($id,$count+111,100);
    $status=trim(stream_get_contents($pipes[1]));
    check(proc_close($worker)===0&&$status==='archived','worker');
    $elapsed=microtime(true)-$start;
    $after=hot($id);
    $moved=$count+210-$after;
    $speed=$moved/$elapsed;
    $rate=100000/$ms;
    printf("LOAD hot=%d moved=%d wall=%.3fs effective=%.1f/s writer=%.1f/s base_p95=%.2fms concurrent_p95=%.2fms delta=%.1f%%\n",
        $count,$moved,$elapsed,$speed,$rate,$base,$loaded,100*($loaded/$base-1));
    check($moved===2000&&$speed>=2*$rate,'capacity throughput');
    check(writeReport($id,1)==='duplicate','observational replay');
    check(DB::table('xse_native_receipts')->where('scope_id',$id)->where('report_id',sprintf('%032x',2))->value('archived_at')>0,'young charged payload moved');
    $bad=DB::selectOne("SELECT COUNT(*) n FROM xse_native_receipts r LEFT JOIN xse_native_receipt_archive a ON a.receipt_id=r.id
        WHERE r.scope_id=? AND (r.digest<>SHA2(IF(r.archived_at=0,r.payload,a.payload),256)
        OR (r.archived_at>0 AND (a.receipt_id IS NULL OR r.payload<>'')) OR (r.archived_at=0 AND a.receipt_id IS NOT NULL))",[$id]);
    check(!$bad->n&&DB::table('xse_native_receipts')->where('scope_id',$id)->count()===$count+210,'whole ledger');
    $latencyOK=$latencyOK&&$loaded<=$base*1.2;
}
foreach([100000,250000,500000] as $count){
    $id=intdiv($count,10000);
    seed($id,$count);
    DB::table('xse_native_capacity')->insert(['scope_id'=>$id,'policy'=>json_encode(['limit'=>100000,'max_limit'=>500000])]);
    check(C::policy($id)['limit']===50000&&C::policy($id)['max_limit']===50000,'legacy ceiling clamp');
    try { writeReport($id,$count+1);throw new RuntimeException('over-limit admitted'); } catch(OverflowException) {}
    check(writeReport($id,1)==='duplicate','legacy duplicate');
    check(due($id)==='archived'&&hot($id)===$count-2000,'legacy safe draining');
    check(DB::table('xse_native_receipts')->where('scope_id',$id)->count()===$count,'retained legacy records');
    echo "PASS backlog=$count cap=50000 moved=2000 admitted=0\n";
}
check($latencyOK,'p95 overhead');
echo "PASS capacity UAT\n";
