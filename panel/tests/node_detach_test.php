<?php
declare(strict_types=1);
// Real Laravel validation/models, synthetic in-memory SQLite data only.
require $argv[1].'/vendor/autoload.php';
if(isset($argv[2]))foreach(['NativeNodeDetach','NativeProductController','NativeProductMachine','NativeControlController','NativeMachineAdmin','NativeMaintenance','NativeShadowTLS'] as $class)
    require $argv[2].'/app/SnellExtension/'.$class.'.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use App\SnellExtension\NativeNodeDetach as D;
use App\SnellExtension\NativeProductMachine as M;
config(['database.connections.detach_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
    'cache.default'=>'array','app.debug'=>false,'snell-extension.native_preview'=>true,
    'snell-extension.native_product_admin'=>true,'snell-extension.billing_mode'=>'native_compatible',
    'snell-extension.native_quota_reservation'=>false,'snell-extension.native_quota_bridge'=>false]);
try {
DB::setDefaultConnection('detach_test');Schema::swap(DB::connection()->getSchemaBuilder());
if(DB::connection()->getDatabaseName()!==':memory:')throw new RuntimeException('Unsafe test database');
DB::statement('CREATE TABLE xse_native_scopes(id INTEGER PRIMARY KEY,kind TEXT,enabled INTEGER,native_machine_id INTEGER,machine_admission_enabled INTEGER,runtime_generation INTEGER)');
DB::statement('INSERT INTO xse_native_scopes VALUES(1,"machine",1,15,1,1)');
DB::statement('CREATE TABLE v2_server_machine(id INTEGER PRIMARY KEY,is_active INTEGER)');
DB::statement('INSERT INTO v2_server_machine VALUES(15,1)');
DB::statement('CREATE TABLE v2_server(id INTEGER PRIMARY KEY,type TEXT,host TEXT,server_port INTEGER,machine_id INTEGER,parent_id INTEGER,show INTEGER,enabled INTEGER,protocol_settings TEXT,u INTEGER,d INTEGER)');
DB::statement('CREATE TABLE xse_native_nodes(node_id INTEGER PRIMARY KEY,scope_id INTEGER,enabled INTEGER,billing_enabled INTEGER,product_managed INTEGER,product_ingress INTEGER,product_revision INTEGER,product_activated_at INTEGER,product_retired_at INTEGER,product_publish INTEGER,endpoint_hash TEXT,product_ingress_nonce TEXT,product_ingress_at INTEGER,product_ingress_offer TEXT,product_ready_at INTEGER,product_ready_grants TEXT)');
DB::statement('CREATE TABLE xse_native_maintenance(id INTEGER PRIMARY KEY,scope_id INTEGER,state TEXT)');
DB::statement('CREATE TABLE xse_native_billing_grants(grant_id TEXT PRIMARY KEY,node_id INTEGER,node_generation INTEGER,evidence TEXT)');
DB::statement('CREATE TABLE xse_native_receipts(id INTEGER PRIMARY KEY,node_id INTEGER,payload TEXT,digest TEXT,charged INTEGER)');
DB::statement('CREATE TABLE xse_native_reconciliation(id INTEGER PRIMARY KEY,scope_id INTEGER,node_id INTEGER,state TEXT)');
DB::statement('CREATE TABLE xse_native_usage_resets(id INTEGER PRIMARY KEY,node_id INTEGER)');
DB::statement('CREATE TABLE xse_native_period_fences(id INTEGER PRIMARY KEY,kind TEXT,entity_id INTEGER)');
$migration=require ($argv[2]??$argv[1]).'/database/migrations/2026_12_22_000031_create_xse_native_node_detach.php';
$migration->up();
$actor=new App\Models\User();$actor->id=900;$actor->is_admin=1;Auth::guard('sanctum')->setUser($actor);Auth::shouldUse('sanctum');
function verifyDetach($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function detachCall(int $id,int $revision=1){return (new D)->begin(Request::create('/test/detach','POST',['scope_id'=>1,'node_id'=>$id,'revision'=>$revision]))->getData(true);}
function detachScope(){return DB::table('xse_native_scopes')->first();}
function reconcileDetach(array $ack=[]){return DB::transaction(fn()=>D::reconcile(detachScope(),$ack));}
function detachedAck(array $p){return $p+['drained'=>true];}
function detachHistory(){return json_encode([DB::table('xse_native_billing_grants')->orderBy('grant_id')->get(),
    DB::table('xse_native_receipts')->orderBy('id')->get(),DB::table('v2_server')->orderBy('id')->get()]);}
foreach([11,12,13] as $id){
    DB::table('v2_server')->insert(['id'=>$id,'type'=>'snell','host'=>'node.example.invalid','server_port'=>42000+$id,
        'show'=>0,'enabled'=>0,'protocol_settings'=>'{"backend":"native_preview","version":6,"mode":"default"}','u'=>0,'d'=>0]);
    DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>1,'enabled'=>$id!==13,'billing_enabled'=>$id!==13,
        'product_managed'=>1,'product_ingress'=>0,'product_revision'=>1,'product_activated_at'=>$id===13?0:time(),
        'product_retired_at'=>0,'product_publish'=>$id!==13,'endpoint_hash'=>hash('sha256','node.example.invalid:'.(42000+$id))]);
}
DB::table('xse_native_billing_grants')->insert(['grant_id'=>str_repeat('a',64),'node_id'=>11,'evidence'=>'immutable']);
DB::table('xse_native_receipts')->insert(['id'=>1,'node_id'=>11,'payload'=>'immutable receipt','digest'=>hash('sha256','immutable receipt'),'charged'=>1]);
$history=detachHistory();
try{detachCall(11,999);throw new RuntimeException('stale revision accepted');}
catch(Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){verifyDetach($e->getStatusCode()===409,'stale detach revision rejected status '.$e->getStatusCode());}
$r=detachCall(11);
verifyDetach($r['association_state']==='draining'&&$r['revision']===2,'enabled node atomically stopped and draining');
verifyDetach(detachCall(11)===$r,'duplicate begin is idempotent');
verifyDetach(DB::table('xse_native_nodes')->where('node_id',12)->value('enabled')===1,'sibling remains enabled');
verifyDetach(detachHistory()===$history,'configuration and billing history unchanged at begin');
$p=reconcileDetach()[0];
verifyDetach(!$p['expected_unused']&&$p['require_drained'],'used node requires explicit accounting proof');
reconcileDetach([$p]);
verifyDetach(DB::table('xse_native_node_detach')->where('node_id',11)->value('state')==='draining','legacy listener-only ACK cannot detach');
$bad=detachedAck($p);$bad['challenge']=str_repeat('0',64);reconcileDetach([$bad]);
verifyDetach(DB::table('xse_native_node_detach')->where('node_id',11)->value('state')==='draining','wrong challenge rejected');
$bad=detachedAck($p);$bad['revision']--;reconcileDetach([$bad]);
verifyDetach(DB::table('xse_native_node_detach')->where('node_id',11)->value('state')==='draining','stale proof revision rejected');
$method=new ReflectionMethod(D::class,'proof');$method->setAccessible(true);
$bad=detachedAck($p);$bad['challenge']=$method->invoke(null,detachScope(),DB::table('xse_native_node_detach')->first(),intdiv(time(),60)-2,config('app.key'));
reconcileDetach([$bad]);
verifyDetach(DB::table('xse_native_node_detach')->value('state')==='draining','expired proof rejected');
DB::table('xse_native_reconciliation')->insert(['id'=>1,'scope_id'=>1,'node_id'=>11,'state'=>'pending']);
reconcileDetach([detachedAck($p)]);
verifyDetach(DB::table('xse_native_node_detach')->value('state')==='draining','unreviewed billing evidence blocks detach');
DB::table('xse_native_reconciliation')->where('id',1)->update(['state'=>'reviewed']);
reconcileDetach([detachedAck($p)]);
$b=DB::table('xse_native_nodes')->where('node_id',11)->first();
verifyDetach($b->scope_id===1&&$b->product_revision===3&&!$b->enabled&&!$b->product_retired_at,'completed detach preserves original billing scope and node');
verifyDetach(!M::endpointReserved('node.example.invalid',42011),'confirmed detach releases endpoint reservation');
reconcileDetach([detachedAck($p)]);
verifyDetach(DB::table('xse_native_nodes')->where('node_id',11)->value('product_revision')===3,'proof replay cannot mutate or double complete');
foreach([11] as $id)try{D::assertMutable($id);throw new RuntimeException('detached mutation accepted');}
catch(Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){verifyDetach($e->getStatusCode()===409,'detached activation blocked');}
verifyDetach(detachHistory()===$history,'all configuration, traffic counters, grants and receipt bytes retained');
detachCall(13);$probes=reconcileDetach();$draft=array_values(array_filter($probes,fn($p)=>$p['node_id']===13))[0];
verifyDetach($draft['expected_unused']===true,'true unused draft receives explicit absent-state proof mode');
DB::table('xse_native_scopes')->where('id',1)->increment('runtime_generation');
reconcileDetach([detachedAck($draft)]);
verifyDetach(DB::table('xse_native_node_detach')->where('node_id',13)->value('state')==='draining','scope generation fences delayed proof');
try{$migration->down();throw new RuntimeException('evidence discarded');}
catch(RuntimeException $e){verifyDetach($e->getMessage()==='Refusing to discard node detach evidence','migration rollback retains durable detach history');}
$events=require ($argv[2]??$argv[1]).'/database/migrations/2026_12_24_000032_create_xse_native_lifecycle_events.php';
$events->up();
DB::statement('CREATE TABLE xse_shadowtls_transport(node_id INTEGER PRIMARY KEY,scope_id INTEGER,enabled INTEGER,handshake_port INTEGER,target_port INTEGER)');
function rebindTest(int $id,int $rev){return (new D)->rebind(Request::create('/test/rebind','POST',['scope_id'=>1,'node_id'=>$id,'revision'=>$rev]))->getData(true);}
function deniedLifecycle(callable $f,string $label,int $status=409){
    try{$f();throw new RuntimeException('Unexpected success: '.$label);}
    catch(Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){verifyDetach($e->getStatusCode()===$status,$label);}
}
deniedLifecycle(fn()=>rebindTest(13,2),'incomplete drain rejected');
deniedLifecycle(fn()=>rebindTest(11,2),'stale rebind rejected');
$actor->is_admin=0;
deniedLifecycle(fn()=>rebindTest(11,3),'non-admin cannot rebind',403);
$actor->is_admin=1;
DB::table('v2_server')->where('id',12)->update(['server_port'=>42011]);
deniedLifecycle(fn()=>rebindTest(11,3),'conflicting port rejected');
DB::table('v2_server')->where('id',12)->update(['server_port'=>42012]);
DB::table('xse_native_scopes')->update(['machine_admission_enabled'=>0]);
deniedLifecycle(fn()=>rebindTest(11,3),'closed admission rejected');
DB::table('xse_native_scopes')->update(['machine_admission_enabled'=>1]);
$prior=DB::table('xse_native_node_detach')->where('node_id',11)->first();
$reply=rebindTest(11,3);
$restored=DB::table('xse_native_nodes')->where('node_id',11)->first();
verifyDetach($reply['association_state']==='attached'&&$reply['revision']===4&&!$restored->enabled&&!$restored->product_publish&&
    $restored->endpoint_hash===$prior->endpoint_hash&&M::endpointReserved('node.example.invalid',42011)&&detachHistory()===$history,'rebind retains history, reserves endpoint and keeps node stopped');
