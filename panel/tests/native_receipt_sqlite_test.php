<?php
declare(strict_types=1);
// Run against the pinned Xboard Composer dependencies, on in-memory SQLite only.
require $argv[1].'/vendor/autoload.php';
require __DIR__.'/../files/app/SnellExtension/NativeReceipt.php';
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\SnellExtension\NativeReceipt;

$db=new Manager;
$db->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$db->setAsGlobal();
DB::swap($db->getDatabaseManager());
Schema::swap($db->schema());
$m=require __DIR__.'/../files/database/migrations/2026_12_01_000002_create_xse_native_tables.php';
$m->up();
$bMigration=require __DIR__.'/../files/database/migrations/2026_12_01_000003_create_xse_billing_tables.php';$bMigration->up();
$lMigration=require __DIR__.'/../files/database/migrations/2026_12_01_000005_archive_xse_receipts.php';$lMigration->up();
$rMigration=require __DIR__.'/../files/database/migrations/2026_12_01_000006_create_xse_reconciliation.php';$rMigration->up();
DB::table('xse_native_scopes')->insert(['id'=>1,'name'=>'test','kind'=>'machine','token_hash'=>str_repeat('a',64),'enabled'=>true]);
foreach ([11,12] as $id) DB::table('xse_native_nodes')->insert(['node_id'=>$id,'scope_id'=>1,'endpoint_hash'=>hash('sha256',(string)$id),'derivation_key_enc'=>'test-only']);
$rows=[['user_id'=>1,'upload'=>3,'download'=>9],['user_id'=>2,'upload'=>7,'download'=>19]];
$report=str_repeat('b',32);
$record=function($node,$r,$scope=1)use($report){return DB::transaction(function()use($node,$r,$scope,$report){DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first();return NativeReceipt::recordLocked($scope,$node,$report,$r);});};
$a=$record(11,$rows);$b=$record(11,array_reverse($rows));
if($a['status']!=='recorded'||$b['status']!=='duplicate'||$a['digest']!==$b['digest']||$a['charged']!==false||DB::table('xse_native_receipts')->count()!==1)throw new RuntimeException('idempotency failed');
foreach ([[12,$rows,1],[11,[['user_id'=>1,'upload'=>4,'download'=>9]],1],[11,$rows,2]] as [$node,$r,$scope]){
    try{$record($node,$r,$scope);throw new RuntimeException('conflict accepted');}catch(DomainException $e){}
}
if(DB::table('xse_native_receipts')->count()!==1)throw new RuntimeException('unexpected receipt');
$rMigration->down();$lMigration->down();$bMigration->down();$m->down();
echo "PASS SQLite transaction, identical retry, conflict, wrong scope and migration rollback\n";
