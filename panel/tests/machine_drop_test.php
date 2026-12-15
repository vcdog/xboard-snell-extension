<?php
declare(strict_types=1);
// Exercise the native adapter and extension migrations without booting Xboard or using its DB.
use App\SnellExtension\NativeMachineAdmin;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\DatabasePresenceVerifier;
use Illuminate\Validation\Factory;
use Symfony\Component\HttpKernel\Exception\HttpException;

require $argv[1].'/vendor/autoload.php';
require __DIR__.'/../files/app/SnellExtension/NativeMachineAdmin.php';
require __DIR__.'/../files/app/SnellExtension/NativeMaintenance.php';
$app=new Application();
$db=new Manager();
$db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
$app->instance('db',$db->getDatabaseManager());
$app->instance('db.schema',$db->getConnection()->getSchemaBuilder());
Facade::setFacadeApplication($app);
$validator=new Factory(new Translator(new ArrayLoader(),'en'));
$validator->setPresenceVerifier(new DatabasePresenceVerifier($db->getDatabaseManager()));
Request::macro('validate',function($rules)use($validator){return $validator->make($this->all(),$rules)->validate();});
foreach([2,3,6,17,18,19,20,22,30] as $n){
    $files=glob(__DIR__.'/../files/database/migrations/*_'.sprintf('%06d',$n).'_*.php');
    (require $files[0])->up();
}
Schema::create('v2_server_machine',function($t){
    $t->increments('id');$t->string('name');$t->boolean('is_active');$t->integer('last_seen_at')->nullable();
});
Schema::create('v2_server',function($t){$t->increments('id');$t->integer('machine_id');});

function verifyDrop(bool $ok,string $case): void {
    if(!$ok)throw new RuntimeException("Machine drop failed: $case");
}
function dropCase(string $case,bool $allowed,array $scope=[],array $binding=[],string $fixture='',bool $active=true): void {
    DB::beginTransaction();
    try{
        $host=DB::table('v2_server_machine')->where('id',14);
        $host->insert(['id'=>14,'name'=>'fixture','is_active'=>$active]);
        $scopes=DB::table('xse_native_scopes')->where('id',1);
        $scopes->insert($scope+['id'=>1,'native_machine_id'=>14,'name'=>'fixture','kind'=>'machine',
            'token_hash'=>hash('sha256','fixture'),'machine_token_enc'=>'copy','enabled'=>true,'last_seen'=>time()-14400]);
        if($binding)DB::table('xse_native_nodes')->insert($binding+['scope_id'=>1,'node_id'=>7,'product_managed'=>true,
            'endpoint_hash'=>'reserved','derivation_key_enc'=>'encrypted']);
        if($fixture==='native')DB::table('v2_server')->insert(['machine_id'=>14]);
        if(in_array($fixture,['pending','target','retired','wrong'],true)){
            DB::table('xse_native_maintenance')->insert(['scope_id'=>$fixture==='target'?2:1,
                'target_scope_id'=>$fixture==='target'?1:null,'challenge'=>'fixture','action'=>$fixture==='target'?'migrate':'retire',
                'state'=>in_array($fixture,['pending','target'],true)?'draining':'completed','node_ids'=>$fixture==='wrong'?'[8]':'[7]',
                'ack_at'=>10,'finished_at'=>11,'proof'=>'[{"node_id":7}]','resume_admission'=>false,'operator_id'=>1,'created_at'=>9]);
        }
        if(in_array($fixture,['grant','retired','wrong'],true))DB::table('xse_native_billing_grants')->insert([
            'grant_id'=>'fixture','scope_id'=>1,'node_id'=>7,'user_id'=>1,'epoch_hash'=>'fixture','rate_units'=>1,'created_at'=>1]);
        if($fixture==='receipt')DB::table('xse_native_receipts')->insert(['scope_id'=>1,'node_id'=>7,
            'report_id'=>'fixture','digest'=>'fixture','payload'=>'[]','received_at'=>1]);
        if($fixture==='conflict')DB::table('xse_native_reconciliation')->insert(['scope_id'=>1,'node_id'=>7,
            'report_id'=>'fixture','digest'=>'fixture','payload'=>'[]','reason'=>'fixture','created_at'=>1]);
        $before=$scopes->first();
        $called=false;
        try{
            $response=NativeMachineAdmin::drop(Request::create('/server/machine/drop','POST',['id'=>14]),
                function()use($host,$fixture,&$called){
                    $called=true;$host->delete();
                    return new JsonResponse(['status'=>$fixture==='rollback'?'fail':'success','data'=>true]);
                });
            verifyDrop($allowed&&$called&&$response->getData(true)['data']&&!$host->exists(),$case);
            $after=$scopes->first();
            verifyDrop($after&&$after->native_machine_id===14&&!$after->machine_admission_enabled&&
                (bool)$after->enabled===($fixture==='retired')&&$after->machine_token_enc===null&&$after->token_hash===$before->token_hash,$case);
            verifyDrop(DB::table('xse_native_nodes')->count()===($binding?1:0)&&
                DB::table('xse_native_billing_grants')->count()===($fixture==='retired'?1:0),$case);
        }catch(HttpException $e){
            verifyDrop(!$allowed&&$e->getStatusCode()===409&&$called===($fixture==='rollback')&&
                $host->exists()&&$scopes->first()==$before,$case.' '.$e->getMessage());
        }
    }finally{DB::rollBack();}
}
$closed=['machine_admission_enabled'=>false];
$retired=['product_retired_at'=>8];
$used=$retired+['billing_enabled'=>true,'product_activated_at'=>1];
dropCase('offline heartbeat',true);
dropCase('never reported',true,['last_seen'=>0]);
dropCase('disabled host',true,$closed,[],'',false);
dropCase('disabled host with fresh heartbeat',true,['last_seen'=>time()],[],'',false);
dropCase('fresh heartbeat',false,['last_seen'=>time()]);
dropCase('closed admission',true,$closed+['last_seen'=>time()]);
dropCase('ordinary node',false,[],[],'native');
dropCase('draft',false,[],['product_retired_at'=>0]);
dropCase('stopped',false,[],['product_activated_at'=>1]);
dropCase('still enabled',false,[],['enabled'=>true]+$retired);
dropCase('retired draft',true,[],$retired);
dropCase('maintenance',false,$closed,[],'pending');
dropCase('migration target',false,[],[],'target');
dropCase('orphan grant',false,[],[],'grant');
dropCase('orphan receipt',false,[],[],'receipt');
dropCase('pending reconciliation',false,$closed,[],'conflict');
dropCase('no drain',false,$closed,$used);
dropCase('different ledger',false,$closed,$used,'wrong');
dropCase('completed retirement',true,$closed,$used,'retired');
dropCase('native failure',false,[],[],'rollback');
echo "PASS native Machine drop, admission, drain, billing history and rollback\n";