verifyDetach(json_decode(DB::table('xse_native_lifecycle_events')->value('evidence'))->detach==$prior,'original detach evidence archived');
deniedLifecycle(fn()=>rebindTest(11,3),'duplicate rebind cannot replay');
verifyDetach(detachCall(11,4)['association_state']==='draining','next detach needs new evidence');
try{$events->down();throw new RuntimeException('lifecycle audit lost');}
catch(RuntimeException $e){verifyDetach($e->getMessage()==='Refusing to discard lifecycle evidence','nonempty lifecycle rollback refused');}
config(['snell-extension.native_machine_integration'=>true]);
DB::statement('ALTER TABLE v2_server_machine ADD COLUMN name TEXT');
DB::statement('ALTER TABLE v2_server_machine ADD COLUMN last_seen_at INTEGER');
DB::statement('ALTER TABLE xse_native_scopes ADD COLUMN last_seen INTEGER');
DB::statement('ALTER TABLE xse_native_scopes ADD COLUMN machine_token_enc TEXT');
DB::statement('ALTER TABLE xse_native_scopes ADD COLUMN token_hash TEXT');
DB::statement('ALTER TABLE xse_native_maintenance ADD COLUMN target_scope_id INTEGER');
DB::statement('ALTER TABLE xse_native_receipts ADD COLUMN scope_id INTEGER');
DB::statement('ALTER TABLE xse_native_billing_grants ADD COLUMN scope_id INTEGER');
DB::statement('CREATE TABLE xse_native_quota_reservations(scope_id INTEGER,closed_at INTEGER)');
DB::table('v2_server_machine')->insert(['id'=>16,'name'=>'offline','is_active'=>1,'last_seen_at'=>time()-600]);
DB::table('xse_native_scopes')->insert(['id'=>2,'kind'=>'machine','native_machine_id'=>16,'enabled'=>1,
    'last_seen'=>time(),'machine_admission_enabled'=>0,'machine_token_enc'=>'fixture','token_hash'=>'old']);
