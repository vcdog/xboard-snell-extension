<?php
declare(strict_types=1);
// Exercise actual pinned, patched Eloquent models and native policy query.
// In-memory database with synthetic user rows only; no production connection.
require $argv[1].'/vendor/autoload.php';
use App\Models\Server;
use App\Services\ServerService;
use App\SnellExtension\Panel;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;

$c=new Container();
Container::setInstance($c);
$c->instance('app',$c);
Facade::setFacadeApplication($c);
$db=new Manager($c);
$db->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>'']);
$db->setAsGlobal();$db->bootEloquent();
DB::swap($db->getDatabaseManager());
$db->schema()->create('v2_user',function(Blueprint $t){
    $t->id();$t->string('uuid');$t->integer('group_id');$t->integer('speed_limit')->nullable();$t->integer('device_limit')->nullable();
    $t->bigInteger('expired_at')->nullable();$t->boolean('banned')->default(false);$t->bigInteger('u');$t->bigInteger('d');$t->bigInteger('transfer_enable');
});
$now=time();
$row=['group_id'=>9,'speed_limit'=>300,'device_limit'=>3,'expired_at'=>$now+3600,'banned'=>false,'u'=>10,'d'=>20,'transfer_enable'=>100];
foreach ([[],['expired_at'=>null],['expired_at'=>$now-1],['banned'=>true],['u'=>80,'d'=>20],['group_id'=>8]] as $i=>$change) {
    DB::table('v2_user')->insert(array_replace($row,$change,['id'=>$i+1,'uuid'=>sprintf('123e4567-e89b-42d3-a456-%012d',$i+1)]));
}
$n=new Server();
$n->type='snell';$n->group_ids=['9'];$n->enabled=true;
$n->protocol_settings=['backend'=>'native_preview','version'=>6,'mode'=>'default'];
if(($n->protocol_settings['backend']??null)!=='native_preview'||Panel::validNode($n))throw new RuntimeException('native backend cast or legacy guard failed');
$eligible=ServerService::getAvailableUsers($n)->sortBy('id')->values();
if($eligible->pluck('id')->all()!==[1,2]||(int)$eligible[0]->speed_limit!==300||(int)$eligible[0]->device_limit!==3)throw new RuntimeException('native entitlement query mismatch');
DB::table('v2_user')->where('id',1)->update(['banned'=>true]);
if(ServerService::getAvailableUsers($n)->pluck('id')->all()!==[2])throw new RuntimeException('native refresh mismatch');
$n->group_ids=[];
if(ServerService::getAvailableUsers($n)->isNotEmpty())throw new RuntimeException('empty group authorized');
echo "PASS pinned native model cast, legacy isolation, group/expiry/lifetime/quota/ban policy and limit fields\n";
