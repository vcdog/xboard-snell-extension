<?php
declare(strict_types=1);
// This is deliberately not an install or production test script.
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('XSE_HTTP_CI')!=='1'||
    getenv('DB_HOST')!=='127.0.0.1'||getenv('DB_DATABASE')!=='xse_http_ci'||
    getenv('DB_USERNAME')!=='xse_ci'||getenv('DB_PASSWORD')!=='ci-http-not-production')
    throw new RuntimeException('Isolated HTTP CI only');
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=xse_http_ci;charset=utf8mb4','xse_ci','ci-http-not-production',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$version=(string)$pdo->query('SELECT VERSION()')->fetchColumn();
if(!preg_match('/^10\.7\.3(?:$|[-+])/D',$version)||stripos($version,'MariaDB')===false)
    throw new RuntimeException('Expected MariaDB 10.7.3');
if(($argv[1]??'')==='preflight'){
    if($pdo->query('SHOW TABLES')->fetchAll())throw new RuntimeException('Expected empty disposable HTTP database');
    echo "PASS empty isolated HTTP database $version\n";exit;
}
if(!in_array($argv[1]??'',['seed','verify','verify-node','seed-barrier','verify-barrier'],true)||count($argv)!==4)throw new RuntimeException('Invalid fixture mode');
$root=realpath($argv[2]);$file=$argv[3];
if(!$root||basename($root)!=='upstream-panel'||!is_dir(dirname($file))||realpath(dirname($file))!==realpath(getenv('RUNNER_TEMP')))
    throw new RuntimeException('Invalid fixture path');
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Redis;
use App\SnellExtension\NativeQuotaBridge;
use App\Models\User;
use App\Models\Server;
use App\SnellExtension\NativePeriodFence;
if(config('app.env')!=='testing'||config('app.debug')!==false||
    config('database.connections.mysql.database')!=='xse_http_ci'||config('database.connections.mysql.host')!=='127.0.0.1'||
    config('database.connections.mysql.username')!=='xse_ci')throw new RuntimeException('Unexpected Laravel fixture config');