function forceCall(string $name='offline'){return (new App\SnellExtension\NativeMachineAdmin)->forceRetire(Request::create('/test/force','POST',
    ['scope_id'=>2,'machine_id'=>16,'confirm_name'=>$name,'acknowledge'=>true]))->getData(true);}
deniedLifecycle(fn()=>forceCall(),'recent Snell heartbeat blocks force');
DB::table('xse_native_scopes')->where('id',2)->update(['last_seen'=>time()-600]);
deniedLifecycle(fn()=>forceCall('other'),'name confirmation required');
DB::table('v2_server_machine')->where('id',16)->update(['last_seen_at'=>time()]);
deniedLifecycle(fn()=>forceCall(),'recent native heartbeat blocks force');
DB::table('v2_server_machine')->where('id',16)->update(['last_seen_at'=>time()-600]);
DB::table('xse_native_reconciliation')->insert(['id'=>2,'scope_id'=>2,'node_id'=>99,'state'=>'pending']);
deniedLifecycle(fn()=>forceCall(),'pending reconciliation blocks force');
DB::table('xse_native_reconciliation')->where('id',2)->delete();
DB::beginTransaction();
verifyDetach(forceCall()['deleted']&&!DB::table('v2_server_machine')->where('id',16)->exists()&&
    !DB::table('xse_native_scopes')->where('id',2)->value('enabled')&&
    json_decode(DB::table('xse_native_lifecycle_events')->where('scope_id',2)->value('evidence'))->agent_drain_confirmed===false,
    'force retires with unconfirmed agent drain, retains disabled scope');
DB::rollBack();
verifyDetach(DB::table('v2_server_machine')->where('id',16)->exists()&&DB::table('xse_native_scopes')->where('id',2)->value('enabled')&&
    !DB::table('xse_native_lifecycle_events')->where('scope_id',2)->exists(),'retirement rolls back atomically');
echo "PASS isolated in-memory node detach lifecycle\n";
 }catch(Throwable $e){
 fwrite(STDERR,get_class($e).' '.basename($e->getFile()).':'.$e->getLine().' '.$e->getMessage().PHP_EOL);exit(1);
 }
