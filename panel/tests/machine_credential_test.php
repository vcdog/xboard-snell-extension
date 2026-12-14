<?php
declare(strict_types=1);
// Isolated CLI fixture. Load Composer only, never bootstrap the panel or its DB.
use App\SnellExtension\NativeMachineAdmin as Machine;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require $argv[1].'/vendor/autoload.php';
require __DIR__.'/../files/app/SnellExtension/NativeMachineAdmin.php';
$migration=require __DIR__.'/../files/database/migrations/2026_12_14_000030_add_xse_machine_token.php';
$container=new Container();
$db=new Manager($container);
$db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
$container->instance('db',$db->getDatabaseManager());
$container->instance('db.schema',$db->getConnection()->getSchemaBuilder());
$container->instance('encrypter',new Encrypter(random_bytes(32),'AES-256-CBC'));
Facade::setFacadeApplication($container);
function expectMachine(bool $ok): void {
    if(!$ok)throw new RuntimeException('Machine credential invariant failed');
}
Schema::create('xse_native_scopes',function($t){
    $t->increments('id');$t->string('token_hash');$t->string('kind');$t->integer('native_machine_id');
    $t->boolean('enabled');$t->boolean('machine_admission_enabled');$t->integer('last_seen');
});
$table=fn()=>DB::table('xse_native_scopes')->where('id',4);
$token=bin2hex(random_bytes(32));
$old=Machine::credentialFields($token);
expectMachine($old===['token_hash'=>hash('sha256',$token)]);
DB::table('xse_native_scopes')->insert($old+['id'=>4,'kind'=>'machine','native_machine_id'=>15,
    'enabled'=>true,'machine_admission_enabled'=>true,'last_seen'=>123]);
expectMachine(Machine::recoverCredential($table()->first(),$token)===[]);
$migration->up();
$read=new ReflectionMethod(Machine::class,'verifiedToken');
$scope=$table()->first();
expectMachine($read->invoke(null,$scope)===null);
foreach(['kind'=>'node','native_machine_id'=>null,'enabled'=>false,'machine_admission_enabled'=>false] as $key=>$value){
    $invalid=clone $scope;$invalid->$key=$value;
    expectMachine(Machine::recoverCredential($invalid,$token)===[]);
}
expectMachine(Machine::recoverCredential($scope,bin2hex(random_bytes(32)))===[]);
$copy=Machine::recoverCredential($scope,$token);
expectMachine(array_keys($copy)===['machine_token_enc']&&!str_contains($copy['machine_token_enc'],$token));
$table()->update($copy);
$scope=$table()->first();
expectMachine($read->invoke(null,$scope)===$token&&$scope->last_seen===123&&$scope->token_hash===$old['token_hash']);
expectMachine(Machine::recoverCredential($scope,$token)===[]);
$next=bin2hex(random_bytes(32));
$table()->update(Machine::credentialFields($next));
expectMachine($read->invoke(null,$table()->first())===$next);
foreach([$copy['machine_token_enc'],'corrupt'] as $bad){
    $table()->update(['machine_token_enc'=>$bad]);
    expectMachine($read->invoke(null,$table()->first())===null);
    $table()->update(Machine::recoverCredential($table()->first(),$next));
    expectMachine($read->invoke(null,$table()->first())===$next);
}
$migration->down();
expectMachine(!Schema::hasColumn('xse_native_scopes','machine_token_enc')&&$table()->value('token_hash')===hash('sha256',$next));
expectMachine(Machine::heartbeat(true,0)==='never_seen'&&Machine::heartbeat(true,time())==='online'&&
    Machine::heartbeat(true,time()-61)==='offline'&&Machine::heartbeat(false,time())==='credential_disabled');
echo "PASS independent heartbeat, legacy recovery, encrypted rotation, stale/corrupt copy rejection and rollback\n";
