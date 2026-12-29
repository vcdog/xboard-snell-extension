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
if(!in_array($argv[1]??'',['seed','verify','verify-node','seed-barrier','verify-barrier','seed-quota','verify-quota','seed-watch','verify-watch','seed-compat','verify-compat','seed-compat-wire','verify-compat-wire','seed-lifecycle','verify-lifecycle','seed-product','verify-product','verify-runtime'],true)||count($argv)!==4)throw new RuntimeException('Invalid fixture mode');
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
if($argv[1]==='seed-product'){
    expect(config('snell-extension.billing_mode')==='native_compatible'&&config('snell-extension.native_product_admin')&&
        !config('snell-extension.native_period_fence'),'managed product compatible fixture');
    $now=time();
    foreach([16,17] as $id)DB::table('v2_server_group')->insert(['id'=>$id,'name'=>'isolated product '.$id,'created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_plan')->insert(['id'=>8,'name'=>'product fixture','group_id'=>16,'transfer_enable'=>1000,'reset_traffic_method'=>0,'created_at'=>$now,'updated_at'=>$now]);
    foreach([14,15] as $id)DB::table('v2_user')->insert(['id'=>$id,'email'=>'fixture'.$id.'@example.invalid','password'=>str_repeat('x',60),
        'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$id),'token'=>bin2hex(random_bytes(16)),
        'group_id'=>16,'plan_id'=>8,'expired_at'=>$now+3600,'transfer_enable'=>100000,'speed_limit'=>100,'device_limit'=>2,
        'created_at'=>$now,'updated_at'=>$now]);
    $admin=User::findOrFail(3)->createToken('xse-product-ci-admin')->plainTextToken;
    $ordinary=User::findOrFail(15)->createToken('xse-product-ci-ordinary')->plainTextToken;
    umask(0077);file_put_contents($file,json_encode(['admin_token'=>$admin,'ordinary_token'=>$ordinary,'subscription_token'=>User::findOrFail(14)->token,'ordinary_subscription_token'=>User::findOrFail(15)->token],JSON_THROW_ON_ERROR),LOCK_EX);chmod($file,0600);
}elseif($argv[1]==='verify-runtime'){
    $id=filter_var(getenv('XSE_RUNTIME_TEST_NODE_ID'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    expect($id!==false,'disposable runtime observation ID');
    $n=Server::where('type','snell')->findOrFail($id);
    $m=\Illuminate\Support\Facades\Cache::get(\App\Utils\CacheKey::get('SERVER_SNELL_METRICS',$id));
    expect(is_array($m)&&$m['active_users']===1&&$m['active_connections']===3&&$m['total_users']===4&&$m['kernel_status']===true,
        'actual HTTP runtime report reaches upstream native Metrics cache');
    expect((int)$n->u===0&&(int)$n->d===0&&$n->last_check_at>0&&!$n->last_push_at&&
        !DB::table('xse_native_receipts')->where('node_id',$id)->exists(),
        'runtime does not mutate accounting or native traffic push markers');
}elseif($argv[1]==='verify-product'){
    // The Go job runs the single-node and 16-node Machine tests against
    // the same disposable database. Verify only this fixture's unique scope,
    // not the global product-managed binding count.
    $b=DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
        ->where('b.product_managed',true)->where('n.name','m6 product fixture edited')
        ->select('b.*')->first();
    $managedCount=$b?(int)DB::table('xse_native_nodes')->where('scope_id',$b->scope_id)
        ->where('product_managed',true)->count():0;
    $lifecycleOk=$b&&$managedCount===1&&(int)$b->product_revision===5&&
        (int)$b->product_activated_at>0&&(int)$b->product_retired_at>0&&!(bool)$b->enabled&&(bool)$b->billing_enabled;
    expect((bool)$lifecycleOk,'managed node lifecycle and retirement retained'.($lifecycleOk?'':'; evidence='.
        json_encode(['count'=>$managedCount,'revision'=>$b?(int)$b->product_revision:null,
            'activated'=>$b?(int)$b->product_activated_at:null,'retired'=>$b?(int)$b->product_retired_at:null,
            'enabled'=>$b?(bool)$b->enabled:null,'billing_enabled'=>$b?(bool)$b->billing_enabled:null],
            JSON_UNESCAPED_SLASHES)));
    $n=Server::findOrFail($b->node_id);
    expect($n->name==='m6 product fixture edited'&&array_map('intval',$n->group_ids)===[16]&&
        !$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id,'native group linkage without native publication');
    expect((int)$n->u===4&&(int)$n->d===4&&totals(14)===[8,8]&&totals(15)===[0,0],
        'actual binary raw counters and 2x native user debit, excluded user unchanged');
    expect(\App\SnellExtension\NativeBilling::monthly('user',14,time())===['upload'=>8,'download'=>8],
        'actual binary native daily statistics counted once');
    expect(DB::table('xse_native_billing_grants')->where('node_id',$n->id)->count()===1&&
        DB::table('xse_native_receipts')->where('node_id',$n->id)->where('charged',true)->count()>=1&&
        DB::table('xse_native_reconciliation')->where('node_id',$n->id)->count()===0&&
        DB::table('xse_native_scopes')->where('id',$b->scope_id)->where('enabled',true)->exists(),
        'retired scope preserves grant and paid receipt replay without reconciliation');
}elseif($argv[1]==='seed-lifecycle'){
    expect(config('snell-extension.billing_mode')==='native_compatible'&&!config('snell-extension.native_period_fence'),'native-compatible lifecycle profile');
    $now=time();
    admin_setting(['plan_change_enable'=>1,'surplus_enable'=>0,'new_order_event_id'=>0,'renew_order_event_id'=>0,'change_order_event_id'=>0]);
    foreach([6=>14,7=>15] as $plan=>$group){
        DB::table('v2_server_group')->insert(['id'=>$group,'name'=>'isolated lifecycle '.$group,'created_at'=>$now,'updated_at'=>$now]);
        $p=new \App\Models\Plan();$p->id=$plan;$p->name='lifecycle '.$plan;$p->group_id=$group;
        $p->transfer_enable=$plan-5;$p->show=true;$p->renew=true;$p->sell=true;$p->capacity_limit=100;
        $p->speed_limit=($plan-5)*100;$p->device_limit=$plan-4;
        $p->prices=['monthly'=>1,'onetime'=>2,'reset_traffic'=>1];
        $p->reset_traffic_method=0;$p->saveQuietly();
    }
    DB::table('v2_user')->insert(['id'=>12,'email'=>'fixture12@example.invalid','password'=>str_repeat('x',60),
        'uuid'=>'123e4567-e89b-42d3-a456-000000000012','token'=>str_repeat('e',32),'group_id'=>null,'plan_id'=>null,
        'expired_at'=>$now-3600,'transfer_enable'=>0,'created_at'=>$now,'updated_at'=>$now]);
    // A real native sale must pass PlanService validation. The pinned schema
    // defaults capacity_limit to 0 but PlanService only treats NULL as unlimited.
    $p=\App\Models\Plan::findOrFail(6);
    (new \App\Services\PlanService($p))->validatePurchase(User::findOrFail(12),'month_price');
    expect($p->capacity_limit===100,'native plan explicitly has available capacity');
    $tokens=[];$nativeToken=bin2hex(random_bytes(32));admin_setting(['server_token'=>$nativeToken]);
    foreach([21=>14,22=>15,23=>15] as $id=>$group){
        $n=new Server();$n->id=$id;$n->name='lifecycle fixture';$n->type=$id===23?'vless':'snell';$n->host='127.0.0.1';
        $n->port=(string)(24000+$id);$n->server_port=24000+$id;$n->group_ids=[(string)$group];
        $n->rate=$id===23?'1.00':'2.00';$n->show=$id===23;$n->enabled=$id===23;
        if($id!==23)$n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];
        $n->saveQuietly();
        if($id!==23){
            $scope=$id-12;$token=bin2hex(random_bytes(32));$tokens[]=$token;
            DB::table('xse_native_scopes')->insert(['id'=>$scope,'name'=>'lifecycle fixture','kind'=>'node','token_hash'=>hash('sha256',$token),'enabled'=>true]);
            DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>$scope,'endpoint_hash'=>hash('sha256','127.0.0.1:'.(24000+$id)),
                'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),'enabled'=>true,'billing_enabled'=>true]);
        }
    }
    $admin=User::findOrFail(3)->createToken('xse-life-admin')->plainTextToken;
    $user=User::findOrFail(12)->createToken('xse-life-user')->plainTextToken;
    umask(0077);file_put_contents($file,json_encode(['scope_tokens'=>$tokens,'native_token'=>$nativeToken,'admin_token'=>$admin,'user_token'=>$user],JSON_THROW_ON_ERROR),LOCK_EX);chmod($file,0600);
}elseif($argv[1]==='verify-lifecycle'){
    $orders=DB::table('v2_order')->where('user_id',12)->orderBy('id')->get();
    expect($orders->count()===6&&$orders->pluck('status')->map(fn($v)=>(int)$v)->all()===[3,3,3,3,3,3],
        'six original native purchase renewal change and reset orders completed');
    expect($orders->pluck('type')->map(fn($v)=>(int)$v)->all()===[1,2,3,4,2,2],'native order types retained');
    $u=User::findOrFail(12);
    expect(totals(12)===[8,12]&&(int)$u->plan_id===7&&(int)$u->group_id===15&&(int)$u->transfer_enable===2147483648&&
        (int)$u->reset_count===5&&(int)$u->speed_limit===200&&(int)$u->device_limit===3&&!$u->banned&&$u->expired_at>time(),
        'native final plan quota expiry and limits');
    $logs=DB::table('v2_traffic_reset_logs')->where('user_id',12)->orderBy('id')->get();
    expect($logs->map(fn($l)=>[(int)$l->old_upload,(int)$l->old_download])->all()===[[0,0],[12,20],[2,2],[8,10],[4,6]],
        'native reset log preserves exact previous-period balances');
    expect(\App\SnellExtension\NativeBilling::monthly('user',12,time())===['upload'=>34,'download'=>50],'lifecycle retains all historical native stats');
    foreach([21=>[3,5],22=>[13,19],23=>[2,2]] as $id=>$raw){
        $n=DB::table('v2_server')->where('id',$id)->first();
        expect([(int)$n->u,(int)$n->d]===$raw,'lifecycle raw node counters '.$id);
    }
    expect(DB::table('xse_native_reconciliation')->whereIn('scope_id',[9,10])->count()===3,'late old plan reset and credential reports retained without current debit');
    expect(DB::table('xse_native_period_fences')->where('kind','user')->where('entity_id',12)->count()===0&&
        DB::table('xse_native_reset_barriers')->where('user_id',12)->count()===0&&
        DB::table('xse_native_quota_reservations')->where('user_id',12)->count()===0,'native lifecycle needs no strict execution state');
    // Real stale model race: the authoritative row receives a later native
    // increment before reset. Lock/refetch must capture the actual balance.
    $stale=User::findOrFail(12);
    DB::table('v2_user')->where('id',12)->incrementEach(['u'=>7,'d'=>9]);
    expect(app(\App\Services\TrafficResetService::class)->performReset($stale,\App\Models\TrafficResetLog::SOURCE_MANUAL),'native stale-model reset succeeds');
    $last=DB::table('v2_traffic_reset_logs')->where('user_id',12)->orderByDesc('id')->first();
    expect([(int)$last->old_upload,(int)$last->old_download]===[15,21]&&totals(12)===[0,0]&&(int)$stale->reset_count===6,
        'native reset reads locked latest counters and keeps caller model current');
    // Exercise the native optional renewal event, which otherwise runs
    // after order commit. Selected compatible users must reset atomically.
    admin_setting(['renew_order_event_id'=>1]);
    DB::table('v2_user')->where('id',12)->incrementEach(['u'=>3,'d'=>4]);
    $before=User::findOrFail(12);
    $renewal=\App\Services\OrderService::createFromRequest($before,\App\Models\Plan::findOrFail(7),'month_price');
    expect((new \App\Services\OrderService($renewal))->paid('isolated_fixture')&&
        (int)$renewal->fresh()->status===3&&totals(12)===[0,0]&&
        (int)User::findOrFail(12)->reset_count===7&&User::findOrFail(12)->expired_at>$before->expired_at,
        'configured native renewal reset runs exactly once in order transaction');
    $eventLog=DB::table('v2_traffic_reset_logs')->where('user_id',12)->orderByDesc('id')->first();
    expect([(int)$eventLog->old_upload,(int)$eventLog->old_download]===[3,4],'configured order reset captures old quota');
    // Force a native reset failure inside an order transaction. Its order
    // must stay processing, not complete with a silently failed reset.
    $order=new \App\Models\Order(['user_id'=>12,'plan_id'=>7,'trade_no'=>bin2hex(random_bytes(16)),
        'period'=>'reset_traffic','total_amount'=>100,'type'=>4,'status'=>1]);$order->saveQuietly();
    $fail=function(){throw new RuntimeException('isolated reset failure');};
    \App\Services\Plugin\HookManager::register('traffic.reset.after',$fail);
    try{
        try{(new \App\Services\OrderService($order))->open();throw new RuntimeException('unexpected order completion');}
        catch(RuntimeException $e){expect($e->getMessage()==='Native compatible order reset failed; order must not complete','failed native reset aborts compatible order opening');}
    }finally{\App\Services\Plugin\HookManager::remove('traffic.reset.after',$fail);}
    expect((int)$order->fresh()->status===1&&totals(12)===[0,0]&&(int)User::findOrFail(12)->reset_count===7,
        'failed order rolls back reset and preserves processing state');
    // Deliberately staged processing renewal, bypassing order creation only
    // to test recovery of an already-paid order independently of the above.
    $order2=new \App\Models\Order(['user_id'=>12,'plan_id'=>7,'trade_no'=>bin2hex(random_bytes(16)),
        'period'=>'monthly','total_amount'=>100,'type'=>2,'status'=>1]);$order2->saveQuietly();
    DB::table('v2_user')->where('id',12)->incrementEach(['u'=>5,'d'=>6]);
    $beforeExpiry=User::findOrFail(12)->expired_at;
    \App\Services\Plugin\HookManager::register('traffic.reset.after',$fail);
    try{
        try{(new \App\Services\OrderService($order2))->open();throw new RuntimeException('unexpected order completion');}
        catch(RuntimeException $e){expect($e->getMessage()==='Native compatible order reset failed; order must not complete','configured event failure aborts order');}
    }finally{\App\Services\Plugin\HookManager::remove('traffic.reset.after',$fail);}
    expect((int)$order2->fresh()->status===1&&totals(12)===[5,6]&&
        (int)User::findOrFail(12)->reset_count===7&&User::findOrFail(12)->expired_at===$beforeExpiry,
        'configured event rollback preserves pre-renewal expiry and balance');
    admin_setting(['renew_order_event_id'=>0]);
}elseif($argv[1]==='seed-compat-wire'){
    expect(config('snell-extension.billing_mode')==='native_compatible'&&!config('snell-extension.native_period_fence')&&config('snell-extension.native_devices'),'explicit mixed wire preview');
    $now=time();
    DB::table('v2_server_group')->insert(['id'=>13,'name'=>'isolated mixed wire fixture','created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_plan')->insert(['id'=>5,'name'=>'mixed wire fixture','group_id'=>13,'transfer_enable'=>1000,'reset_traffic_method'=>0,'created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_user')->insert(['id'=>11,'email'=>'fixture11@example.invalid','password'=>str_repeat('x',60),
        'uuid'=>'123e4567-e89b-42d3-a456-000000000011','token'=>str_repeat('d',32),'group_id'=>13,'plan_id'=>5,
        'expired_at'=>$now+3600,'transfer_enable'=>100,'device_limit'=>2,'created_at'=>$now,'updated_at'=>$now]);
    $token=bin2hex(random_bytes(32));$nativeToken=bin2hex(random_bytes(32));admin_setting(['server_token'=>$nativeToken]);
    DB::table('xse_native_scopes')->insert(['id'=>8,'name'=>'mixed wire fixture','kind'=>'node','token_hash'=>hash('sha256',$token),'enabled'=>true]);
    foreach([19=>'snell',20=>'vless'] as $id=>$type){
        $n=new Server();$n->id=$id;$n->name='mixed wire fixture';$n->type=$type;$n->host='127.0.0.1';$n->port=(string)(24000+$id);$n->server_port=24000+$id;
        $n->group_ids=['13'];$n->rate='2.00';$n->show=$type==='vless';$n->enabled=$type==='vless';
        if($type==='snell')$n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];
        $n->saveQuietly();
    }
    DB::table('xse_native_nodes')->insert(['node_id'=>19,'scope_id'=>8,'endpoint_hash'=>hash('sha256','127.0.0.1:24019'),
        'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),'enabled'=>true,'billing_enabled'=>true]);
    $admin=User::findOrFail(3)->createToken('xse-mixed-wire-ci')->plainTextToken;
    umask(0077);file_put_contents($file,json_encode(['scope_token'=>$token,'native_token'=>$nativeToken,'admin_token'=>$admin],JSON_THROW_ON_ERROR),LOCK_EX);chmod($file,0600);
}elseif($argv[1]==='verify-compat-wire'){
    expect(totals(11)===[50,50],'actual VLESS and Snell TCP weighted counters share native quota');
    foreach([19=>[8,8],20=>[17,17]] as $id=>$raw){
        $n=DB::table('v2_server')->where('id',$id)->first();
        expect([(int)$n->u,(int)$n->d]===$raw,'actual wire native raw node counter '.$id);
    }
    expect(\App\SnellExtension\NativeBilling::monthly('user',11,time())===['upload'=>50,'download'=>50],'actual wire daily user stats');
    expect(DB::table('xse_native_receipts')->where('scope_id',8)->count()>=1&&DB::table('xse_native_reconciliation')->where('scope_id',8)->count()===0,'real Snell receipts without conflict');
    expect(DB::table('xse_native_period_fences')->where('kind','user')->where('entity_id',11)->count()===0&&
        DB::table('xse_native_quota_reservations')->where('user_id',11)->count()===0,'real mixed wire uses no strict quota state');
    $devices=app(\App\Services\DeviceStateService::class);
    expect($devices->getUsersDevices([11])===[11=>['127.0.0.2']],'real Snell shutdown clears only its native IP fields');
}elseif($argv[1]==='seed-compat'){
    expect(config('snell-extension.billing_mode')==='native_compatible'&&!config('snell-extension.native_period_fence'),'explicit native-compatible fixture');
    $now=time();
    DB::table('v2_server_group')->insert(['id'=>12,'name'=>'isolated mixed protocol fixture','created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_plan')->insert(['id'=>4,'name'=>'mixed fixture','group_id'=>12,'transfer_enable'=>1000,'reset_traffic_method'=>0,'created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_user')->insert(['id'=>10,'email'=>'fixture10@example.invalid','password'=>str_repeat('x',60),
        'uuid'=>'123e4567-e89b-42d3-a456-000000000010','token'=>str_repeat('c',32),'group_id'=>12,'plan_id'=>4,
        'expired_at'=>$now+3600,'transfer_enable'=>100,'device_limit'=>2,'created_at'=>$now,'updated_at'=>$now]);
    $token=bin2hex(random_bytes(32));$nativeToken=bin2hex(random_bytes(32));
    admin_setting(['server_token'=>$nativeToken]);
    DB::table('xse_native_scopes')->insert(['id'=>7,'name'=>'mixed fixture','kind'=>'node','token_hash'=>hash('sha256',$token),'enabled'=>true]);
    foreach([17=>'snell',18=>'vless'] as $id=>$type){
        $n=new Server();$n->id=$id;$n->name='mixed fixture';$n->type=$type;$n->host='127.0.0.1';$n->port=(string)(24000+$id);$n->server_port=24000+$id;
        $n->group_ids=['12'];$n->rate='2.00';$n->show=$type==='vless';$n->enabled=$type==='vless';
        if($type==='snell')$n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];
        $n->saveQuietly();
    }
    DB::table('xse_native_nodes')->insert(['node_id'=>17,'scope_id'=>7,'endpoint_hash'=>hash('sha256','127.0.0.1:24017'),
        'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),'enabled'=>true,'billing_enabled'=>true]);
    $admin=User::findOrFail(3)->createToken('xse-mixed-ci')->plainTextToken;
    umask(0077);
    file_put_contents($file,json_encode(['scope_token'=>$token,'native_token'=>$nativeToken,'admin_token'=>$admin,'month'=>date('Y-m')],JSON_THROW_ON_ERROR),LOCK_EX);
    chmod($file,0600);
}elseif($argv[1]==='verify-compat'){
    expect(totals(10)===[50,50],'native VLESS jobs and Snell transaction share one user balance');
    $devices=app(\App\Services\DeviceStateService::class);
    expect($devices->getDeviceCount(10)===1&&$devices->getUsersDevices([10])===[10=>['192.0.2.10']],'Snell cleanup preserves native VLESS IP');
    foreach([17=>[15,15],18=>[10,10]] as $id=>$raw){
        $n=DB::table('v2_server')->where('id',$id)->first();
        expect([(int)$n->u,(int)$n->d]===$raw,'mixed node raw counters '.$id);
    }
    expect(\App\SnellExtension\NativeBilling::monthly('user',10,time())===['upload'=>50,'download'=>50],'shared daily user stats counted once');
    expect(DB::table('xse_native_receipts')->where('scope_id',7)->count()===2,'two immutable Snell receipts');
    expect(DB::table('xse_native_period_fences')->where('kind','user')->where('entity_id',10)->count()===0&&
        DB::table('xse_native_quota_reservations')->where('user_id',10)->count()===0&&
        DB::table('xse_native_reset_barriers')->where('user_id',10)->count()===0,'mixed user has no strict state');
    $ids=[];
    \App\SnellExtension\NativeQuotaBridge::flush(function($users)use(&$ids){
        $ids=$users;return \App\SnellExtension\NativeQuotaBridge::publishNative($users);
    },200);
    expect(in_array(10,$ids,true)&&in_array('10',Redis::smembers('traffic:pending_check'),true),'mixed reports reuse native pending quota set');
}elseif($argv[1]==='seed-watch'){
    expect(config('snell-extension.native_watch')===true,'explicit watch HTTP fixture');
    $now=time();
    DB::table('v2_server_group')->insert(['id'=>11,'name'=>'isolated watch fixture','created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_plan')->insert(['id'=>3,'name'=>'watch fixture','group_id'=>11,'transfer_enable'=>1000,'reset_traffic_method'=>0,'created_at'=>$now,'updated_at'=>$now]);
    foreach([8,9] as $uid)DB::table('v2_user')->insert(['id'=>$uid,'email'=>"fixture$uid@example.invalid",
        'password'=>str_repeat('x',60),'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$uid),'token'=>str_repeat((string)$uid,32),
        'group_id'=>11,'plan_id'=>3,'expired_at'=>$now+3600,'transfer_enable'=>100000,'created_at'=>$now,'updated_at'=>$now]);
    // Already-exhausted user, deliberately outside the Snell allowlist.
    // No observer mutation occurs while watching: the actual quota
    // command must publish a hint even with an unchanged fingerprint.
    DB::table('v2_user')->insert(['id'=>13,'email'=>'fixture13@example.invalid','password'=>str_repeat('x',60),
        'uuid'=>'123e4567-e89b-42d3-a456-000000000013','token'=>str_repeat('a',32),'group_id'=>11,'plan_id'=>3,
        'expired_at'=>$now+3600,'transfer_enable'=>1,'u'=>1,'d'=>0,'created_at'=>$now,'updated_at'=>$now]);
    Redis::sadd('traffic:pending_check',13);
    $token=bin2hex(random_bytes(32));
    DB::table('xse_native_scopes')->insert(['id'=>6,'name'=>'watch fixture','kind'=>'node','token_hash'=>hash('sha256',$token),'enabled'=>true]);
    $n=new Server();$n->id=16;$n->name='watch fixture';$n->type='snell';$n->host='127.0.0.1';$n->port='24016';$n->server_port=24016;
    $n->group_ids=['11'];$n->rate='1.00';$n->show=false;$n->enabled=false;
    $n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];$n->saveQuietly();
    DB::table('xse_native_nodes')->insert(['node_id'=>16,'scope_id'=>6,'endpoint_hash'=>hash('sha256','127.0.0.1:24016'),
        'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),'enabled'=>true,'billing_enabled'=>true]);
    $admin=User::findOrFail(3)->createToken('xse-watch-ci')->plainTextToken;
    umask(0077);
    file_put_contents($file,json_encode(['scope_token'=>$token,'admin_token'=>$admin],JSON_THROW_ON_ERROR),LOCK_EX);
    chmod($file,0600);
}elseif($argv[1]==='verify-watch'){
    expect(!Redis::sismember('traffic:pending_check',13)&&totals(13)===[1,0],'original quota command consumed pending exhausted user without changing counters');
    expect(totals(8)===[4,4]&&totals(9)===[8,8],'watch real old/new and healthy native counters');
    $log=DB::table('v2_traffic_reset_logs')->where('user_id',8)->first();
    expect($log&&(int)$log->old_upload===4&&(int)$log->old_download===4,'watch-driven drain included old traffic');
    $b=DB::table('xse_native_reset_barriers')->where('user_id',8)->first();
    expect($b&&$b->state==='completed'&&DB::table('xse_native_reset_targets')->where('request_id',$b->request_id)->whereNotNull('acked_at')->count()===1,'watch-driven drain ACK and native reset persisted');
    expect(DB::table('xse_native_reconciliation')->where('scope_id',6)->count()===0,'no isolated traffic in watch test');
}elseif($argv[1]==='seed-quota'){
    expect(config('snell-extension.native_quota_reservation')===true&&config('snell-extension.native_reset_barrier')===true,'explicit quota HTTP fixture');
    expect(DB::table('v2_user')->whereIn('id',[6,7])->count()===0,'fresh reserved users');
    $now=time();
    DB::table('v2_server_group')->insert(['id'=>10,'name'=>'isolated quota fixture','created_at'=>$now,'updated_at'=>$now]);
    DB::table('v2_plan')->insert(['id'=>2,'name'=>'quota fixture','group_id'=>10,'transfer_enable'=>1000,'reset_traffic_method'=>0,'created_at'=>$now,'updated_at'=>$now]);
    foreach([6,7] as $uid)DB::table('v2_user')->insert(['id'=>$uid,'email'=>"fixture$uid@example.invalid",
        'password'=>str_repeat('x',60),'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$uid),'token'=>str_repeat((string)$uid,32),
        'group_id'=>10,'plan_id'=>2,'expired_at'=>$now+3600,'transfer_enable'=>$uid===6?100:1000,'created_at'=>$now,'updated_at'=>$now]);
    $tokens=[];
    foreach([4=>14,5=>15] as $scope=>$id){
        $token=bin2hex(random_bytes(32));$tokens[]=$token;
        DB::table('xse_native_scopes')->insert(['id'=>$scope,'name'=>'quota fixture','kind'=>'node','token_hash'=>hash('sha256',$token),'enabled'=>true]);
        $n=new Server();$n->id=$id;$n->name='quota fixture';$n->type='snell';$n->host='127.0.0.1';$n->port=(string)(24000+$id);$n->server_port=24000+$id;
        $n->group_ids=['10'];$n->rate=$scope===4?'1.25':'2.00';$n->show=false;$n->enabled=false;
        $n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];$n->saveQuietly();
        DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>$scope,'endpoint_hash'=>hash('sha256','127.0.0.1:'.(24000+$id)),
            'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),'enabled'=>true,'billing_enabled'=>true]);
    }
    umask(0077);
    $admin=User::findOrFail(3)->createToken('xse-quota-ci')->plainTextToken;
    file_put_contents($file,json_encode(['scope_tokens'=>$tokens,'admin_token'=>$admin],JSON_THROW_ON_ERROR),LOCK_EX);
    chmod($file,0600);
}elseif($argv[1]==='verify-quota'){
    // Node A echoes four bytes for user 7 before, during and after
    // the blocked reset. All three exchanges are weighted at 1.25.
    expect(totals(6)===[13,13]&&totals(7)===[15,15],'actual new-period weighted native quota counters');
    $log=DB::table('v2_traffic_reset_logs')->where('user_id',6)->first();
    expect($log&&(int)$log->old_upload===41&&(int)$log->old_download===58&&
        DB::table('v2_traffic_reset_logs')->where('user_id',6)->count()===1,'real two-node reset log captures exact old weighted quota');
    $a=DB::table('v2_server')->where('id',14)->first();$b=DB::table('v2_server')->where('id',15)->first();
    expect([(int)$a->u,(int)$a->d]===[33,39]&&[(int)$b->u,(int)$b->d]===[14,19],'raw node totals match both real TCP UDP generations');
    $rows=DB::table('xse_native_quota_reservations')->whereIn('user_id',[6,7])->get();
    expect($rows->count()===6&&$rows->every(fn($r)=>$r->conflicted_at===null&&preg_match('/^[a-f0-9]{32}$/D',$r->instance_id)),'exact immutable instance-bound reservations without conflicts');
    $old=$rows->where('user_id',6)->whereNotNull('closed_at');
    $new=$rows->where('user_id',6)->whereNull('closed_at');
    expect($old->count()===2&&$new->count()===2,'only old generation closed after both runtime ACKs');
    $barrier=DB::table('xse_native_reset_barriers')->where('user_id',6)->first();
    expect($barrier&&$barrier->state==='completed'&&DB::table('xse_native_reset_targets')->where('request_id',$barrier->request_id)->whereNotNull('acked_at')->count()===2,'two real runtime drain ACKs persisted');
    $byNode=$old->keyBy('node_id');
    $ra=$byNode[14];$rb=$byNode[15];
    expect([(int)$ra->raw_limit,(int)$ra->raw_used,(int)$ra->weighted_limit,(int)$ra->weighted_used]===[40,40,50,49]&&
        [(int)$rb->raw_limit,(int)$rb->raw_used,(int)$rb->weighted_limit,(int)$rb->weighted_used]===[25,25,50,50],'weighted raw ceilings exhausted without overspend');
    expect((int)$ra->weighted_limit+(int)$rb->weighted_limit===100&&
        (int)$ra->weighted_used+(int)$rb->weighted_used===99,'one conservative fractional byte remains reserved');
    $newByNode=$new->keyBy('node_id');
    expect((int)$new->sum('weighted_limit')<=100&&(int)$new->sum('weighted_used')===26&&
        (int)$newByNode[14]->raw_used===8&&(int)$newByNode[15]->raw_used===8&&
        $newByNode[14]->grant_id!==$ra->grant_id&&$newByNode[15]->grant_id!==$rb->grant_id&&
        $newByNode[14]->instance_id===$ra->instance_id&&$newByNode[15]->instance_id!==$rb->instance_id,'new grant budgets within reset quota and only the restarted second owner changed');
    $other=$rows->where('user_id',7)->keyBy('node_id');
    expect((int)$other[14]->raw_used===24&&(int)$other[14]->weighted_used===30&&(int)$other[14]->raw_limit>=56&&
        (int)$other[14]->raw_limit-(int)$other[14]->raw_used<=40&&(int)$other[15]->raw_used===0,'healthy user monotonic topup and separate quota');
    expect(DB::table('xse_native_reconciliation')->whereIn('scope_id',[4,5])->count()===0,'no isolated or overspent report in real quota test');
    $handoff=DB::table('xse_native_quota_handoffs')->where('scope_id',4)->where('node_id',14)->first();
    $proofs=$handoff?json_decode($handoff->proofs,true,512,JSON_THROW_ON_ERROR):[];
    $proofs=array_column($proofs,null,'user_id');
    expect($handoff&&$handoff->from_instance!==$handoff->to_instance&&$handoff->to_instance===$ra->instance_id&&
        $handoff->digest===hash('sha256',$handoff->proofs)&&count($proofs)===2&&
        $proofs[6]['grant_id']===$ra->grant_id&&$proofs[6]['raw_used']===8&&$proofs[7]['raw_used']===0&&
        DB::table('xse_native_quota_handoffs')->count()===2,'exactly two clean handoffs including the withheld reset restart; copied checkpoint denied');
    // B restarts while user 6 is blocked. Its exhausted grant remains with
    // the old owner until the persisted drain proof releases it. Only user 7 transfers.
    $second=DB::table('xse_native_quota_handoffs')->where('scope_id',5)->where('node_id',15)->first();
    $proofs=$second?array_column(json_decode($second->proofs,true,512,JSON_THROW_ON_ERROR),null,'user_id'):[];
    expect($second&&$second->from_instance!==$second->to_instance&&$second->from_instance===$rb->instance_id&&
        $second->to_instance===$newByNode[15]->instance_id&&$second->to_instance===$other[15]->instance_id&&
        $second->digest===hash('sha256',$second->proofs)&&count($proofs)===1&&isset($proofs[7])&&
        $proofs[7]['grant_id']===$other[15]->grant_id&&$proofs[7]['raw_used']===0,
        'withheld reset restart transfers only the unblocked reservation');
}elseif($argv[1]==='seed-barrier'){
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