function expect(bool $v,string $label):void{if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
function totals(int $id):array{$u=DB::table('v2_user')->where('id',$id)->first();return [(int)$u->u,(int)$u->d];}
if($argv[1]==='seed-barrier'){
    expect(config('snell-extension.native_reset_barrier')===true,'explicit reset barrier HTTP fixture');
    expect(DB::table('v2_user')->whereIn('id',[4,5])->count()===0,'fresh barrier users');
    $now=time();
    foreach([4,5] as $uid)DB::table('v2_user')->insert(['id'=>$uid,'email'=>"fixture$uid@example.invalid",
        'password'=>str_repeat('x',60),'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$uid),'token'=>str_repeat((string)$uid,32),
        'group_id'=>9,'plan_id'=>1,'expired_at'=>$now+3600,'transfer_enable'=>10000000,'created_at'=>$now,'updated_at'=>$now]);
    $tokens=[];
    foreach([2=>12,3=>13] as $scope=>$id){
        $token=bin2hex(random_bytes(32));$tokens[]=$token;
        DB::table('xse_native_scopes')->insert(['id'=>$scope,'name'=>'barrier fixture','kind'=>'node','token_hash'=>hash('sha256',$token),'enabled'=>true]);
        $n=new Server();$n->id=$id;$n->name='barrier fixture';$n->type='snell';$n->host='127.0.0.1';$n->port=(string)(24000+$id);$n->server_port=24000+$id;
        $n->group_ids=['9'];$n->rate=$scope===2?'1.25':'2.00';$n->show=false;$n->enabled=false;
        $n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];$n->saveQuietly();
        DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>$scope,'endpoint_hash'=>hash('sha256','127.0.0.1:'.(24000+$id)),
            'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),'enabled'=>true,'billing_enabled'=>true]);
    }
    $admin=User::findOrFail(3)->createToken('xse-barrier-ci')->plainTextToken;
    $ordinary=User::findOrFail(5)->createToken('xse-barrier-ci')->plainTextToken;
    umask(0077);
    file_put_contents($file,json_encode(['scope_tokens'=>$tokens,'admin_token'=>$admin,'ordinary_token'=>$ordinary,
        'month'=>date('Y-m'),'day'=>date('Y-m-d')],JSON_THROW_ON_ERROR),LOCK_EX);
    chmod($file,0600);
}elseif($argv[1]==='verify-barrier'){
    expect(totals(4)===[5,5]&&totals(5)===[2,2],'new period debit and unaffected user counters');
    $log=DB::table('v2_traffic_reset_logs')->where('user_id',4)->first();
    expect($log&&(int)$log->old_upload===10&&(int)$log->old_download===16,'native reset log includes both nodes and late old usage');
    expect(DB::table('v2_traffic_reset_logs')->where('user_id',4)->count()===1,'only one reset executed');
    $b=DB::table('xse_native_reset_barriers')->where('user_id',4)->first();
    expect($b&&$b->state==='completed'&&DB::table('xse_native_reset_targets')->where('request_id',$b->request_id)->whereNotNull('acked_at')->count()===2,
        'two scoped ACKs persisted with completed native reset');
    expect(DB::table('xse_native_receipts')->whereIn('scope_id',[2,3])->count()===5,'exact two-scope report identities');
}elseif($argv[1]==='seed'){
    $expected=getenv('XSE_CI_REDIS_EXPECTED');
    $socket=getenv('XSE_CI_REDIS_SOCKET');
    $host=config('database.redis.default.host');
    $port=(int)config('database.redis.default.port');
    $isSocket=$socket!==false&&$socket!=='';
    expect($isSocket?($socket===getenv('RUNNER_TEMP').'/xse-redis-socket-ci/redis.sock'&&$host===$socket&&$port===0):
        ($host==='127.0.0.1'&&$port===6379),'actual Laravel Redis connection configuration');
    $info=Redis::info('server');
    expect(($info['redis_version']??null)===$expected&&(int)($info['tcp_port']??-1)===$port,
        'actual Laravel Redis '.$expected.($isSocket?' Unix socket':' TCP'));
    expect(DB::table('v2_user')->count()===0&&DB::table('xse_native_scopes')->count()===0,'fresh native migrations');
    admin_setting(['secure_path'=>'xse-ci-admin','force_https'=>false,'app_url'=>'http://127.0.0.1:18080']);
    $now=time();
    DB::table('v2_server_group')->insert(['id'=>9,'name'=>'fixture-group','created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_plan')->insert(['id'=>1,'name'=>'fixture-plan','group_id'=>9,'transfer_enable'=>10000000,'reset_traffic_method'=>0,'created_at'=>$now,'updated_at'=>$now]);
    foreach([1,2,3] as $id)DB::table('v2_user')->insert(['id'=>$id,'email'=>"fixture$id@example.invalid",
        'password'=>str_repeat('x',60),'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$id),'token'=>str_repeat((string)$id,32),
        'group_id'=>9,'plan_id'=>1,'is_admin'=>$id===3,'expired_at'=>$now+3600,'transfer_enable'=>10000000,'created_at'=>$now,'updated_at'=>$now]);
    $scopeToken=bin2hex(random_bytes(32));
    $secret=bin2hex(random_bytes(32));
    DB::table('xse_native_scopes')->insert(['id'=>1,'name'=>'fixture','kind'=>'node','token_hash'=>hash('sha256',$scopeToken),'enabled'=>true]);
    $n=new Server();$n->id=11;$n->name='fixture';$n->type='snell';$n->host='127.0.0.1';$n->port='24011';$n->server_port=24011;
    $n->group_ids=['9'];$n->rate='2.00';$n->show=false;$n->enabled=false;$n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];$n->saveQuietly();
    DB::table('xse_native_nodes')->insert(['node_id'=>11,'scope_id'=>1,'endpoint_hash'=>hash('sha256','127.0.0.1:24011'),
        'derivation_key_enc'=>Crypt::encryptString($secret),'enabled'=>true,'billing_enabled'=>true]);
    NativePeriodFence::install();
    $admin=User::findOrFail(3)->createToken('xse-http-ci')->plainTextToken;
    $ordinary=User::findOrFail(1)->createToken('xse-http-ci')->plainTextToken;
    umask(0077);
    file_put_contents($file,json_encode(['scope_token'=>$scopeToken,'admin_token'=>$admin,'ordinary_token'=>$ordinary,
        'month'=>date('Y-m'),'day'=>date('Y-m-d'),'node_id'=>11,'scope_id'=>1],JSON_THROW_ON_ERROR),LOCK_EX);
    chmod($file,0600);
    echo "PASS seeded real panel with synthetic users and scoped tokens\n";
}elseif($argv[1]==='verify'){
    expect(totals(1)===[8,10]&&totals(2)===[14,18]&&totals(3)===[0,0],'native counters after reset and historical approval');
    $n=DB::table('v2_server')->where('id',11)->first();
    expect([(int)$n->u,(int)$n->d]===[16,22],'raw native node total');
    $log=DB::table('v2_traffic_reset_logs')->where('user_id',1)->first();
    expect($log&&(int)$log->old_upload===6&&(int)$log->old_download===10,'real Xboard traffic reset log captures old period');
    expect(DB::table('xse_native_receipts')->count()===3,'HTTP report identities persisted exactly once');
    $decision=DB::table('xse_native_reconciliation_decisions')->first();
    expect($decision&&(int)$decision->operator_id===3&&(int)$decision->weighted_upload===4&&(int)$decision->weighted_download===6,'historical decision audited with Sanctum administrator identity');
    expect(DB::table('xse_native_reconciliation_decisions')->count()===1&&DB::table('xse_native_reconciliation')->where('state','resolved')->count()===1,'historical retry resolves once');
}else{
    expect(totals(1)===[14,26]&&totals(2)===[30,34]&&totals(3)===[0,0],'real Go native TCP UDP current-period counters');
    $n=DB::table('v2_server')->where('id',11)->first();
    expect([(int)$n->u,(int)$n->d]===[35,47],'real Go raw native node total');
    $logs=DB::table('v2_traffic_reset_logs')->where('user_id',1)->orderBy('id')->get();
    expect($logs->count()===2&&(int)$logs[1]->old_upload===16&&(int)$logs[1]->old_download===18,'second actual reset log after real Snell TCP');
    expect(DB::table('xse_native_reconciliation_decisions')->count()===1,'prior historical decision unchanged by real Go node');
    // Use the real Laravel facade and connection, not a mocked publisher.
    // No Horizon worker is running in this disposable HTTP fixture.
    expect(DB::table('xse_native_quota_pending')->count()===2,'real billing produces durable quota markers');
    expect(NativeQuotaBridge::flush([NativeQuotaBridge::class,'publishNative'])===2,'real Laravel publishes pending quota markers');
    $members=array_map('intval',Redis::smembers('traffic:pending_check'));sort($members);
    expect($members===[1,2]&&DB::table('xse_native_quota_pending')->count()===0,'actual native Redis queue and SQL marker cleanup');
    expect(NativeQuotaBridge::flush([NativeQuotaBridge::class,'publishNative'])===0,'actual native Redis queue retry idempotent');
}
