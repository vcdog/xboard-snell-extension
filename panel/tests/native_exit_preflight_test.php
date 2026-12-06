<?php
declare(strict_types=1);
// Isolated in-memory SQLite fixture; no live database access.
require $argv[1].'/vendor/autoload.php';
use App\SnellExtension\NativeExitPreflight;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
$c=new Container();Container::setInstance($c);$c->instance('app',$c);Facade::setFacadeApplication($c);
$db=new Manager($c);$db->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$db->setAsGlobal();$db->bootEloquent();DB::swap($db->getDatabaseManager());
foreach([
 'xse_agents'=>'id INTEGER, enabled INTEGER',
 'xse_instances'=>'id INTEGER, desired INTEGER, ready INTEGER, observed_u INTEGER, charged_u INTEGER, observed_d INTEGER, charged_d INTEGER',
 'xse_native_reconciliation'=>'id INTEGER, state TEXT',
 'xse_native_quota_pending'=>'user_id INTEGER',
 'xse_native_reset_barriers'=>'state TEXT',
 'xse_native_quota_reservations'=>'closed_at INTEGER',
 'xse_native_maintenance'=>'id INTEGER, scope_id INTEGER, action TEXT, state TEXT, ack_at INTEGER, finished_at INTEGER, node_ids TEXT, proof TEXT',
 'xse_native_period_fences'=>'id INTEGER',
 'xse_native_billing_grants'=>'node_generation INTEGER, user_generation INTEGER',
 'xse_native_scopes'=>'id INTEGER, kind TEXT, enabled INTEGER, machine_admission_enabled INTEGER, native_machine_id INTEGER',
 'xse_native_nodes'=>'node_id INTEGER, scope_id INTEGER, enabled INTEGER, billing_enabled INTEGER, product_managed INTEGER, product_ingress INTEGER, product_activated_at INTEGER, product_retired_at INTEGER, product_publish INTEGER',
 'v2_server'=>'id INTEGER, type TEXT, show INTEGER, enabled INTEGER, machine_id INTEGER, parent_id INTEGER',
] as $table=>$definition)DB::statement("CREATE TABLE $table ($definition)");
function expectExit(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function observe():array{return NativeExitPreflight::inspect();}
function passed(array $r):bool{return $r['status']==='database_preflight_passed'&&$r['source_restore_authorized']===false&&$r['runtime_drained']===null&&$r['database_migration_verified']===null;}
function blocked(string $key):bool{return (observe()['blockers'][$key]??0)>0;}
expectExit(passed(observe()),'C8 empty schema preflight only, never authorizes restore');
DB::table('xse_native_scopes')->insert(['id'=>7,'kind'=>'machine','enabled'=>1,'machine_admission_enabled'=>1,'native_machine_id'=>2]);
DB::table('v2_server')->insert(['id'=>11,'type'=>'snell','show'=>0,'enabled'=>0,'machine_id'=>null,'parent_id'=>null]);
DB::table('xse_native_nodes')->insert(['node_id'=>11,'scope_id'=>7,'enabled'=>1,'billing_enabled'=>1,'product_managed'=>1,'product_ingress'=>0,
    'product_activated_at'=>100,'product_retired_at'=>0,'product_publish'=>1]);
expectExit(blocked('scope_admission_not_fenced')&&blocked('unsafe_or_unretired_native_nodes'),'C8 active published node blocks exit');
DB::table('xse_native_scopes')->update(['machine_admission_enabled'=>0]);
DB::table('xse_native_nodes')->update(['enabled'=>0,'product_publish'=>0,'product_retired_at'=>200]);
expectExit(blocked('used_scope_missing_completed_retirement_evidence'),'C8 stopped and retired is not proof of drain');
$proof=[['node_id'=>11,'pending_reports'=>0,'blocked_grants'=>0,'capture_sequence'=>1,'digest'=>str_repeat('a',64)]];
DB::table('xse_native_maintenance')->insert(['id'=>1,'scope_id'=>7,'action'=>'retire','state'=>'completed','ack_at'=>199,'finished_at'=>200,'node_ids'=>'[11]','proof'=>json_encode($proof)]);
expectExit(passed(observe()),'C8 completed audited retirement evidence accepted as database observation');
$proof[0]['pending_reports']=1;DB::table('xse_native_maintenance')->update(['proof'=>json_encode($proof)]);
expectExit(blocked('used_scope_missing_completed_retirement_evidence'),'C8 unresolved drain proof rejected');
$proof[0]['pending_reports']=0;DB::table('xse_native_maintenance')->update(['proof'=>json_encode($proof)]);
DB::table('xse_native_reconciliation')->insert(['id'=>1,'state'=>'pending']);
DB::table('xse_native_quota_reservations')->insert(['closed_at'=>null]);
DB::table('xse_native_period_fences')->insert(['id'=>1]);
DB::table('xse_agents')->insert(['id'=>1,'enabled'=>1]);
DB::table('xse_instances')->insert(['id'=>1,'desired'=>0,'ready'=>0,'observed_u'=>5,'charged_u'=>4,'observed_d'=>0,'charged_d'=>0]);
$r=observe();
foreach(['pending_reconciliation','open_quota_reservations','strict_history_requires_separate_review','legacy_agents_enabled','legacy_instances_active_or_unsettled'] as $k)
    expectExit(isset($r['blockers'][$k]),'C8 blocks '.$k);
expectExit(DB::table('xse_native_reconciliation')->count()===1&&DB::table('xse_native_nodes')->count()===1&&DB::table('v2_server')->count()===1,'C8 scanner preserves database history and native records');
