<?php
declare(strict_types=1);
// Use actual pinned Xboard core schema in an isolated, empty CI database.
// Never accept a general production DSN.
require $argv[1].'/vendor/autoload.php';
use App\Models\Server;
use App\Services\ServerService;
use App\Services\Plugin\HookManager;
use App\SnellExtension\NativeBilling;
use App\SnellExtension\NativeBillingMode;
use App\SnellExtension\NativeReceipt;
use App\SnellExtension\NativeLedger;
use App\SnellExtension\NativeProductMachine;
use App\SnellExtension\NativeQuotaBridge;
use App\SnellExtension\NativeReconciliation;
use App\SnellExtension\NativeHistoricalReview;
use App\SnellExtension\NativePeriodFence;
use App\SnellExtension\NativeResetBarrier;
use App\SnellExtension\NativeQuotaReservation;
use App\SnellExtension\NativeWatchState;
use App\SnellExtension\NativeQuotaRecovery;
use App\SnellExtension\NativeBillingPeriodConflict;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;

$driver=$argv[2]??'sqlite';
if(!in_array($driver,['sqlite','mysql'],true))throw new RuntimeException('Unsupported test driver');
$c=new class extends Container {
    public function abort($code,$message='',$headers=[]){throw new Symfony\Component\HttpKernel\Exception\HttpException($code,$message);}
};
Container::setInstance($c);$c->instance('app',$c);Facade::setFacadeApplication($c);
$config=new Repository(['database'=>['default'=>$driver],'snell-extension'=>['billing_mode'=>'strict','native_billing_preview'=>true,'native_billing_users'=>'1,2']]);
$c->instance('config',$config);
$db=new Manager($c);
$db->addConnection($driver==='sqlite'?['driver'=>'sqlite','database'=>':memory:','prefix'=>'']:[
    'driver'=>'mysql','host'=>'127.0.0.1','port'=>3306,'database'=>'xse_billing_ci','username'=>'xse_ci','password'=>getenv('XSE_CI_MYSQL_PASSWORD'),'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','strict'=>true,'prefix'=>''
]);
$db->setAsGlobal();$db->bootEloquent();
DB::swap($db->getDatabaseManager());Schema::swap($db->schema());
if($driver==='mysql'){
    if(count(DB::select('SHOW TABLES'))!==0)throw new RuntimeException('Expected empty CI database');
    $version=(string)DB::selectOne('SELECT VERSION() AS server_version')->server_version;
    $expected=getenv('XSE_CI_DB_EXPECTED');
    if($expected!==false&&$expected!==''){
        $match=match($expected){
            'mysql-5.7.44'=>preg_match('/^5\.7\.44(?:$|[-+])/D',$version)&&stripos($version,'MariaDB')===false,
            'mysql-8.0'=>preg_match('/^8\.0\.\d+(?:$|[-+])/D',$version)&&stripos($version,'MariaDB')===false,
            'mariadb-10.7.3'=>preg_match('/^10\.7\.3(?:$|[-+])/D',$version)&&stripos($version,'MariaDB')!==false,
            'mariadb-11.4.14'=>preg_match('/^11\.4\.14(?:$|[-+])/D',$version)&&stripos($version,'MariaDB')!==false,
            default=>false,
        };
        if(!$match)throw new RuntimeException("Wrong database engine/version: expected $expected, got $version");
    }
    echo "INFO database PDO=mysql server_version=$version expected=$expected\n";
}else{
    echo "INFO database PDO=sqlite server_version=".DB::selectOne('SELECT sqlite_version() AS server_version')->server_version."\n";
}
$migration=require $argv[1].'/database/migrations/2023_03_19_000000_create_v2_tables.php';$migration->up();
$serverMigration=require $argv[1].'/database/migrations/2025_01_05_131425_create_v2_server_table.php';$serverMigration->up();
$trafficMigration=require $argv[1].'/database/migrations/2026_03_28_161536_add_traffic_fields_to_servers.php';$trafficMigration->up();
// Add only fields from later upstream migrations needed by this fixture.
// Avoid unrelated Artisan backfill jobs in the isolated test harness.
Schema::table('v2_user',function(Blueprint $t){$t->integer('device_limit')->nullable();$t->integer('reset_count')->default(0);$t->integer('last_reset_at')->nullable();});
Schema::table('v2_server',function(Blueprint $t){$t->boolean('enabled')->default(false);$t->integer('machine_id')->nullable();$t->boolean('rate_time_enable')->default(false);$t->text('rate_time_ranges')->nullable();});
foreach(['2026_12_01_000002_create_xse_native_tables.php','2026_12_01_000003_create_xse_billing_tables.php','2026_12_01_000004_add_xse_period_hash.php','2026_12_01_000005_archive_xse_receipts.php','2026_12_01_000006_create_xse_reconciliation.php','2026_12_02_000007_add_xse_isolated_outcomes.php','2026_12_02_000008_create_xse_reconciliation_decisions.php','2026_12_02_000009_create_xse_period_fences.php','2026_12_02_000010_create_xse_reset_barriers.php','2026_12_02_000011_create_xse_quota_reservations.php','2026_12_02_000012_bind_xse_quota_instance.php','2026_12_02_000013_create_xse_quota_handoffs.php','2026_12_02_000014_index_xse_quota_recovery.php','2026_12_02_000015_add_xse_settlement_effects.php','2026_12_02_000016_add_xse_review_effects.php','2026_12_29_000033_create_xse_capacity.php','2026_12_30_000034_create_xse_receipt_reserve.php'] as $p){$m=require $argv[1].'/database/migrations/'.$p;$m->up();}
function check($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(callable $fn,string $label){try{$fn();throw new RuntimeException('Accepted '.$label);}catch(DomainException $e){echo "PASS rejected $label\n";}}
function totals(int $id):array{$u=DB::table('v2_user')->where('id',$id)->first();return [(int)$u->u,(int)$u->d];}
$now=time();
foreach([1,2,3] as $id)DB::table('v2_user')->insert(['id'=>$id,'email'=>"fixture$id@example.invalid",'password'=>str_repeat('x',60),'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$id),'token'=>str_repeat('a',32),'group_id'=>9,'plan_id'=>1,'expired_at'=>$now+3600,'transfer_enable'=>100,'created_at'=>$now,'updated_at'=>$now]);
foreach([11=>1,12=>2] as $id=>$scope){
    DB::table('xse_native_scopes')->insert(['id'=>$scope,'name'=>'fixture','kind'=>'node','token_hash'=>hash('sha256',(string)$scope),'enabled'=>true]);
    $n=new Server();$n->id=$id;$n->name='fixture';$n->type='snell';$n->host='localhost';$n->port=(string)(42000+$id);$n->server_port=42000+$id;
    $n->group_ids=['9'];$n->rate='2.00';$n->show=false;$n->enabled=false;$n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];$n->saveQuietly();
    DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>$scope,'endpoint_hash'=>hash('sha256',(string)$id),'derivation_key_enc'=>'fixture','enabled'=>true,'billing_enabled'=>true]);
}
function locked(int $scope,callable $fn){return DB::transaction(function()use($scope,$fn){DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first();return $fn();},3);}
function grants(int $node,int $scope):array{return locked($scope,function()use($node){
    $n=Server::findOrFail($node);$b=DB::table('xse_native_nodes')->where('node_id',$node)->first();
    $u=ServerService::getAvailableUsers($n)->map(fn($u)=>(array)$u)->sortBy('id')->values()->all();
    return array_column(NativeBilling::issueLocked($b,$n,$u),'grant_id','id');
});}
function settle(int $scope,int $node,string $id,array $rows,array $grants):array{return locked($scope,fn()=>NativeBilling::settleLocked($scope,$node,$id,$rows,$grants));}
// Fresh compatible profile, rollback before strict fixture.
$config->set('snell-extension.billing_mode','native_compatible');
check(!NativeBillingMode::assertConfiguration(),'native-compatible profile contract');
$config->set('snell-extension.native_quota_reservation',true);
reject(fn()=>grants(11,1),'strict flags in compatible mode');
$config->set('snell-extension.native_quota_reservation',false);
reject(fn()=>NativePeriodFence::install(),'compatible trigger installation');
$config->set('snell-extension.billing_mode','invalid');
reject(fn()=>grants(11,1),'unknown billing profile');
$config->set('snell-extension.billing_mode','native_compatible');
$filter=function($value){throw new RuntimeException('Unsupported traffic hook must never run in settlement');};
foreach(['traffic.process.before','traffic.before_process'] as $hook){
    HookManager::registerFilter($hook,$filter);
    reject(fn()=>grants(11,1),'compatible refuses unreviewed '.$hook);
    HookManager::remove($hook,$filter);
}
DB::table('v2_server')->where('id',11)->update(['rate_time_enable'=>true]);
reject(fn()=>grants(11,1),'time-rate unsupported until adapter acceptance');
DB::table('v2_server')->where('id',11)->update(['rate_time_enable'=>false]);
if(defined('XSE_HA_CONTROLLER_FIXTURE') && XSE_HA_CONTROLLER_FIXTURE===true){
    require __DIR__.'/ha_settlement_fixture.php';
    DB::beginTransaction();
    try{\App\SnellExtension\haSettlementContract();}
    finally{DB::rollBack();}
    check(totals(1)===[0,0],'HA fixture rolled back');
    return;
}
try{DB::transaction(function(){
    $cg=grants(11,1);
    check(count($cg)===2,'compatible native entitlement');
    $r=settle(1,11,str_repeat('9',32),[['user_id'=>1,'upload'=>3,'download'=>5]],[1=>$cg[1]]);
    check($r['charged']&&totals(1)===[6,10],'compatible transactional debit');
    check(DB::table('xse_native_period_fences')->count()===0&&DB::table('xse_native_reset_barriers')->count()===0&&
        DB::table('xse_native_quota_reservations')->count()===0,'compatible billing does not mutate strict state');
    throw new RuntimeException('compat fixture rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='compat fixture rollback')throw $e;}
check(totals(1)===[0,0]&&DB::table('xse_native_receipts')->count()===0,'compatible fixture rollback');
// Strict-only target/handoff tables are not runtime dependencies of
// fresh compatible billing, observation or the native watch fingerprint.
Schema::rename('xse_native_reset_targets','xse_ci_hidden_reset_targets');
Schema::rename('xse_native_quota_handoffs','xse_ci_hidden_quota_handoffs');
try{
    $config->set('app.debug',false);$config->set('snell-extension.native_preview',true);$config->set('snell-extension.native_watch',true);
    try{DB::transaction(function(){
        $g=grants(11,1);
        check(count($g)===2,'compatible admission without strict execution tables');
        check(NativeWatchState::inspect(hash('sha256','1'),11)['node_id']===11,'compatible watch without strict execution tables');
        $r=settle(1,11,str_repeat('9',32),[['user_id'=>1,'upload'=>1,'download'=>1]],[1=>$g[1]]);
        check($r['charged']&&totals(1)===[2,2],'compatible debit without strict execution tables');
        throw new RuntimeException('dependency fixture rollback');
    });}catch(RuntimeException $e){if($e->getMessage()!=='dependency fixture rollback')throw $e;}
}finally{
    $config->set('snell-extension.native_watch',false);
    Schema::rename('xse_ci_hidden_reset_targets','xse_native_reset_targets');
    Schema::rename('xse_ci_hidden_quota_handoffs','xse_native_quota_handoffs');
}
// Independent enhanced-compatible fixture, no changes survive into strict tests.
try{DB::transaction(function()use($config){
    $config->set('snell-extension.native_time_rate',true);
    $config->set('snell-extension.native_billing_isolation',true);
    $n=Server::findOrFail(11);$n->rate_time_enable=true;
    $n->rate_time_ranges=[['start'=>'08:00','end'=>'09:59','rate'=>3]];$n->saveQuietly();
    \Illuminate\Support\Carbon::setTestNow('2026-12-02 08:30:00');
    $g=grants(11,1);$r=[['user_id'=>1,'upload'=>2,'download'=>3]];
    $first=settle(1,11,str_repeat('8',32),$r,[1=>$g[1]]);
    check($first['charged']&&totals(1)===[6,9],'native time rate first processing uses active range');
    \Illuminate\Support\Carbon::setTestNow('2026-12-02 10:00:00');
    check(grants(11,1)===$g,'time boundary does not rotate grant or transport');
    check(settle(1,11,str_repeat('8',32),$r,[1=>$g[1]])['status']==='duplicate'&&totals(1)===[6,9],'lost ACK after rate boundary does not reprice');
    settle(1,11,str_repeat('7',32),$r,[1=>$g[1]]);
    check(totals(1)===[10,15],'next report uses native fallback rate');
    $detail=NativeLedger::detail(1,str_repeat('8',32));
    check($detail['settlement_effects']['native_rate_units']===300&&$detail['settlement_effects']['applied_rate_units']===300&&
        $detail['rows'][0]['upload']===2,'raw digest and applied time-rate evidence retained');
    $n->rate_time_ranges=[['start'=>'08:00','end'=>'09:59','rate'=>4]];$n->saveQuietly();
    $next=grants(11,1);
    check($next[1]!==$g[1],'schedule edit changes policy grant');
    $old=locked(1,fn()=>NativeBilling::settleLocked(1,11,str_repeat('6',32),$r,[1=>$g[1]],true));
    check($old['status']==='isolated'&&totals(1)===[10,15],'stale schedule report isolated, no wrong repricing');
    $config->set('snell-extension.native_historical_review',true);
    $evidence=NativeReconciliation::detail(1,str_repeat('6',32));
    $approved=['policy_hash'=>$evidence['review_policies'][$g[1]]['policy_hash'],'rate_units'=>300,'upload'=>4,'download'=>3];
    $day=date('Y-m-d');$prior=NativeBilling::monthly('user',1,time());$nodePrior=NativeBilling::monthly('server',11,time());
    reject(fn()=>NativeHistoricalReview::resolve(1,str_repeat('6',32),1,$old['digest'],'historical',$day,'reviewed schedule',99),'enhanced history cannot infer fixed rate');
    reject(fn()=>NativeHistoricalReview::resolve(1,str_repeat('6',32),1,$old['digest'],'adjusted',$day,'wrong policy',99,array_replace($approved,['policy_hash'=>str_repeat('0',64)])),'adjustment binds original policy hash');
    $decision=NativeHistoricalReview::resolve(1,str_repeat('6',32),1,$old['digest'],'adjusted',$day,'reviewed transformed bytes and rate',99,$approved);
    check((int)$decision['raw_upload']===2&&(int)$decision['raw_download']===3&&(int)$decision['rate_units']===300&&
        (int)$decision['weighted_upload']===12&&(int)$decision['weighted_download']===9&&totals(1)===[10,15],
        'enhanced reviewed adjustment preserves raw evidence and current quota');
    check(NativeBilling::monthly('user',1,time())===['upload'=>$prior['upload']+12,'download'=>$prior['download']+9]&&
        NativeBilling::monthly('server',11,time())===['upload'=>$nodePrior['upload']+4,'download'=>$nodePrior['download']+3],
        'enhanced adjusted history posts approved weighted and transformed stats');
    $repeat=NativeHistoricalReview::resolve(1,str_repeat('6',32),1,$old['digest'],'adjusted',$day,'reviewed transformed bytes and rate',99,$approved);
    check((int)$repeat['id']===(int)$decision['id']&&NativeReconciliation::detail(1,str_repeat('6',32))['state']==='resolved','reviewed adjustment exact replay idempotent');
    reject(fn()=>NativeHistoricalReview::resolve(1,str_repeat('6',32),1,$old['digest'],'adjusted',$day,'reviewed transformed bytes and rate',99,array_replace($approved,['upload'=>5])),'reviewed adjustment immutable');
    $config->set('snell-extension.native_historical_review',false);
    $n->rate_time_enable=false;$n->saveQuietly();
    $config->set('snell-extension.native_traffic_filters',true);
    $config->set('snell-extension.native_filter_revision',str_repeat('a',64));
    $calls=[];
    $firstHook=function($tuple)use(&$calls){$calls[]='modern';$tuple[2][1][0]*=2;return $tuple;};
    $legacy=function($tuple)use(&$calls){$calls[]='legacy';$tuple[0]['rate']=4;return $tuple;};
    HookManager::registerFilter('traffic.process.before',$firstHook);
    HookManager::registerFilter('traffic.before_process',$legacy);
    try{
        $pg=grants(11,1);
        reject(fn()=>settle(1,11,str_repeat('5',32),$r,[1=>str_repeat('f',64)]),'unbound report before filters');
        check($calls===[],'unknown grant does not execute traffic hooks');
        settle(1,11,str_repeat('4',32),$r,[1=>$pg[1]]);
        check($calls===['modern','legacy']&&totals(1)===[26,27],'native filter order and transformed transactional debit');
        settle(1,11,str_repeat('4',32),$r,[1=>$pg[1]]);
        check(count($calls)===2,'duplicate receipt does not invoke plugins again');
        $effect=NativeLedger::detail(1,str_repeat('4',32))['settlement_effects'];
        check($effect['applied_rate_units']===400&&$effect['rows'][0]['upload']===4&&$effect['rows'][0]['weighted_upload']===16,'transformed bytes and applied rate audited');
        $audit=locked(1,fn()=>\App\SnellExtension\NativeBillingAudit::inspectLocked(1,[11],date('Y-m')));
        $an=$audit['nodes'][0];
        check($audit['status']==='balanced'&&$an['receipt_upload']===8&&$an['receipt_download']===9&&
            $an['review_upload']===4&&$an['review_download']===3&&$an['expected_upload']===12&&$an['expected_download']===12&&
            $an['receipt_counts']['charged_full']===3&&$an['receipt_counts']['isolated_only']===1&&count($calls)===2,
            'R2.4 transformed receipt and adjusted historical review agree with native node counters without rerunning plugins');
        $bad=function($tuple){$tuple[2][3]=[1,1];return $tuple;};
        HookManager::registerFilter('traffic.before_process',$bad,30);
        $config->set('snell-extension.native_filter_revision',str_repeat('b',64));
        try{
            $bg=grants(11,1);
            reject(fn()=>settle(1,11,str_repeat('3',32),$r,[1=>$bg[1]]),'plugin cannot redirect traffic to another user');
            check(totals(1)===[26,27]&&totals(3)===[0,0],'malformed transform leaves balances untouched');
        }finally{HookManager::remove('traffic.before_process',$bad,30);}
    }finally{
        HookManager::remove('traffic.process.before',$firstHook);
        HookManager::remove('traffic.before_process',$legacy);
    }
    throw new RuntimeException('enhanced fixture rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='enhanced fixture rollback')throw $e;}
finally{
    \Illuminate\Support\Carbon::setTestNow();
    foreach(['native_time_rate','native_traffic_filters','native_billing_isolation','native_historical_review'] as $flag)$config->set('snell-extension.'.$flag,false);
    $config->set('snell-extension.native_filter_revision','');
}
check(totals(1)===[0,0]&&DB::table('xse_native_receipts')->count()===0,'enhanced fixture rollback');
$config->set('snell-extension.billing_mode','strict');
$g=grants(11,1);$g2=grants(12,2);
check(count($g)===2&&$g[1]!==$g2[1]&&grants(11,1)===$g,'native eligible grants, allowlist and scope isolation');
if($driver==='mysql'){
    // Verify the real server rejects a nontransactional participant before
    // any debit. This ALTER is confined to the disposable CI database.
    DB::statement('ALTER TABLE xse_native_quota_pending ENGINE=MyISAM');
    reject(fn()=>grants(11,1),'nontransactional billing table');
    DB::statement('ALTER TABLE xse_native_quota_pending ENGINE=InnoDB');
    check(grants(11,1)===$g,'InnoDB restored and grants unchanged');
}
$a=['user_id'=>1,'upload'=>3,'download'=>9];$b=['user_id'=>2,'upload'=>7,'download'=>19];
$report=str_repeat('b',32);
$first=settle(1,11,$report,[$b,$a],$g);
$retry=settle(1,11,$report,[$a,$b],$g);
check($first['charged']&&$retry['status']==='duplicate'&&$retry['digest']===$first['digest']&&totals(1)===[6,18]&&totals(2)===[14,38],'weighted debit and lost ACK identical retry');
check(NativeBilling::monthly('user',1,$now)===['upload'=>6,'download'=>18]&&NativeBilling::monthly('server',11,$now)===['upload'=>10,'download'=>28],'daily native stats and monthly rollup');
if($driver==='mysql'){
    DB::statement("CREATE TRIGGER xse_reserve_fault BEFORE INSERT ON xse_native_receipt_reserve FOR EACH ROW
        BEGIN IF @reserve_fault=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='reserve fault'; END IF; END");
}
// Replay a real two-user debit while the scope is full and immediately
// after emergency archival. Roll back only the synthetic pressure fixture.
$config->set('snell-extension.capacity_v2',true);
DB::beginTransaction();
try {
    $original=NativeLedger::detail(1,$report);
    $grantsH=[1=>$original['rows'][0]['grant_id'],2=>$original['rows'][1]['grant_id']];
    $priorH=[totals(1),totals(2)];
    $scopeH=DB::table('xse_native_receipts')->where('scope_id',1);
    (clone $scopeH)->update(['received_at'=>time()]);
    (clone $scopeH)->where('report_id',$report)->update(['received_at'=>time()-1]);
    $leftH=10000-(clone $scopeH)->count();
    $payloadH=NativeReceipt::canonical([$a]);
    for($k=0;$k<$leftH;$k+=100){
        $fillH=[];
        for($j=$k;$j<min($leftH,$k+100);$j++){
            $fillH[]=['scope_id'=>1,'node_id'=>11,'report_id'=>md5("pressure-fixture-$j"),'received_at'=>time(),
                'payload'=>$payloadH,'digest'=>hash('sha256',$payloadH),'charged'=>false];
        }
        DB::table('xse_native_receipts')->insert($fillH);
    }
    $policyH=\App\SnellExtension\NativeCapacity::configure(1,['limit'=>10000]);
    check(settle(1,11,$report,[$a,$b],$grantsH)['status']==='duplicate','full charged replay before archival');
    try {
        settle(1,11,md5('full-next-report'),[$a,$b],$grantsH);
        throw new RuntimeException('full scope accepted new debit');
    } catch(OverflowException) {}
    // The reserve is a second destination for committed evidence, not a
    // second debit. Exercise real quota/counter updates and a lost ACK.
    DB::beginTransaction();
    try {
        $config->set('snell-reserve.enabled',true);
        $reserveId=md5('reserve-full-paid');
        if($driver==='mysql'){
            DB::statement('SET @reserve_fault=1');
            try {
                settle(1,11,$reserveId,[$a,$b],$grantsH);
                throw new RuntimeException('reserve insert fault accepted');
            } catch(\Illuminate\Database\QueryException) {
                DB::statement('SET @reserve_fault=0');
            }
            check([totals(1),totals(2)]===$priorH&&!(clone $scopeH)->where('report_id',$reserveId)->exists()
                &&NativeBilling::monthly('server',11,$now)===['upload'=>10,'download'=>28],
                'failed reserve write rolls back identity, two balances and stats');
        }
        $recorded=settle(1,11,$reserveId,[$a,$b],$grantsH);
        check($recorded['status']==='recorded'&&$recorded['charged']===true&&
            (clone $scopeH)->where('archived_at',0)->count()===10000,'reserve keeps hot ceiling');
        $usage=\App\SnellExtension\NativeReceiptReserve::usage(1);
        check($usage['rows']===1&&$usage['bytes']>0&&\App\SnellExtension\NativeReceiptReserve::usage(2)['rows']===0,'reserve isolated by scope');
        $config->set('snell-reserve.enabled',false);
        $replay=settle(1,11,$reserveId,[$a,$b],$grantsH);
        check($replay['status']==='duplicate'&&$replay['digest']===$recorded['digest']&&
            totals(1)===[12,36]&&totals(2)===[28,76],'reserve lost ACK and disabled-write replay debit once');
        reject(fn()=>settle(1,11,$reserveId,[array_replace($a,['upload'=>4]),$b],$grantsH),'reserve changed digest');
        $detailI=NativeLedger::detail(1,$reserveId);
        check($detailI['rows']===$original['rows']&&$detailI['charged'],'reserve audit payload');
        $config->set('snell-reserve.enabled',true);
        $reserveTable=DB::table('xse_native_receipt_reserve');
        $storedI=(clone $reserveTable)->first();
        DB::beginTransaction();
        try {
            for($j=1;$j<2000;$j+=100){
                $batchI=[];
                for($k=$j;$k<min($j+100,2000);$k++)$batchI[]=['scope_id'=>1,'receipt_id'=>9000000+$k,
                    'payload'=>'[]','payload_bytes'=>2,'archived_at'=>$now];
                DB::table('xse_native_receipt_reserve')->insert($batchI);
            }
            try { settle(1,11,md5('reserve-over-rows'),[$a,$b],$grantsH);throw new RuntimeException('row cap bypass'); }
            catch(OverflowException) {}
            check(totals(1)===[12,36]&&totals(2)===[28,76]&&settle(1,11,$reserveId,[$a,$b],$grantsH)['status']==='duplicate',
                'reserve row cap rejects new debit and allows duplicate');
        } finally { DB::rollBack(); }
        (clone $reserveTable)->update(['payload_bytes'=>67108864]);
        try { settle(1,11,md5('reserve-over-bytes'),[$a,$b],$grantsH);throw new RuntimeException('byte cap bypass'); }
        catch(OverflowException) {}
        check(totals(1)===[12,36]&&totals(2)===[28,76],'reserve byte cap preserves balances');
        (clone $reserveTable)->update(['payload_bytes'=>$storedI->payload_bytes,'payload'=>'[]']);
        reject(fn()=>settle(1,11,$reserveId,[$a,$b],$grantsH),'reserve corrupt evidence on replay');
        reject(fn()=>\App\SnellExtension\NativeReceiptReserve::drain(1),'reserve corrupt evidence on drain');
        (clone $reserveTable)->update(['payload'=>$storedI->payload]);
        check(\App\SnellExtension\NativeReceiptReserve::drain(1)===1&&
            \App\SnellExtension\NativeReceiptReserve::drain(1)===0,'reserve idempotent drain');
        check(NativeLedger::detail(1,$reserveId)===$detailI&&settle(1,11,$reserveId,[$a,$b],$grantsH)['status']==='duplicate'
            &&totals(1)===[12,36]&&totals(2)===[28,76],'reserve after drain unchanged debit and audit');
    } finally {
        DB::rollBack();
        $config->set('snell-reserve.enabled',false);
    }
    check(NativeLedger::archiveDue(1,1,$policyH)===1,'urgent paid receipt archived');
    $archivedH=NativeLedger::detail(1,$report);
    check($archivedH['archived_at']>0&&$archivedH['digest']===$original['digest']&&$archivedH['rows']===$original['rows'],'immediate receipt audit');
    check(settle(1,11,$report,[$a,$b],$grantsH)['status']==='duplicate','emergency lost ACK exact replay');
    reject(fn()=>settle(1,11,$report,[array_replace($a,['upload'=>4]),$b],$grantsH),'emergency digest conflict');
    check([totals(1),totals(2)]===$priorH,'full rejection and emergency replay preserve both balances');
    $nextH=settle(1,11,md5('full-next-report'),[$a,$b],$grantsH);
    $againH=settle(1,11,md5('full-next-report'),[$a,$b],$grantsH);
    check($nextH['status']==='recorded'&&$againH['status']==='duplicate'&&totals(1)===[12,36]&&totals(2)===[28,76],
        'previously refused two-user report charged exactly once after capacity returns');
    check(NativeBilling::monthly('user',1,$now)===['upload'=>12,'download'=>36]
        &&NativeBilling::monthly('server',11,$now)===['upload'=>20,'download'=>56],'emergency recovery native rollup exact');
} finally {
    DB::rollBack();
    $config->set('snell-extension.capacity_v2',false);
}
if($driver==='mysql')DB::statement('DROP TRIGGER xse_reserve_fault');
$auditMonth=date('Y-m',$now);
$ref=['node_id'=>11,'report_id'=>$report,'digest'=>$first['digest']];
$audit=fn(array $refs=[])=>locked(1,fn()=>\App\SnellExtension\NativeBillingAudit::inspectLocked(1,[11],$auditMonth,$refs));
$view=$audit([$ref]);
check($view['status']==='balanced'&&$view['nodes'][0]['receipt_upload']===10&&$view['nodes'][0]['receipt_download']===28&&
    $view['pending_reports'][0]['status']==='committed_charged'&&$view['nodes'][0]['receipt_counts']['total']===1,'R2.4 native receipt exactly once and pending ACK identity');
check($audit([array_replace($ref,['digest'=>str_repeat('0',64)])])['pending_reports'][0]['status']==='identity_conflict','R2.4 conflicting pending digest');
check($audit([array_replace($ref,['report_id'=>str_repeat('0',32)])])['status']==='incomplete','R2.4 absent pending receipt is incomplete');
try{DB::transaction(function()use($audit,$ref,$report,$a,$b,$g){
    $row=DB::table('xse_native_receipts')->where('scope_id',1)->where('report_id',$report)->first();$archived=time();
    DB::table('xse_native_receipts')->where('id',$row->id)->update(['payload'=>'[]']);
    reject(fn()=>settle(1,11,$report,[$a,$b],$g),'lost ACK with corrupt hot receipt');
    DB::table('xse_native_receipt_archive')->insert(['receipt_id'=>$row->id,'payload'=>$row->payload,'archived_at'=>$archived]);
    DB::table('xse_native_receipts')->where('id',$row->id)->update(['payload'=>'','archived_at'=>$archived]);
    check(settle(1,11,$report,[$a,$b],$g)['status']==='duplicate'&&totals(1)===[6,18]&&totals(2)===[14,38],'archived lost ACK replay leaves debits unchanged');
    $v=$audit([$ref]);
    check($v['status']==='balanced'&&$v['nodes'][0]['receipt_counts']['archived']===1&&$v['pending_reports'][0]['archived'],'R2.4 archived receipt still reconciles');
    DB::table('v2_stat_server')->where('server_id',11)->increment('u',1);
    $v=$audit();
    check($v['status']==='mismatch'&&$v['nodes'][0]['difference_upload']===1,'R2.4 native counter mismatch detected');
    DB::table('xse_native_receipt_archive')->where('receipt_id',$row->id)->update(['payload'=>'[]']);
    reject(fn()=>settle(1,11,$report,[$a,$b],$g),'lost ACK with corrupt archived receipt');
    $v=$audit([$ref]);
    check($v['status']==='incomplete'&&!$v['nodes'][0]['evidence_complete']&&$v['pending_reports'][0]['status']==='evidence_incomplete','R2.4 corrupt archive fails closed');
    DB::table('xse_native_receipt_archive')->where('receipt_id',$row->id)->delete();
    reject(fn()=>settle(1,11,$report,[$a,$b],$g),'lost ACK with missing archived receipt');
    check($audit()['status']==='incomplete','R2.4 missing archive fails closed');
    throw new RuntimeException('audit fixture rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='audit fixture rollback')throw $e;}
check($audit([$ref])===$view&&totals(1)===[6,18]&&totals(2)===[14,38],'R2.4 audit read-only and fixture rollback');
$n=DB::table('v2_server')->where('id',11)->first();check([(int)$n->u,(int)$n->d]===[10,28]&&DB::table('xse_native_quota_pending')->count()===2,'raw node totals and durable quota markers');
reject(fn()=>settle(1,11,$report,[array_replace($a,['upload'=>4]),$b],$g),'same ID changed body');
reject(fn()=>settle(1,11,str_repeat('c',32),[$a],[1=>$g2[1]]),'foreign grant');
reject(fn()=>settle(1,11,str_repeat('d',32),[$a,$b],[1=>$g[1],2=>str_repeat('f',64)]),'second-row failure');
check(totals(1)===[6,18]&&totals(2)===[14,38]&&DB::table('xse_native_receipts')->count()===1&&NativeBilling::monthly('server',11,$now)===['upload'=>10,'download'=>28],'rollback of prior row, stats, marker and receipt');
DB::table('v2_user')->where('id',2)->update(['reset_count'=>1,'last_reset_at'=>$now,'u'=>0,'d'=>0]);
reject(fn()=>settle(1,11,str_repeat('e',32),[$b],[2=>$g[2]]),'old quota epoch');
check(totals(2)===[0,0],'no debit into new quota period');
$obs=str_repeat('a',32);locked(1,fn()=>NativeReceipt::recordLocked(1,11,$obs,[$a]));
reject(fn()=>settle(1,11,$obs,[$a],[1=>$g[1]]),'observational report conversion');
reject(fn()=>locked(1,fn()=>NativeReceipt::recordLocked(1,11,$report,[$a,$b])),'charged report conversion');
settle(2,12,str_repeat('1',32),[['user_id'=>1,'upload'=>38,'download'=>0]],[1=>$g2[1]]);
check(totals(1)===[82,18]&&!isset(grants(11,1)[1])&&!isset(grants(12,2)[1]),'shared quota deduction makes both node snapshots deny exhausted user');
// Laravel Blueprint decimal defaults depend on framework version.
// Inspect actual schema, then deliberately exercise the incompatible
// legacy precision in the disposable database before restoring two digits.
DB::table('v2_server')->where('id',11)->update(['rate'=>'1.25']);
if($driver==='mysql'){
    $scale=(int)DB::selectOne("SELECT NUMERIC_SCALE AS scale_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='v2_stat_user' AND COLUMN_NAME='server_rate'")->scale_value;
    echo "INFO pinned MySQL native stat rate scale=$scale\n";
    if($scale>=2){check(isset(grants(11,1)[2]),'native fractional stat rate supported');}
    DB::statement('ALTER TABLE v2_stat_user MODIFY server_rate DECIMAL(10,0) NOT NULL');
    reject(fn()=>grants(11,1),'legacy MySQL stat rate precision');
    DB::statement('ALTER TABLE v2_stat_user MODIFY server_rate DECIMAL(10,2) NOT NULL');
}
$ng=grants(11,1);
foreach(['2','3','4','5'] as $hex)settle(1,11,str_repeat($hex,32),[['user_id'=>2,'upload'=>1,'download'=>1]],[2=>$ng[2]]);
check(totals(2)===[5,5],'fractional byte carry across reports');
check(NativeBilling::monthly('user',2,$now)===['upload'=>19,'download'=>43],'weighted historical statistics preserved across quota reset');
$config->set('snell-extension.native_billing_preview',false);
reject(fn()=>settle(1,11,str_repeat('6',32),[['user_id'=>2,'upload'=>1,'download'=>0]],[2=>$ng[2]]),'disabled billing gate');
$config->set('snell-extension.native_billing_preview',true);
$m=require $argv[1].'/database/migrations/2026_12_01_000003_create_xse_billing_tables.php';
try{$m->down();throw new RuntimeException('charged history rollback allowed');}catch(RuntimeException $e){if($e->getMessage()!=='Refusing to discard charged receipt history')throw $e;}
check(DB::table('xse_native_receipts')->where('charged',true)->count()===6,'charged receipts preserved');
// MySQL actual separate connections: concurrent retries of identical report,
// then independent scopes charging a common user. SQLite is covered by
// transaction/rollback fixtures only (not simultaneous writers).
if($driver==='mysql'){
    DB::table('v2_user')->where('id',2)->update(['transfer_enable'=>10000]);
    $g=grants(11,1);$g2=grants(12,2);
    $jobs=[[1,11,str_repeat('7',32),$g[2]],[1,11,str_repeat('7',32),$g[2]],[2,12,str_repeat('8',32),$g2[2]]];
    DB::disconnect();
    $children=[];
    foreach($jobs as [$scope,$node,$rid,$grant]){
        $pid=pcntl_fork();
        if($pid===-1)throw new RuntimeException('fork failed');
        if($pid===0){
            try{DB::reconnect();settle($scope,$node,$rid,[['user_id'=>2,'upload'=>4,'download'=>4]],[2=>$grant]);DB::disconnect();exit(0);}
            catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
        }
        $children[]=$pid;
    }
    foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wifexited($status)&&pcntl_wexitstatus($status)===0,'concurrent worker success');}
    DB::reconnect();
    check(totals(2)===[18,18]&&DB::table('xse_native_receipts')->where('charged',true)->count()===8,'concurrent duplicate and cross-scope user locks');
}
$renew=grants(11,1);$before=totals(2);
DB::table('v2_user')->where('id',2)->update(['expired_at'=>$now+7200]);
check(grants(11,1)[2]===$renew[2],'same-period expiry renewal preserves grant');
$renewRows=[['user_id'=>2,'upload'=>4,'download'=>4]];
settle(1,11,str_repeat('9',32),$renewRows,[2=>$renew[2]]);
check(totals(2)===[$before[0]+5,$before[1]+5],'same-period delayed report settles after renewal');
DB::table('v2_user')->where('id',2)->update(['plan_id'=>2]);
reject(fn()=>settle(1,11,str_repeat('f',32),$renewRows,[2=>$renew[2]]),'plan change still requires reconciliation');
// The stale report is rolled back, then preserved separately as evidence.
$conflictID=str_repeat('f',32);
$before=totals(2);
try{settle(1,11,$conflictID,$renewRows,[2=>$renew[2]]);throw new RuntimeException('stale grant accepted');}
catch(NativeBillingPeriodConflict $e){locked(1,fn()=>NativeReconciliation::stageLocked(1,11,$conflictID,$renewRows,[2=>$renew[2]]));}
locked(1,fn()=>NativeReconciliation::stageLocked(1,11,$conflictID,$renewRows,[2=>$renew[2]]));
check(DB::table('xse_native_reconciliation')->count()===1&&totals(2)===$before,'old-period report retained without current debit');
check(NativeReconciliation::detail(1,$conflictID)['state']==='pending','old-period evidence audit');
reject(fn()=>locked(1,fn()=>NativeReconciliation::stageLocked(1,11,$conflictID,[array_replace($renewRows[0],['upload'=>5])],[2=>$renew[2]])),'conflict report mutation');
reject(fn()=>settle(1,11,$conflictID,[array_replace($renewRows[0],['upload'=>5])],[2=>$renew[2]]),'conflicting pending report debit');
reject(fn()=>locked(2,fn()=>NativeReconciliation::stageLocked(2,12,str_repeat('e',32),$renewRows,[2=>$renew[2]])),'foreign reconciliation grant');
check(!DB::table('xse_native_receipts')->where('scope_id',1)->where('report_id',$conflictID)->exists(),'pending evidence not a charged receipt');
reject(fn()=>locked(1,fn()=>NativeReceipt::recordLocked(1,11,$conflictID,$renewRows)),'reconciliation identity reserved against observational conversion');
// Failed handoff must retain durable SQL quota markers.
$pending=DB::table('xse_native_quota_pending')->count();
try{NativeQuotaBridge::flush(fn($ids)=>throw new DomainException('fixture Redis failure'));throw new RuntimeException('failed publish accepted');}
catch(DomainException $e){}
check(DB::table('xse_native_quota_pending')->count()===$pending,'failed Redis publish preserves markers');
$sent=[];$n=NativeQuotaBridge::flush(function($ids)use(&$sent){$sent=$ids;});
check($n===$pending&&count($sent)===$pending&&DB::table('xse_native_quota_pending')->count()===0,'durable quota handoff and cleanup');
check(NativeQuotaBridge::flush(fn($ids)=>throw new RuntimeException('empty queue published'))===0,'empty quota handoff');
// Real local Redis service, isolated DB 15, never a production Redis DSN.
if(getenv('XSE_CI_REDIS')==='1'){
    if($driver!=='sqlite')throw new RuntimeException('Unexpected Redis fixture driver');
    $socket=getenv('XSE_CI_REDIS_SOCKET');
    $expected=getenv('XSE_CI_REDIS_EXPECTED');
    $host='127.0.0.1';$port=6379;
    if($socket!==false&&$socket!==''){
        if(getenv('GITHUB_ACTIONS')!=='true'||$socket!==getenv('RUNNER_TEMP').'/xse-redis-socket-ci/redis.sock'||
            !file_exists($socket)||filetype($socket)!=='socket'||$expected!=='8.10.3')
            throw new RuntimeException('Unexpected isolated Redis socket fixture');
        $host=$socket;$port=0;
    }
    $redis=new \Illuminate\Redis\RedisManager($c,'phpredis',[
        'default'=>['host'=>$host,'port'=>$port,'database'=>15],
    ]);
    \Illuminate\Support\Facades\Redis::swap($redis);
    $info=\Illuminate\Support\Facades\Redis::info('server');
    if($expected!==false&&$expected!==''&&($info['redis_version']??null)!==$expected)
        throw new RuntimeException('Wrong Redis fixture version');
    if((int)($info['tcp_port']??-1)!==$port)throw new RuntimeException('Wrong Redis fixture transport');
    echo 'PASS actual Redis '.($info['redis_version']??'unknown').($port===0?' Unix socket':' TCP')."\n";
    \Illuminate\Support\Facades\Redis::del('traffic:pending_check');
    DB::table('xse_native_quota_pending')->insert([['user_id'=>1,'updated_at'=>$now],['user_id'=>2,'updated_at'=>$now]]);
    try{NativeQuotaBridge::flush(function($ids){NativeQuotaBridge::publishNative($ids);throw new DomainException('simulated lost ACK after Redis SADD');});throw new RuntimeException('Redis failure accepted');}
    catch(DomainException $e){}
    check(DB::table('xse_native_quota_pending')->count()===2,'real Redis post-SADD failure retains SQL markers');
    check((int)\Illuminate\Support\Facades\Redis::scard('traffic:pending_check')===2,'real native Redis set populated');
    check(NativeQuotaBridge::flush([NativeQuotaBridge::class,'publishNative'])===2,'real Redis retry ACK');
    $members=array_map('intval',\Illuminate\Support\Facades\Redis::smembers('traffic:pending_check'));sort($members);
    check($members===[1,2]&&DB::table('xse_native_quota_pending')->count()===0,'real Redis deduped IDs and durable marker cleanup');
    \Illuminate\Support\Facades\Redis::del('traffic:pending_check');
}
$config->set('snell-extension.capacity_v2',true);
\App\SnellExtension\NativeCapacity::configure(1,['limit'=>50000]);
check(\App\SnellExtension\NativeCapacity::policy(1)['limit']===50000,'capacity enabled for charged ledger');
// Archive old payloads while retaining identity and digest for exact retries.
DB::table('xse_native_receipts')->where('scope_id',1)->update(['received_at'=>$now-172800]);
$prior=totals(1);$prior2=totals(2);
$count=DB::table('xse_native_receipts')->where('scope_id',1)->count();
check(NativeLedger::archive(1,$now-86400,500)===$count,'archive old scope payloads');
check(DB::table('xse_native_receipts')->where('scope_id',1)->where('archived_at',0)->count()===0,'archive releases hot capacity');
check(NativeLedger::archive(1,$now-86400,500)===0,'archive retry idempotent');
$detail=NativeLedger::detail(1,$report);
check($detail['charged']&&$detail['archived_at']>0&&$detail['digest']===$first['digest']&&count($detail['rows'])===2,'archived charged receipt audit');
$archivedGrants=[1=>$detail['rows'][0]['grant_id'],2=>$detail['rows'][1]['grant_id']];
check(settle(1,11,$report,[$a,$b],$archivedGrants)['status']==='duplicate','archived charged receipt retry');
check(locked(1,fn()=>NativeReceipt::recordLocked(1,11,$obs,[$a]))['status']==='duplicate','archived observational retry');
reject(fn()=>settle(1,11,$report,[array_replace($a,['upload'=>4]),$b],$archivedGrants),'archived receipt changed digest');
check(totals(1)===$prior&&totals(2)===$prior2,'archived retries never debit again');
$config->set('snell-extension.capacity_v2',false);
// Scheduled sweep is bounded across scopes and preserves fresh reports.
$oldScope2=DB::table('xse_native_receipts')->where('scope_id',2)->orderBy('id')->first();
DB::table('xse_native_receipts')->where('id',$oldScope2->id)->update(['received_at'=>$now-172800]);
check(NativeLedger::archiveSweep($now-86400,1)===1,'scheduled archive bounded batch');
check(NativeLedger::detail(2,$oldScope2->report_id)['archived_at']>0,'scheduled archive cross-scope detail');
check(NativeLedger::archiveSweep($now-86400,1)===0,'scheduled archive retry excludes fresh receipts');
try{NativeLedger::archiveSweep($now,1);throw new RuntimeException('unsafe cutoff accepted');}
catch(InvalidArgumentException $e){echo "PASS scheduled archive rejects unsafe cutoff\n";}
$archiveId=DB::table('xse_native_receipts')->where('scope_id',1)->where('report_id',$report)->value('id');
DB::table('xse_native_receipt_archive')->where('receipt_id',$archiveId)->update(['payload'=>'corrupt']);
reject(fn()=>NativeLedger::detail(1,$report),'archive corruption');
// A known stale grant can be isolated without charging the new period
// or preventing a healthy row in the very same report from settling.
$config->set('snell-extension.native_billing_isolation',true);
DB::table('v2_user')->where('id',1)->update(['transfer_enable'=>10000,'u'=>0,'d'=>0]);
$pair=grants(11,1);
$beforeA=totals(1);$beforeB=totals(2);
DB::table('v2_user')->where('id',2)->update(['plan_id'=>3,'u'=>0,'d'=>0]);
$beforeB=totals(2);
$inspectMixed=fn(array $refs=[])=>locked(1,fn()=>\App\SnellExtension\NativeBillingAudit::inspectLocked(1,[11],date('Y-m'),$refs));
$mixBefore=$inspectMixed()['nodes'][0];
$mix=[['user_id'=>1,'upload'=>4,'download'=>4],['user_id'=>2,'upload'=>8,'download'=>8]];
$mid=bin2hex(random_bytes(16));
$isolated=locked(1,fn()=>NativeBilling::settleLocked(1,11,$mid,$mix,$pair,true));
check($isolated['status']==='isolated'&&!$isolated['charged']&&$isolated['isolated_users']===[2]&&totals(1)===[$beforeA[0]+5,$beforeA[1]+5]&&totals(2)===$beforeB,'mixed report charges only healthy user');
$mixRef=['node_id'=>11,'report_id'=>$mid,'digest'=>$isolated['digest']];
$mixAudit=$inspectMixed([$mixRef]);$mixNode=$mixAudit['nodes'][0];
check($mixNode['receipt_upload']===$mixBefore['receipt_upload']+4&&$mixNode['receipt_download']===$mixBefore['receipt_download']+4&&
    $mixNode['receipt_counts']['charged_partial']===$mixBefore['receipt_counts']['charged_partial']+1&&
    $mixAudit['pending_reports'][0]['status']==='committed_isolated'&&$mixAudit['pending_reports'][0]['isolated_users']===[2],
    'R2.4 mixed receipt counts only committed healthy row');

check(locked(1,fn()=>NativeBilling::settleLocked(1,11,$mid,array_reverse($mix),$pair,true))===$isolated,'isolated outcome exact retry');
check(NativeReconciliation::detail(1,$mid)['isolated_users']===[2]&&NativeLedger::detail(1,$mid)['isolated_users']===[2],'durable isolated outcome and evidence');
reject(fn()=>settle(1,11,$mid,$mix,$pair),'legacy client cannot acknowledge mixed result');
reject(fn()=>locked(1,fn()=>NativeBilling::settleLocked(1,11,$mid,[array_replace($mix[0],['upload'=>5]),$mix[1]],$pair,true)),'mixed report payload mutation');
reject(fn()=>locked(1,fn()=>NativeReceipt::recordLocked(1,11,$mid,$mix)),'mixed receipt cannot become observation');
$priorA=totals(1);
reject(fn()=>locked(1,fn()=>NativeBilling::settleLocked(1,11,bin2hex(random_bytes(16)),$mix,[1=>$pair[1],2=>str_repeat('f',64)],true)),'unknown grant still rolls back whole report');
check(totals(1)===$priorA&&totals(2)===$beforeB,'no repeated or unauthorized charge');
DB::table('xse_native_receipts')->where('scope_id',1)->where('report_id',$mid)->update(['received_at'=>$now-172800]);
check(NativeLedger::archive(1,$now-86400,500)===1,'isolated receipt archive');
$mixArchived=$inspectMixed([$mixRef])['pending_reports'][0];
check($mixArchived['status']==='committed_isolated'&&$mixArchived['archived']&&$mixArchived['isolated_users']===[2],
    'R2.4 archived mixed identity verified independent of month');

check(locked(1,fn()=>NativeBilling::settleLocked(1,11,$mid,$mix,$pair,true))===$isolated&&NativeLedger::detail(1,$mid)['isolated_users']===[2]&&totals(1)===$priorA,'archived mixed retry and detail');
$legacy=locked(1,fn()=>NativeBilling::settleLocked(1,11,$conflictID,$renewRows,[2=>$renew[2]],true));
check($legacy['isolated_users']===[2]&&totals(2)===$beforeB,'legacy evidence transferred without automatic historical debit');
$config->set('snell-extension.native_billing_isolation',false);
reject(fn()=>locked(1,fn()=>NativeBilling::settleLocked(1,11,bin2hex(random_bytes(16)),$mix,$pair,true)),'isolation defaults to explicit gate');
// Historical review posts only isolated rows with their original rate.
$config->set('snell-extension.native_billing_isolation',true);
$config->set('snell-extension.native_historical_review',true);
$day=date('Y-m-d',$now);
$beforeHistory=NativeBilling::monthly('user',2,$now);
$beforeNodeHistory=NativeBilling::monthly('server',11,$now);
$currentQuota=totals(2);
$reviewBefore=$inspectMixed()['nodes'][0];
$review=NativeHistoricalReview::resolve(1,$mid,2,$isolated['digest'],'historical',$day,'verified old-period fixture',99);
$reviewAfter=$inspectMixed()['nodes'][0];
check($reviewAfter['review_upload']===$reviewBefore['review_upload']+8&&
    $reviewAfter['review_download']===$reviewBefore['review_download']+8&&
    $reviewAfter['review_decisions']===$reviewBefore['review_decisions']+1,
    'R2.4 historical review from archived isolated receipt counted on reviewed day');
check((int)$review['weighted_upload']===10&&(int)$review['weighted_download']===10&&totals(2)===$currentQuota,'historical original rate without current quota debit');
check(NativeBilling::monthly('user',2,$now)===['upload'=>$beforeHistory['upload']+10,'download'=>$beforeHistory['download']+10]&&
    NativeBilling::monthly('server',11,$now)===['upload'=>$beforeNodeHistory['upload']+8,'download'=>$beforeNodeHistory['download']+8],'historical native daily stats');
$again=NativeHistoricalReview::resolve(1,$mid,2,$isolated['digest'],'historical',$day,'verified old-period fixture',99);
check((int)$again['id']===(int)$review['id']&&totals(2)===$currentQuota&&NativeReconciliation::detail(1,$mid)['state']==='resolved','historical review idempotent after archive');
reject(fn()=>NativeHistoricalReview::resolve(1,$mid,1,$isolated['digest'],'waive',null,'not isolated',99),'cannot review already charged user');
reject(fn()=>NativeHistoricalReview::resolve(1,$mid,2,$isolated['digest'],'waive',null,'changed decision',99),'immutable historical decision');
reject(fn()=>NativeHistoricalReview::resolve(1,$mid,2,str_repeat('a',64),'historical',$day,'invalid digest',99),'historical evidence digest mismatch');
$old=NativeReconciliation::detail(1,$conflictID);
reject(fn()=>NativeHistoricalReview::resolve(1,$conflictID,2,$old['digest'],'historical','2020-01-01','invalid day',99),'historical day outside grant evidence');
$waiverBefore=$inspectMixed()['nodes'][0];
$waiver=NativeHistoricalReview::resolve(1,$conflictID,2,$old['digest'],'waive',null,'operator accepts uncharged usage',99);
$waiverAfter=$inspectMixed()['nodes'][0];
check($waiverAfter['review_upload']===$waiverBefore['review_upload']&&$waiverAfter['review_download']===$waiverBefore['review_download']&&
    $waiverAfter['review_waived']===$waiverBefore['review_waived']+1&&$waiverAfter['review_decisions']===$waiverBefore['review_decisions']+1,
    'R2.4 waiver evidence never adds native bytes');
try{DB::transaction(function()use($inspectMixed,$conflictID){
    DB::table('xse_native_reconciliation_decisions')->where('scope_id',1)->where('report_id',$conflictID)->delete();
    check($inspectMixed()['status']==='incomplete','R2.4 missing resolved waiver cannot certify balance');
    throw new RuntimeException('waiver audit fixture rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='waiver audit fixture rollback')throw $e;}

check((int)$waiver['weighted_upload']===0&&(int)$waiver['weighted_download']===0&&totals(2)===$currentQuota&&NativeReconciliation::detail(1,$conflictID)['state']==='resolved','audited waiver without debit');
check(count(NativeHistoricalReview::pending(1))===0&&count(NativeHistoricalReview::decisions(1,$mid))===1,'resolved evidence retained outside pending capacity');
check(locked(1,fn()=>NativeBilling::settleLocked(1,11,$mid,$mix,$pair,true))===$isolated,'resolved mixed receipt remains immutable');
// Explicit trigger installation, no DDL side effect from migration alone.
check(NativePeriodFence::installedCount()===0,'period fence migration leaves native triggers untouched');
$config->set('snell-extension.native_period_fence',true);
reject(fn()=>grants(11,1),'fence enabled without installed triggers');
if($driver==='mysql'){
    // The disposable CI root connection is used ONLY for installing
    // triggers. MySQL 8 binary logging can reject CREATE TRIGGER for
    // non-SUPER users (1419). Never modify global server settings or
    // run application settlement as root.
    $ddlPassword=getenv('XSE_CI_TRIGGER_DDL_PASSWORD');
    if($ddlPassword!=='ci-root-not-production')throw new RuntimeException('Expected isolated trigger DDL fixture credentials');
    $db->addConnection(['driver'=>'mysql','host'=>'127.0.0.1','port'=>3306,
        'database'=>'xse_billing_ci','username'=>'root','password'=>$ddlPassword,
        'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','strict'=>true,'prefix'=>''],'fence_ddl');
    $applicationConnection=DB::getDefaultConnection();
    try{
        DB::setDefaultConnection('fence_ddl');
        NativePeriodFence::install();NativePeriodFence::install();
    }finally{
        DB::disconnect('fence_ddl');
        DB::setDefaultConnection($applicationConnection);
    }
    check(str_starts_with((string)DB::selectOne('SELECT CURRENT_USER() AS account')->account,'xse_ci@'),'application settlement remains unprivileged after trigger installation');
}else{NativePeriodFence::install();NativePeriodFence::install();}
check(NativePeriodFence::installedCount()===4,'four actual SQL period fences installed idempotently');
$preFence=grants(11,1);
check($preFence[1]!==$pair[1],'first fenced grant supersedes legacy grant');
$generation=fn($kind,$id)=>(int)DB::table('xse_native_period_fences')->where('kind',$kind)->where('entity_id',$id)->value('generation');
$uGeneration=$generation('user',1);
DB::table('v2_user')->where('id',1)->update(['expired_at'=>$now+14400]);
check($generation('user',1)===$uGeneration&&grants(11,1)[1]===$preFence[1],'ordinary renewal does not advance SQL period fence');
$oldPlan=(int)DB::table('v2_user')->where('id',1)->value('plan_id');
DB::table('v2_user')->where('id',1)->update(['plan_id'=>$oldPlan+10]);
DB::table('v2_user')->where('id',1)->update(['plan_id'=>$oldPlan]);
check($generation('user',1)===$uGeneration+2&&grants(11,1)[1]!==$preFence[1],'ABA plan mutation changes generation without intervening snapshot');
$currentA=totals(1);
$fencedOld=locked(1,fn()=>NativeBilling::settleLocked(1,11,bin2hex(random_bytes(16)),[$mix[0]],[1=>$preFence[1]],true));
check($fencedOld['isolated_users']===[1]&&totals(1)===$currentA,'ABA old grant cannot debit new period');
$latest=grants(11,1);
$generationBefore=$generation('user',1);
try{DB::transaction(function()use($oldPlan){DB::table('v2_user')->where('id',1)->update(['plan_id'=>$oldPlan+1]);throw new RuntimeException('rollback fixture');});}
catch(RuntimeException $e){if($e->getMessage()!=='rollback fixture')throw $e;}
check($generation('user',1)===$generationBefore&&grants(11,1)[1]===$latest[1],'native mutation rollback also rolls back period generation');
DB::table('v2_user')->where('id',1)->update(['u'=>0,'d'=>0]);
check($generation('user',1)===$generationBefore+1,'direct counter reset advances period without reset marker');
$nodeBefore=grants(11,1);$nGeneration=$generation('node',11);
DB::table('v2_server')->where('id',11)->update(['rate'=>'2.00']);
DB::table('v2_server')->where('id',11)->update(['rate'=>'1.25']);
check($generation('node',11)===$nGeneration+2&&grants(11,1)[1]!==$nodeBefore[1],'ABA node rate mutation changes grant generation');
$nodeOld=locked(1,fn()=>NativeBilling::settleLocked(1,11,bin2hex(random_bytes(16)),[$mix[0]],[1=>$nodeBefore[1]],true));
check($nodeOld['isolated_users']===[1]&&totals(1)===[0,0],'old node rate grant cannot debit after ABA');
DB::table('v2_user')->where('id',3)->update(['plan_id'=>5]);
check(!DB::table('xse_native_period_fences')->where('kind','user')->where('entity_id',3)->exists(),'unregistered native user unaffected by fence');
$config->set('snell-extension.native_period_fence',false);
reject(fn()=>grants(11,1),'active fence cannot silently downgrade');
$config->set('snell-extension.native_period_fence',true);

// Fresh fenced test user with two independent scoped nodes.
$config->set('snell-extension.native_billing_users','1,2,4');
$config->set('snell-extension.native_reset_barrier',true);
DB::table('v2_user')->insert(['id'=>4,'email'=>'fixture4@example.invalid','password'=>str_repeat('x',60),
    'uuid'=>'123e4567-e89b-42d3-a456-000000000004','token'=>str_repeat('4',32),'group_id'=>9,'plan_id'=>1,
    'expired_at'=>$now+3600,'transfer_enable'=>100000,'created_at'=>$now,'updated_at'=>$now]);
$drainA=grants(11,1)[4];$drainB=grants(12,2)[4];
$resetCheck=function():bool{return DB::transaction(function(){
    DB::table('v2_user')->where('id',4)->lockForUpdate()->first();
    return NativeResetBarrier::readyLocked(4);
},3);};
$targets=fn($scope,$node)=>locked($scope,fn()=>NativeResetBarrier::targetsLocked($scope,$node));
$ack=fn($scope,$node,$t)=>locked($scope,fn()=>NativeResetBarrier::acknowledgeLocked($scope,$node,$t['request_id'],$t['grant_id'],$t['revision']));
check(!$resetCheck()&&!$resetCheck(),'reset defers and reuses durable barrier');
check(DB::table('xse_native_reset_barriers')->where('user_id',4)->count()===1,'only one pending reset');
check(!isset(grants(11,1)[4])&&!isset(grants(12,2)[4])&&isset(grants(11,1)[2]),'freeze affected user on both scopes only');
$ta=$targets(1,11)[0];$tb=$targets(2,12)[0];
check($ta['grant_id']===$drainA&&$tb['grant_id']===$drainB&&$ta['request_id']===$tb['request_id'],'scope-bound drain targets');
reject(fn()=>$targets(1,12),'foreign drain node');
reject(fn()=>$ack(1,11,$tb),'foreign drain ACK');
check($ack(1,11,$ta)['acked']&&$ack(1,11,$ta)['acked']&&!$resetCheck(),'one ACK and retries cannot complete two-node reset');
$rid=bin2hex(random_bytes(16));$rr=[['user_id'=>4,'upload'=>4,'download'=>4]];
$before4=totals(4);
settle(1,11,$rid,$rr,[4=>$drainA]);
check(totals(4)===[$before4[0]+5,$before4[1]+5],'pending reset still settles old period');
$ta2=$targets(1,11)[0];
check(!$ta2['acked']&&$ta2['revision']===$ta['revision']+1,'late unique receipt invalidates prior ACK');
reject(fn()=>$ack(1,11,$ta),'stale drain revision');
$ack(1,11,$ta2);settle(1,11,$rid,$rr,[4=>$drainA]);
check($targets(1,11)[0]['acked'],'duplicate receipt does not invalidate drain ACK');
$config->set('snell-extension.native_reset_barrier',false);
check(NativeResetBarrier::appliesTo(4)&&!isset(grants(11,1)[4]),'cannot bypass pending barrier by disabling gate');
reject($resetCheck,'disabled barrier cannot complete');
$config->set('snell-extension.native_reset_barrier',true);
$ack(2,12,$tb);
try{DB::transaction(function()use($resetCheck){check($resetCheck(),'all ACKs ready inside native transaction');throw new RuntimeException('reset rollback fixture');});}
catch(RuntimeException $e){if($e->getMessage()!=='reset rollback fixture')throw $e;}
check(DB::table('xse_native_reset_barriers')->where('user_id',4)->value('state')==='pending','failed reset rolls barrier completion back');
DB::transaction(function()use($resetCheck,$now){
    if(!$resetCheck())throw new RuntimeException('ready barrier refused');
    DB::table('v2_user')->where('id',4)->update(['u'=>0,'d'=>0,'reset_count'=>1,'last_reset_at'=>$now]);
},3);
check(totals(4)===[0,0]&&$targets(1,11)===[]&&$ack(1,11,$ta2)['acked'],'completed reset and lost ACK recovery');
$new4=grants(11,1)[4];
check($new4!==$drainA&&grants(12,2)[4]!==$drainB,'new generation admitted after reset');
$late4=locked(1,fn()=>NativeBilling::settleLocked(1,11,bin2hex(random_bytes(16)),$rr,[4=>$drainA],true));
check($late4['isolated_users']===[4]&&totals(4)===[0,0],'post-reset late old traffic stays historical');

// Reservation integration: fresh user, two scopes, actual SQL and native stats.
$config->set('snell-extension.native_billing_users','1,2,4,5,6,7');
$config->set('snell-extension.native_quota_reservation',true);
$config->set('snell-extension.native_quota_users','5,6,7');
$config->set('snell-extension.native_quota_window_raw',40);
foreach([5,6,7] as $uid)DB::table('v2_user')->insert(['id'=>$uid,'email'=>"fixture$uid@example.invalid",
    'password'=>str_repeat('x',60),'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$uid),'token'=>str_repeat((string)$uid,32),
    'group_id'=>9,'plan_id'=>1,'expired_at'=>$now+3600,'transfer_enable'=>100,'created_at'=>$now,'updated_at'=>$now]);
$reserve=function(int $node,int $scope):array{return locked($scope,function()use($node){
    $n=Server::findOrFail($node);$b=DB::table('xse_native_nodes')->where('node_id',$node)->first();
    $u=ServerService::getAvailableUsers($n)->map(fn($u)=>(array)$u)->sortBy('id')->values()->all();
    return array_column(NativeBilling::issueLocked($b,$n,$u,true,str_repeat($node===11?'a':'b',32)),null,'id');
});};
check(!isset(grants(11,1)[5]),'legacy node contract cannot receive reserved user');
$observe=fn()=>DB::transaction(fn()=>NativeQuotaReservation::unreservedObservationLocked([['id'=>2],['id'=>5]]),3);
check($observe()===[['id'=>2]],'observational preview cannot bypass reserved-user quota');
$rA=$reserve(11,1)[5];$rB=$reserve(12,2)[5];
check($rA['quota_raw_limit']===40&&$rB['quota_raw_limit']===25,'weighted reservations split 100 bytes at 1.25x and 2x');
check($reserve(11,1)[5]===$rA&&$reserve(12,2)[5]===$rB,'repeat snapshot cannot reserve extra allowance');
$foreign=locked(1,function(){
    $n=Server::findOrFail(11);$b=DB::table('xse_native_nodes')->where('node_id',11)->first();
    $u=ServerService::getAvailableUsers($n)->filter(fn($u)=>(int)$u->id===5)->map(fn($u)=>(array)$u)->values()->all();
    return NativeBilling::issueLocked($b,$n,$u,true,str_repeat('f',32));
});
check($foreign===[],'another process cannot reuse the same grant reservation');
check($reserve(11,1)[5]===$rA,'original instance still owns exact ceiling');
check(DB::table('xse_native_quota_reservations')->where('grant_id',$rA['grant_id'])->value('instance_id')===str_repeat('a',32),'immutable instance recorded');
$resRow=fn($grant)=>DB::table('xse_native_quota_reservations')->where('grant_id',$grant)->first();
check((int)$resRow($rA['grant_id'])->weighted_limit===50&&(int)$resRow($rB['grant_id'])->weighted_limit===50,'aggregate outstanding equals available quota');
$qid=bin2hex(random_bytes(16));$qr=[['user_id'=>5,'upload'=>3,'download'=>5]];
settle(1,11,$qid,$qr,[5=>$rA['grant_id']]);
settle(1,11,$qid,$qr,[5=>$rA['grant_id']]);
check(totals(5)===[3,6]&&(int)$resRow($rA['grant_id'])->raw_used===8&&(int)$resRow($rA['grant_id'])->weighted_used===9,'fractional carry and retry debit exact reservation once');
check($reserve(11,1)[5]['quota_raw_limit']===40,'settlement does not free already consumed quota');
// R2.5.1: SQL committed but the receipt response may be lost. The audit
// must count the one debit and both scope reservations, not reclaim either.
$qb=NativeQuotaRecovery::inspect(1,11,str_repeat('a',32),5)['user_budget'];
check($qb['native_spent']===9&&$qb['native_quota']===100&&$qb['open_reservations']===2&&
    $qb['weighted_outstanding_all_scopes']===91&&$qb['weighted_outstanding_other_generations']===0&&
    $qb['budget_status']==='within_quota'&&$qb['unallocated_weighted_bound']===0&&
    !$qb['allocation_authorized']&&!$qb['recovery_release_authorized'],'R2.5.1 exact global budget after duplicate receipt');
check(NativeQuotaRecovery::inspect(1,11,str_repeat('a',32))['user_budget']===null,'R2.5.1 aggregate requires explicit user filter');
$rid=bin2hex(random_bytes(16));
$over=locked(2,fn()=>NativeBilling::settleLocked(2,12,$rid,[['user_id'=>5,'upload'=>26,'download'=>0]],[5=>$rB['grant_id']],true));
check($over['isolated_users']===[5]&&totals(5)===[3,6]&&$resRow($rB['grant_id'])->conflicted_at!==null,'overspend quarantined with evidence, no new debit');
check(!isset($reserve(12,2)[5]),'conflicted reservation cannot obtain top-up');
$reset6=function():bool{return DB::transaction(function(){DB::table('v2_user')->where('id',6)->lockForUpdate()->first();return NativeResetBarrier::readyLocked(6);},3);};
$a6=$reserve(11,1)[6];$b6=$reserve(12,2)[6];
check(!$reset6(),'reserved user reset awaits both nodes');
$targets6=fn($scope,$node)=>array_values(array_filter($targets($scope,$node),fn($t)=>$t['user_id']===6))[0];
$ack(1,11,$targets6(1,11));
check(!$reset6()&&$resRow($a6['grant_id'])->closed_at===null&&$resRow($b6['grant_id'])->closed_at===null,'offline node reservation not released');
$ack(2,12,$targets6(2,12));
try{DB::transaction(function()use($reset6){if(!$reset6())throw new RuntimeException('not ready');throw new RuntimeException('reserved reset rollback');});}
catch(RuntimeException $e){if($e->getMessage()!=='reserved reset rollback')throw $e;}
check($resRow($a6['grant_id'])->closed_at===null&&$resRow($b6['grant_id'])->closed_at===null,'reservation release rolls back with reset');
DB::transaction(function()use($reset6,$now){if(!$reset6())throw new RuntimeException('not ready');DB::table('v2_user')->where('id',6)->update(['reset_count'=>1,'last_reset_at'=>$now,'u'=>0,'d'=>0]);},3);
check($resRow($a6['grant_id'])->closed_at!==null&&$resRow($b6['grant_id'])->closed_at!==null,'all confirmed reservations close with reset');
check($reserve(11,1)[6]['grant_id']!==$a6['grant_id'],'new period gets independent reservation');
$config->set('snell-extension.native_quota_reservation',false);
check(!isset(grants(11,1)[6]),'disable cannot silently give reserved user an unlimited legacy grant');
check($observe()===[['id'=>2]],'disabling gate does not expose existing reserved user to observation');
$config->set('snell-extension.native_quota_reservation',true);
// A fresh non-preview server in the same group denies new allocation.
$legacy=new Server();$legacy->id=13;$legacy->name='legacy fixture';$legacy->type='vless';$legacy->host='localhost';$legacy->port='42013';$legacy->server_port=42013;
$legacy->group_ids=['9'];$legacy->rate='1.00';$legacy->show=false;$legacy->enabled=false;$legacy->protocol_settings=[];$legacy->saveQuietly();
check(!isset($reserve(11,1)[7]),'shared native protocol group fails closed even for hidden node');
$legacy->delete();
check(isset($reserve(11,1)[7]),'exclusive group can reserve after conflicting node removed');
// Actual SQL concurrency with separate scoped connections, not sequential mocks.
if($driver==='mysql'){
    $config->set('snell-extension.native_billing_users','1,2,4,5,6,7,8');
    $config->set('snell-extension.native_quota_users','5,6,7,8');
    DB::table('v2_user')->insert(['id'=>8,'email'=>'fixture8@example.invalid','password'=>str_repeat('x',60),
        'uuid'=>'123e4567-e89b-42d3-a456-000000000008','token'=>str_repeat('8',32),'group_id'=>9,'plan_id'=>1,
        'expired_at'=>$now+3600,'transfer_enable'=>100,'created_at'=>$now,'updated_at'=>$now]);
    DB::disconnect();$children=[];
    foreach([[11,1],[12,2]] as [$node,$scope]){
        $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('fork failed');
        if($pid===0){
            try{
                DB::reconnect();
                for($i=0;$i<3;$i++){
                    locked($scope,function()use($node){
                        $n=Server::findOrFail($node);$b=DB::table('xse_native_nodes')->where('node_id',$node)->first();
                        $u=ServerService::getAvailableUsers($n)->filter(fn($u)=>(int)$u->id===8)->map(fn($u)=>(array)$u)->values()->all();
                        NativeBilling::issueLocked($b,$n,$u,true,str_repeat($node===11?'a':'b',32));
                    });
                }
                DB::disconnect();exit(0);
            }catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
        }
        $children[]=$pid;
    }
    foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wifexited($status)&&pcntl_wexitstatus($status)===0,'concurrent reservation worker success');}
    DB::reconnect();
    $rows=DB::table('xse_native_quota_reservations')->where('user_id',8)->get();
    check($rows->count()===2&&(int)$rows->sum('weighted_limit')===100&&totals(8)===[0,0],'concurrent two-scope reservation stays within global quota');
}


// Final handoff tests intentionally run after all prior allocations.
$oldOwner=str_repeat('a',32);$newOwner=str_repeat('e',32);$otherOwner=str_repeat('d',32);
$proof=[['grant_id'=>$rA['grant_id'],'user_id'=>5,'raw_used'=>8]];
$handoff=fn($from,$to,$p)=>locked(1,fn()=>NativeQuotaReservation::handoffLocked(1,11,$from,$to,$p));
reject(fn()=>$handoff($oldOwner,$newOwner,[['grant_id'=>$rA['grant_id'],'user_id'=>5,'raw_used'=>7]]),'handoff rejects unverified raw usage');
reject(fn()=>$handoff($oldOwner,$newOwner,[['grant_id'=>$rB['grant_id'],'user_id'=>5,'raw_used'=>0]]),'handoff rejects foreign scoped grant');
try{DB::transaction(function()use($handoff,$oldOwner,$newOwner,$proof){
    $handoff($oldOwner,$newOwner,$proof);throw new RuntimeException('handoff rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='handoff rollback')throw $e;}
check($resRow($rA['grant_id'])->instance_id===$oldOwner&&DB::table('xse_native_quota_handoffs')->count()===0,'handoff rollback atomic');
$first=$handoff($oldOwner,$newOwner,$proof);
check($first['accepted']&&$first===$handoff($oldOwner,$newOwner,$proof),'exact handoff replay succeeds');
reject(fn()=>$handoff($oldOwner,$otherOwner,$proof),'copied clean checkpoint cannot claim another owner');
reject(fn()=>$handoff($oldOwner,$newOwner,[]),'changed handoff replay rejected');
reject(fn()=>$reserve(11,1),'retired instance cannot obtain any new quota');
check($resRow($rA['grant_id'])->instance_id===$newOwner&&(int)$resRow($rA['grant_id'])->raw_used===8&&
    (int)$resRow($rA['grant_id'])->raw_limit===40,'handoff preserves original quota and used bytes');
check(DB::table('xse_native_quota_handoffs')->count()===1,'one immutable handoff evidence row');
check($resRow($a6['grant_id'])->instance_id===$oldOwner,'omitted historical allocation not transferred');

$config->set('app.debug',false);$config->set('snell-extension.native_preview',true);
$config->set('snell-extension.native_watch',true);
$watch=fn()=>NativeWatchState::inspect(hash('sha256','1'),11);
$initial=$watch();
check($initial['scope_id']===1&&$initial['node_id']===11&&$initial===$watch(),'watch scoped stable fingerprint');
reject(fn()=>NativeWatchState::inspect(hash('sha256','1'),12),'foreign watch node');
DB::table('v2_user')->where('id',5)->increment('u');
check($watch()===$initial,'ordinary usage does not flood watch');
DB::table('v2_user')->where('id',5)->update(['banned'=>1]);
$ban=$watch();check($ban!==$initial,'ban invalidates watched entitlement');
DB::table('v2_user')->where('id',5)->update(['banned'=>0]);
check($watch()===$initial,'unban restores entitlement fingerprint');
DB::table('v2_user')->where('id',5)->update(['speed_limit'=>333]);
check($watch()!==$initial,'limit change invalidates watch');
DB::table('xse_native_scopes')->where('id',1)->update(['enabled'=>false]);
reject($watch,'disabled scope watch closed');
DB::table('xse_native_scopes')->where('id',1)->update(['enabled'=>true]);
$config->set('snell-extension.native_watch',false);
reject($watch,'disabled watch feature');

$beforeRecovery=totals(5);$rowBefore=$resRow($rA['grant_id']);
$recovery=NativeQuotaRecovery::inspect(1,11,$newOwner,5);
check($recovery['read_only']&&!$recovery['auto_release']&&!$recovery['outstanding_is_observed_usage']&&
    !$recovery['retired']&&$recovery['handoff_in']->from_instance===$oldOwner&&count($recovery['items'])===1,'recovery exposes audited owner and bound, not estimated traffic');
$item=$recovery['items'][0];
check($item['raw_settled']===8&&$item['raw_outstanding']===32&&$item['weighted_settled']===9&&
    $item['weighted_outstanding']===41,'recovery exact unsettled reservation bounds');
$oldRecovery=NativeQuotaRecovery::inspect(1,11,$oldOwner,null,null,1);
check($oldRecovery['retired']&&$oldRecovery['handoff_out']->to_instance===$newOwner&&count($oldRecovery['items'])===1&&
    $oldRecovery['next_after']!==null,'retired owner omitted reservations remain inspectable');
$page=NativeQuotaRecovery::inspect(1,11,$oldOwner,null,$oldRecovery['next_after'],1);
check(count($page['items'])===1&&$page['items'][0]['grant_id']!==$oldRecovery['items'][0]['grant_id'],'recovery pagination deterministic');
reject(fn()=>NativeQuotaRecovery::inspect(2,11,$newOwner),'foreign recovery node');
check(totals(5)===$beforeRecovery&&$resRow($rA['grant_id'])==$rowBefore,'recovery inspection never changes billing evidence');
$qb=$recovery['user_budget'];
check($qb['native_spent']===10&&$qb['weighted_outstanding_all_scopes']===91&&
    $qb['conflicted_reservations']===1&&$qb['budget_status']==='overcommitted'&&
    $qb['unallocated_weighted_bound']===null&&!$qb['recovery_release_authorized'],
    'R2.5.1 unexpected native debit and conflicted peer remain overcommitted after handoff');
$missing=NativeQuotaRecovery::inspect(1,11,$newOwner,999999)['user_budget'];
check(!$missing['native_user_present']&&$missing['budget_status']==='native_user_missing'&&
    $missing['unallocated_weighted_bound']===null&&!$missing['recovery_release_authorized'],'R2.5.1 missing native user fails closed');
DB::table('xse_native_quota_reservations')->where('grant_id',$rA['grant_id'])->update(['raw_used'=>41]);
try{reject(fn()=>NativeQuotaRecovery::inspect(1,11,$newOwner,5),'R2.5.1 invalid persisted balance rejected');}
finally{DB::table('xse_native_quota_reservations')->where('grant_id',$rA['grant_id'])->update(['raw_used'=>8]);}
DB::table('xse_native_quota_reservations')->where('grant_id',$rA['grant_id'])->update(['rate_units'=>126]);
try{reject(fn()=>NativeQuotaRecovery::inspect(1,11,$newOwner,5),'R2.5.1 mismatched reservation grant rejected');}
finally{DB::table('xse_native_quota_reservations')->where('grant_id',$rA['grant_id'])->update(['rate_units'=>$rowBefore->rate_units]);}
check(totals(5)===$beforeRecovery&&$resRow($rA['grant_id'])==$rowBefore,'R2.5.1 read-only recovery leaves original ledger unchanged');
$config->set('snell-extension.billing_mode','native_compatible');
reject(fn()=>grants(11,1),'profile switch with active strict flags');
$config->set('snell-extension.native_quota_reservation',false);
$config->set('snell-extension.native_reset_barrier',false);
$config->set('snell-extension.native_period_fence',false);
reject(fn()=>grants(11,1),'profile switch with prior fenced node evidence');
check(DB::table('xse_native_quota_handoffs')->count()===1,'mode rejection preserves handoff history');
// R4 upgrade: apply the actual additive migration over populated R2 evidence.
// Reuse the already-tested ledger, grants, receipts and native user counters.
$binding=require $argv[1].'/database/migrations/2026_12_02_000018_bind_xse_native_machine.php';
$binding->up();
DB::table('xse_native_scopes')->where('id',1)->update(['kind'=>'machine','native_machine_id'=>991]);
$evidence=function(){
    $out=[];
    foreach(['xse_native_scopes'=>'id','xse_native_nodes'=>'node_id','xse_native_receipts'=>'id',
        'xse_native_billing_grants'=>'grant_id','xse_native_quota_reservations'=>'grant_id','v2_user'=>'id'] as $table=>$key){
        $out[$table]=DB::table($table)->orderBy($key)->get()->map(function($row){
            $row=(array)$row;unset($row['machine_admission_enabled'],$row['product_network']);ksort($row);return $row;
        })->all();
    }
    return $out;
};
$beforeUpgrade=$evidence();
$admission=require $argv[1].'/database/migrations/2026_12_04_000020_add_xse_machine_admission.php';
$admission->up();
check((bool)DB::table('xse_native_scopes')->where('id',1)->value('machine_admission_enabled')&&
    $evidence()===$beforeUpgrade,'R4 upgrade preserves prior scope, receipt, grant, reservation and user data');
DB::table('xse_native_scopes')->where('id',1)->update(['machine_admission_enabled'=>false]);
$blocked=false;
try{$admission->down();}
catch(RuntimeException $e){if(str_contains($e->getMessage(),'Refusing to discard disabled Machine admission state'))$blocked=true;else throw $e;}
check($blocked&&Schema::hasColumn('xse_native_scopes','machine_admission_enabled')&&$evidence()===$beforeUpgrade,
    'R4 migration rollback refuses loss of disabled admission evidence');
// Only a disposable CI fixture may explicitly re-enable to test safe DDL down/up.
DB::table('xse_native_scopes')->where('id',1)->update(['machine_admission_enabled'=>true]);
$admission->down();
check(!Schema::hasColumn('xse_native_scopes','machine_admission_enabled')&&$evidence()===$beforeUpgrade,
    'R4 supported migration down preserves existing billing evidence');
$admission->up();
check($evidence()===$beforeUpgrade,'R4 migration re-apply is data preserving');
// R4.6 additive display-only usage audit, with no ledger rewrite.
$usage=require $argv[1].'/database/migrations/2026_12_04_000021_create_xse_native_usage_resets.php';
$usage->up();
check(Schema::hasTable('xse_native_usage_resets')&&$evidence()===$beforeUpgrade,'R4 usage reset migration preserves historical evidence');
$usage->down();$usage->up();
$counterBefore=DB::table('v2_server')->where('id',11)->first(['u','d']);
DB::table('xse_native_usage_resets')->insert(['scope_id'=>1,'node_id'=>11,'sequence'=>1,
    'baseline_upload'=>(int)$counterBefore->u,'baseline_download'=>(int)$counterBefore->d,'operator_id'=>1,'recorded_at'=>time()]);
$blocked=false;
try{$usage->down();}
catch(RuntimeException $e){if(str_contains($e->getMessage(),'Refusing to discard node usage reset audit evidence'))$blocked=true;else throw $e;}
check($blocked&&Schema::hasTable('xse_native_usage_resets')&&$evidence()===$beforeUpgrade&&
    DB::table('v2_server')->where('id',11)->first(['u','d'])==$counterBefore,'R4 usage reset audit survives rollback refusal; billing unchanged');
// Additive policy generation migration against populated multi-engine ledger.
$maintenance=require $argv[1].'/database/migrations/2026_12_04_000022_create_xse_native_maintenance.php';
$maintenance->up();
$policyMigration=require $argv[1].'/database/migrations/2026_12_04_000024_add_xse_billing_policy_generation.php';
$policyMigration->up();
check((int)DB::table('xse_native_nodes')->where('node_id',11)->value('policy_generation')===0&&
    !DB::table('xse_native_billing_grants')->where('policy_generation','!=',0)->exists(),'R4.8 existing grants default to original generation');
$policyMigration->down();$policyMigration->up();
DB::table('xse_native_nodes')->where('node_id',11)->update(['policy_generation'=>1]);
$blocked=false;
try{$policyMigration->down();}catch(RuntimeException $e){if(str_contains($e->getMessage(),'Refusing to discard billing policy generation'))$blocked=true;else throw $e;}
check($blocked&&Schema::hasColumn('xse_native_billing_grants','policy_generation'),'R4.8 rollback refuses loss of policy generation');
// Minute ring is independent from billing data, bounded across time and
// Scope, with nullable CPU and monotonic sample replacement.
$hm=require $argv[1].'/database/migrations/2026_12_04_000025_create_xse_machine_load_history.php';$hm->up();
$nm=require $argv[1].'/database/migrations/2026_12_04_000026_add_xse_native_component_history.php';$nm->up();
$hist=\App\SnellExtension\NativeMachineHistory::class;
$s1=(object)['id'=>1,'runtime_generation'=>0];$s2=(object)['id'=>2,'runtime_generation'=>3];
$m=['cpu_basis_points'=>null,'mem_used'=>1,'mem_total'=>2,'disk_used'=>3,'disk_total'=>4,'component_cpu_basis_points'=>0,'component_rss_bytes'=>512,'child_processes'=>1];
$at=intdiv(time(),60)*60;
$historyBefore=DB::table('xse_native_receipts')->count();
DB::transaction(function()use($hist,$s1,$s2,$m,$at){
    $hist::record($s1,$m,$at,60);$hist::record($s1,array_replace($m,['component_cpu_basis_points'=>25]),$at+1,60);
    $hist::record($s1,$m,$at,60); // older same slot ignored
    $hist::record($s2,$m,$at,60,['cpu_basis_points'=>null,'rss_bytes'=>0,'processes'=>0]);
    $hist::record($s1,$m,$at+86400,60); // wraps old minute
});
check(DB::table('xse_machine_load_history')->count()===2&&count($hist::read(2,1,$at+2))===1&&
    !$hist::read(1,24,$at+2)&&count($hist::read(1,24,$at+86400))===1,'R4.7 independent bounded history ring and scope/time isolation');
$v=$hist::read(2,1,$at+2)[0];
check($v['runtime_generation']===3&&$v['cpu_basis_points']===null&&$v['component_cpu_basis_points']===0&&
    DB::table('xse_native_receipts')->count()===$historyBefore,'R4.7 nullable load history does not alter ledger');
check($v['native_processes']===0&&$v['native_rss_bytes']===0&&$v['native_cpu_basis_points']===null,'R4.7 known empty native unit differs from unknown unit');
$nm->down();$nm->up();$hm->down();$hm->up();$nm->up();
$shadowMigration=require $argv[1].'/database/migrations/2026_12_04_000027_create_xse_shadowtls_transport.php';
$beforeTransport=$evidence();
$shadowMigration->up();
check(Schema::hasTable('xse_shadowtls_transport')&&$evidence()===$beforeTransport,'R5 additive transport migration preserves R4 billing and policy-generation evidence');
$shadowMigration->down();$shadowMigration->up();
DB::table('xse_shadowtls_transport')->insert(['node_id'=>999,'scope_id'=>999,'enabled'=>false,'generation'=>1,'operator_id'=>1,'updated_at'=>time()]);
$refused=false;try{$shadowMigration->down();}catch(RuntimeException $e){$refused=true;}
check($refused&&Schema::hasTable('xse_shadowtls_transport'),'R5 rollback refuses transport generation loss');
DB::table('xse_shadowtls_transport')->where('node_id',999)->delete();$shadowMigration->down();$shadowMigration->up();
check($evidence()===$beforeTransport,'R5 migration rollback and reapply preserve ledger');
$pubMigration=require $argv[1].'/database/migrations/2026_12_04_000028_create_xse_shadowtls_publications.php';
$pubMigration->up();
check(Schema::hasTable('xse_shadowtls_publications')&&$evidence()===$beforeTransport,'R5 publication migration preserves ledger');
DB::table('xse_shadowtls_publications')->insert(['node_id'=>999,'scope_id'=>999,'enabled'=>false,'sequence'=>1,
    'transport_generation'=>1,'product_revision'=>1,'runtime_generation'=>0,'operator_id'=>1,'updated_at'=>time()]);
$blocked=false;try{$pubMigration->down();}catch(RuntimeException $e){$blocked=true;}
check($blocked&&Schema::hasTable('xse_shadowtls_publications'),'R5 publication rollback preserves decision evidence');
DB::table('xse_shadowtls_publications')->where('node_id',999)->delete();$pubMigration->down();$pubMigration->up();
check($evidence()===$beforeTransport,'R5 publication migration reapply preserves ledger');
$networkMigration=require $argv[1].'/database/migrations/2026_12_06_000029_add_xse_network_mode.php';
$networkMigration->up();
check(Schema::hasColumn('xse_native_nodes','product_network')&&
    !DB::table('xse_native_nodes')->where('product_network',true)->exists()&&$evidence()===$beforeTransport,
    'C2 additive network mode defaults off and preserves every prior ledger field');
DB::table('xse_native_nodes')->where('node_id',11)->update(['product_network'=>true]);
$blocked=false;try{$networkMigration->down();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'Refusing to discard managed network-mode evidence');if(!$blocked)throw $e;}
check($blocked&&Schema::hasColumn('xse_native_nodes','product_network')&&
    (bool)DB::table('xse_native_nodes')->where('node_id',11)->value('product_network')&&$evidence()===$beforeTransport,
    'C2 rollback refuses to discard network-mode evidence');
// Reset the synthetic flag only in the disposable migration fixture.
DB::table('xse_native_nodes')->where('node_id',11)->update(['product_network'=>false]);
$networkMigration->down();$networkMigration->up();
check(!DB::table('xse_native_nodes')->where('product_network',true)->exists()&&$evidence()===$beforeTransport,
    'C2 unused migration rollback preserves ledger');
// Disposable Machine fixture. A retired row owns its port until a matching
// supervisor proof arrives. Replaying that proof cannot release a successor.
foreach(['2026_12_02_000017_add_xse_product_lifecycle.php','2026_12_02_000019_add_xse_product_ingress.php'] as $file){
    (require $argv[1].'/database/migrations/'.$file)->up();
}
$config->set('app.key',bin2hex(random_bytes(32)));
DB::beginTransaction();
try{
    $s=DB::table('xse_native_scopes')->where('id',1)->lockForUpdate()->first();
    $s->enabled=true;$s->runtime_generation=1;
    $node=DB::table('v2_server')->where('id',11);
    $node->update(['host'=>'fixture.invalid','server_port'=>41682,'type'=>'snell','machine_id'=>null,
        'parent_id'=>null,'enabled'=>false,'show'=>false]);
    $binding=DB::table('xse_native_nodes')->where('node_id',11);
    $hash=hash('sha256','fixture.invalid:41682');
    $binding->update(['endpoint_hash'=>$hash,'enabled'=>false,'product_managed'=>true,'product_revision'=>6,
        'product_retired_at'=>0,'product_publish'=>false]);
    $reserved=fn()=>NativeProductMachine::listenerReserved(1,[41682]);
    $poll=fn($acks)=>NativeProductMachine::reconcileListeners($s,$acks);
    check($reserved()&&$poll([])===[],'inactive draft still owns listener');
    $binding->update(['product_retired_at'=>time()-3600]);
    $probes=$poll([]);
    check($reserved()&&count($probes)===1&&$probes[0]['node_id']===11,'retirement alone never frees a listener');
    $proof=$probes[0];
    foreach(['node_id'=>12,'port'=>41683,'revision'=>5,'challenge'=>str_repeat('f',64)] as $key=>$bad){
        $poll([array_replace($proof,[$key=>$bad])]);
        check($reserved(),"reject wrong listener proof $key");
    }
    $s->runtime_generation++;
    $poll([$proof]);check($reserved(),'reject stale supervisor generation');
    $proof=$poll([])[0];
    $before=$evidence();
    check($poll([$proof])===[]&&!$reserved()&&!NativeProductMachine::endpointReserved('fixture.invalid',41682),
        'confirmed stop releases local listener and global endpoint');
    $after=$evidence();
    foreach($before['xse_native_nodes'] as $i=>$row)if($row['node_id']==11){
        check(str_starts_with($after['xse_native_nodes'][$i]['endpoint_hash'],'released:'),'unique retired reservation key');
        $after['xse_native_nodes'][$i]['endpoint_hash']=$row['endpoint_hash'];
    }
    check($before===$after,'release preserves historical billing, grants, receipts and user counters');
    $copy=(array)$node->first();unset($copy['id']);$id=DB::table('v2_server')->insertGetId($copy);
    DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>1,'endpoint_hash'=>$hash,
        'derivation_key_enc'=>'fixture','product_managed'=>true,'product_revision'=>1]);
    $poll([$proof]);
    check($reserved()&&NativeProductMachine::endpointReserved('fixture.invalid',41682)&&
        !NativeProductMachine::listenerReserved(1,[41682],$id),'old proof cannot release replacement');
}finally{DB::rollBack();}
// A never-published draft may inherit only its authenticated Machine's TLS endpoint.
if(!Schema::hasTable('v2_server_machine'))Schema::create('v2_server_machine',function(Blueprint $t){
    $t->integer('id')->primary();$t->boolean('is_active');
});
$config->set('app.debug',false);
foreach(['native_network','native_machine_integration','native_shadowtls_network','native_preview','native_product_admin'] as $flag)
    $config->set('snell-extension.'.$flag,true);
Illuminate\Support\Facades\Cache::swap(new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore()));
Illuminate\Support\Facades\Crypt::swap(new Illuminate\Encryption\Encrypter(random_bytes(32),'AES-256-CBC'));
(require $argv[1].'/database/migrations/2026_12_31_000035_create_xse_machine_tls_jobs.php')->up();
$before=$evidence();
DB::beginTransaction();
try{
    DB::table('v2_server_machine')->insert(['id'=>991,'is_active'=>true]);
    $scope=DB::table('xse_native_scopes')->where('id',1)->lockForUpdate()->first();
    $scope->machine_admission_enabled=true;$scope->enabled=true;
    $row=(array)DB::table('v2_server')->where('id',11)->first();unset($row['id']);
    $id=DB::table('v2_server')->insertGetId(array_replace($row,['host'=>'draft.example.com','port'=>'42999','server_port'=>42999,'type'=>'snell',
        'show'=>false,'enabled'=>false,'parent_id'=>null,'machine_id'=>null,'u'=>0,'d'=>0,
        'protocol_settings'=>json_encode(['backend'=>'native_preview','version'=>6,'mode'=>'default'])]));
    DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>1,'product_managed'=>true,'product_revision'=>1,'product_network'=>true,
        'derivation_key_enc'=>Illuminate\Support\Facades\Crypt::encryptString(bin2hex(random_bytes(32))),
        'endpoint_hash'=>hash('sha256','draft.example.com:42999')]);
    $draft=Server::findOrFail($id);
    $binding=DB::table('xse_native_nodes')->where('node_id',$id)->first();
    $tls=App\SnellExtension\NativeShadowTLS::class;
    $manager=App\SnellExtension\NativeMachineTLS::class;
    $host='tls.example.com';$alt='other.example.com';
    if(getenv('XSE_CI_TLS_PAIR')==='1')require __DIR__.'/managed_tls_pair/pair.php';
    $report=['allowed'=>[$host,$alt],'base'=>null,'revision'=>0,'status'=>'','sni'=>null,'ms'=>12];
    check($manager::exchange($scope,null,$report)===null,'no implicit change on enrollment');
    $job=$manager::queue($scope,1,0,'apply',$host);
    $report['sni']=$host;$report['status']='ok';
    check($manager::exchange($scope,null,$report)['action']==='probe','stale success cannot commit');
    $report['revision']=$job;
    check($manager::exchange($scope,null,$report)['action']==='commit','successful probe permits commit');
    $report['status']='applied';
    check($manager::exchange($scope,null,$report)['action']==='commit','missing endpoint cannot confirm');
    $actual=['handshake_port'=>443,'sni'=>$host];
    check($manager::exchange($scope,$actual,$report)['action']==='sync'&&$manager::view(1,991)['confirmed']===$host,'actual backend confirmed');
    $job=$manager::queue($scope,1,$job,'apply',$alt);
    $report['revision']=$job;$report['sni']=$alt;$report['status']='certificate';
    check($manager::exchange($scope,$actual,$report)['sni']===$host&&$manager::view(1,991)['reason']==='certificate','certificate failure preserves endpoint');
    $job=$manager::queue($scope,1,$job,'probe',$alt);
    $boot=$manager::exchange($scope,null,array_replace($report,['revision'=>0,'status'=>'','sni'=>null]));
    check($boot['action']==='sync'&&$boot['sni']===$host&&$boot['revision']<$job,'restart during probe restores prior endpoint');
    DB::table('xse_machine_tls_jobs')->where('id',$job)->update(['deadline'=>time()-1]);
    check($manager::exchange($scope,$actual,$report)['sni']===$host&&$manager::view(1,991)['reason']==='timeout','expired job reverts');
    $job=$manager::queue($scope,1,$job,'restore','');
    $report['revision']=$job;$report['status']='synced';$report['sni']=null;
    $manager::exchange($scope,$actual,$report);
    check($manager::view(1,991)['state']==='applying','restore needs actual local endpoint');
    $manager::exchange($scope,null,$report);
    check($manager::view(1,991)['confirmed']===''&&$manager::view(1,991)['state']==='confirmed','restore original policy');
    $tls::rememberBackend(1,['handshake_port'=>443,'sni'=>'tls.example.com']);
    $result=$tls::copyDraft($scope,$binding,$draft,$tls::inheritedRemote(1,'tls.example.com'),1);
    $tls::assertActivation($scope,$binding,$draft);
    foreach([[$job,'apply',$alt,409,'Existing ShadowTLS nodes require maintenance'],
             [$job,'probe','unknown.example.com',409,'Not approved by Machine'],
             [0,'probe',$host,409,'Refresh Machine TLS state']] as [$rev,$action,$name,$code,$why]){
        try{$manager::queue($scope,1,$rev,$action,$name);throw new RuntimeException('Unexpected policy write');}
        catch(Symfony\Component\HttpKernel\Exception\HttpException $e){
            check($e->getStatusCode()===$code&&$e->getMessage()===$why,'blocked: '.$why);
        }
    }
    $probe=$manager::queue($scope,1,$job,'probe',$host);
    $report['revision']=$probe;$report['sni']=$host;$report['status']='ok';
    $manager::exchange($scope,$actual,$report);
    check($manager::view(1,991)['state']==='verified'&&$manager::view(1,991)['confirmed']==='','probe cannot change active configuration');
    check($result['revision']===1&&$result['shadowtls']['handshake_port']===443&&!$binding->product_publish&&!$binding->enabled,
        'remote ShadowTLS inherits only verified endpoint on unpublished draft');
    $tls::rememberBackend(1,null);
    check($tls::reportedBackend(1)===null,'withdrawn Machine capability invalidates cached backend');
}finally{DB::rollBack();}
check($evidence()===$before&&!DB::table('xse_shadowtls_transport')->where('node_id',$id)->exists(),
    'draft rollback preserves historical ledger and leaves no transport');
echo "PASS $driver transactional billing suite\n";
if($driver==='mysql'){echo "PASS actual database version $version\n";}
