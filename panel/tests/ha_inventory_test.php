<?php
declare(strict_types=1);

// Exercise the actual controller with a temporary SQLite scope and real HTTP
// Request/JsonResponse. Product/telemetry collaborators are outside this test.
namespace App\SnellExtension;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\RateLimiter;

require $argv[1].'/vendor/autoload.php';
require __DIR__.'/../files/app/SnellExtension/NativeControlController.php';
function config($key,$default=null){return $key==='snell-extension.native_preview';}
function abort_unless($condition,$status,...$args){if(!$condition)throw new \RuntimeException('rejected',$status);}
function response(){return new class{function json($v){return new JsonResponse($v);}};}
class NativeShadowTLS {
    static function lab(...$a){return null;}
    static function networkPolicy(...$a){return null;}
}
class NativeNetworkMode {static function requested(...$a){return false;}}
class NativeProductMachine {
    static function id($scope){return $scope->native_machine_id;}
    static function inventory($s,$ids,...$args){return $ids;}
    static function reconcileListeners(...$args){return [];}
}
class NativeNodeDetach {static function reconcile(...$args){return [];}}
class NativeMachineAdmin {static function recoverCredential(...$args){return [];}}
class NativeLedger {static function heartbeat(...$args){}}
class NativeBuildVersion {static function observe(...$args){}}

$c=new Container();
Facade::setFacadeApplication($c);
$db=new Manager($c);
$db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
DB::swap($db->getDatabaseManager());
RateLimiter::swap(new class{
    function tooManyAttempts(...$a){return false;}
    function hit(...$a){}
});
DB::statement('CREATE TABLE xse_native_scopes(id INTEGER, kind TEXT, token_hash TEXT, enabled INTEGER, native_machine_id INTEGER, last_seen INTEGER)');
DB::statement('CREATE TABLE xse_native_nodes(scope_id INTEGER,node_id INTEGER,enabled INTEGER)');
$token=bin2hex(random_bytes(32));
DB::table('xse_native_scopes')->insert(['id'=>7,'kind'=>'machine','token_hash'=>hash('sha256',$token),'enabled'=>1,'native_machine_id'=>8]);
DB::table('xse_native_nodes')->insert(['scope_id'=>7,'node_id'=>11,'enabled'=>1]);
function inventory($token,$payload){
    $r=Request::create('/inventory','POST',$payload);
    $r->headers->set('Authorization','Bearer '.$token);
    return (new NativeControlController())->inventory($r)->getData(true);
}
foreach([[[],false],[['listener_probe'=>1],false],[['inventory_lease'=>1],false],
         [['listener_probe'=>1,'inventory_lease'=>'1'],false],[['listener_probe'=>1,'inventory_lease'=>1],true]] as [$input,$enabled]){
    $data=inventory($token,$input);
    if(($data['lease_seconds']??null)!==($enabled?60:null)||$data['nodes']!==[11]||$data['native_machine_id']!==8)throw new \RuntimeException('inventory contract');
}
try{inventory(bin2hex(random_bytes(32)),['listener_probe'=>1,'inventory_lease'=>1]);throw new \RuntimeException('unauthorized lease');}
catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;}
echo "PASS opt-in lease, legacy fields and credential rejection\n";
