<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\ServerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class NativeControlController
{
    private const LEASE = 60;
    private static function gate(): void
    {
        abort_unless(filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN),404);
        abort_unless(config('app.debug') === false,503,'Disable app debug for native preview');
    }
    private static function reply(array $data)
    {
        return response()->json($data)->header('Cache-Control','no-store, private');
    }
    /** Scope and operation buckets prevent IP-shared throttles starving Machine inventory. */
    private static function scope(Request $r, string $bucket='control', int $limit=120): object
    {
        self::gate();
        $token = $r->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D',$token),401);
        $scope = DB::table('xse_native_scopes')->where('token_hash',hash('sha256',$token))->lockForUpdate()->first();
        abort_unless($scope && $scope->enabled,403);
        abort_unless(preg_match('/^[a-z][a-z0-9-]{0,31}$/D',$bucket) && $limit>=1 && $limit<=1200,500);
        $key='snell-native:scope:'.(int)$scope->id.':'.$bucket;
        if(RateLimiter::tooManyAttempts($key,$limit)){
            $retry=max(1,RateLimiter::availableIn($key));
            abort(response()->json(['message'=>'Too Many Attempts.','retry_after'=>$retry],429)->header('Retry-After',(string)$retry)->header('Cache-Control','no-store, private'));
        }
        RateLimiter::hit($key,60);
        return $scope;
    }
    public function index()
    {
        self::gate();
        return self::reply([
            'scopes'=>DB::table('xse_native_scopes')->select('id','name','kind','enabled','last_seen')->orderBy('id')->get()->all(),
            'nodes'=>DB::table('xse_native_nodes')->select('node_id','scope_id','enabled')->orderBy('node_id')->get()->all(),
            'billing_enabled'=>filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN),
        ]);
    }
    public function productCreateScope(Request $r)
    {
        NativeProductController::gate();
        $r->validate(['kind'=>'required|in:node,machine','native_machine_id'=>'required_if:kind,machine|sometimes|integer|min:1']);
        abort_if(($r->input('kind')==='machine')!==$r->has('native_machine_id'),422,'Native Machine identity required only for machine scope');
        return $this->createScope($r);
    }
    public function createScope(Request $r)
    {
        self::gate();
        $v=$r->validate(['name'=>'required|string|max:100','kind'=>'required|in:node,machine',
            'native_machine_id'=>'sometimes|required|integer|min:1']);
        $machineId=isset($v['native_machine_id'])?(int)$v['native_machine_id']:null;
        if($machineId!==null){
            NativeProductController::gate();
            abort_unless($v['kind']==='machine',422,'Native Machine requires machine scope');
        }
        $token=bin2hex(random_bytes(32));
        $id=DB::transaction(function()use($v,$machineId,$token){
            if($machineId!==null){
                // Serialize one extension credential per existing native Machine.
                $machine=DB::table('v2_server_machine')->where('id',$machineId)->lockForUpdate()->first();
                abort_unless($machine&&$machine->is_active,409,'Native Machine unavailable');
                abort_if(DB::table('xse_native_scopes')->where('native_machine_id',$machineId)->exists(),409,'Native Machine already bound');
            }
            $row=$v+($machineId===null?['token_hash'=>hash('sha256',$token)]:NativeMachineAdmin::credentialFields($token));
            // A bound Machine must heartbeat before its first logical Snell node is added.
            if($machineId!==null)$row['enabled']=true;
            return DB::table('xse_native_scopes')->insertGetId($row);
        },3);
        return self::reply(['scope_id'=>(int)$id,'token'=>$token,'enabled'=>$machineId!==null]+
            ($machineId!==null?['native_machine_id'=>$machineId]:[]));
    }
    public function productCreate(Request $r)
    {
        NativeProductController::gate();
        $remote=$r->validate(['inherit_shadowtls_sni'=>'sometimes|required|string|max:253']);
        return $this->createNode($r,true,$remote['inherit_shadowtls_sni']??null);
    }
    /** Copy policy, not credentials or accounting; relocate only unused drafts. */
    public function productCopy(Request $r)
    {
        NativeProductController::gate();
        abort_unless(filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN),404);
        $v=$r->validate([
            'source_scope_id'=>'required|integer|min:1','source_node_id'=>'required|integer|min:1',
            'source_revision'=>'required|integer|min:1','scope_id'=>'required|integer|min:1',
            'name'=>'required|string|max:100','host'=>'required|regex:/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D',
            'port'=>'required|integer|between:1024,65535','relocate_draft'=>'sometimes|boolean',
        ]);
        return DB::transaction(function()use($r,$v){
            $sourceId=(int)$v['source_scope_id'];$targetId=(int)$v['scope_id'];
            $ids=array_values(array_unique([$sourceId,$targetId]));sort($ids,SORT_NUMERIC);
            $scopes=[];
            foreach($ids as $id){
                $s=DB::table('xse_native_scopes')->where('id',$id)->lockForUpdate()->first();
                abort_unless($s&&$s->kind==='machine'&&NativeProductMachine::id($s)!==null,409,'Managed Machine scope required');
                NativeMaintenance::assertMutable($id);
                $scopes[$id]=$s;
            }
            abort_unless($scopes[$targetId]->enabled&&NativeProductMachine::active($scopes[$targetId]),409,'Target Machine not admitting nodes');
            $b=DB::table('xse_native_nodes')->where('scope_id',$sourceId)
                ->where('node_id',$v['source_node_id'])->lockForUpdate()->first();
            abort_unless($b&&$b->product_managed&&!$b->product_retired_at&&!$b->product_ingress,409,'Source is not a copyable managed Machine node');
            NativeNodeDetach::assertMutable((int)$b->node_id);
            abort_unless((int)$b->product_revision===(int)$v['source_revision'],409,'Stale source revision');
            $n=Server::where('type','snell')->lockForUpdate()->find($b->node_id);
            abort_unless($n&&!$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&
                ($n->protocol_settings['backend']??'')==='native_preview'&&
                hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),
                409,'Source endpoint or boundary changed');
            $sourceShadow=NativeShadowTLS::publicView((int)$n->id);
            $move=(bool)($v['relocate_draft']??false);
            abort_if($move&&$sourceShadow['enabled'],409,'ShadowTLS drafts cannot be relocated; use ordinary copy');
            if($move){
                abort_if($sourceId===$targetId||$b->enabled||$b->billing_enabled||$b->product_activated_at||
                    $b->product_publish||$b->product_ready_at||NativeStrictEvidence::nodeLocked((int)$n->id)||
                    DB::table('xse_native_billing_grants')->where('node_id',$n->id)->exists()||
                    DB::table('xse_native_receipts')->where('node_id',$n->id)->exists()||
                    (string)$n->u!=='0'||(string)$n->d!=='0',409,'Only unused drafts may be relocated');
            }
            $r->merge(['scope_id'=>$targetId,'name'=>$v['name'],'host'=>$v['host'],'port'=>$v['port'],
                'group_ids'=>array_map('intval',$n->group_ids??[]),'rate'=>(string)$n->rate,
                'version'=>(int)$n->protocol_settings['version'],'mode'=>(string)$n->protocol_settings['mode'],
                'obfs'=>empty($n->protocol_settings['obfs'])?null:$n->protocol_settings['obfs'],
                'obfs_host'=>empty($n->protocol_settings['obfs_host'])?null:$n->protocol_settings['obfs_host'],
                'udp_relay'=>false,'ingress_preview'=>false,'network_mode'=>(bool)($b->product_network??false),'code'=>null,'tags'=>$n->tags??[],
                'rate_time_enable'=>(bool)$n->rate_time_enable,'rate_time_ranges'=>$n->rate_time_enable?($n->rate_time_ranges??[]):[],
                'transfer_enable'=>$n->transfer_enable??0]);
            $response=$this->createNode($r,true);
            $result=$response->getData(true);
            abort_unless($response->isSuccessful()&&($result['state']??null)==='draft'&&($result['node_id']??0)>0,409,'Copy creation failed');
            if($sourceShadow['enabled']){
                $operator=(int)Auth::id();
                abort_unless($operator>0,403,'Authenticated operator required');
                $targetBinding=DB::table('xse_native_nodes')->where('scope_id',$targetId)
                    ->where('node_id',(int)$result['node_id'])->lockForUpdate()->first();
                $targetNode=Server::where('type','snell')->lockForUpdate()->find((int)$result['node_id']);
                abort_unless($targetBinding&&$targetNode,409,'Copied target identity unavailable');
                $transport=[
                    'enabled'=>true,
                    'handshake_port'=>$sourceShadow['handshake_port'],
                    'target_port'=>$sourceShadow['target_port'],
                    'sni'=>$sourceShadow['sni'],
                    // copyDraft always generates a fresh outer credential;
                    // this flag is retained only to satisfy the proposal shape.
                    'rotate_password'=>false,
                    'network_transport'=>(bool)($targetBinding->product_network??false),
                ];
                $copied=NativeShadowTLS::copyDraft($scopes[$targetId],$targetBinding,$targetNode,$transport,$operator);
                abort_unless((int)$copied['revision']===1,409,'Copied target revision changed');
                $result['shadowtls']=$copied['shadowtls'];
            }
            if($move)DB::table('xse_native_nodes')->where('node_id',$n->id)->update(
                ['product_retired_at'=>time(),'product_revision'=>(int)$b->product_revision+1]+NativeProductIngress::clearPublication());
            return self::reply($result+['source_node_id'=>(int)$n->id,'source_retired'=>$move,'scope_id'=>$targetId]);
        },3);
    }
    public static function v45Enabled(): bool
    {
        return filter_var(getenv('XSE_NATIVE_V45_OBFS'),FILTER_VALIDATE_BOOLEAN);
    }

    public static function v45Settings(array $input,bool $managedNetwork): array
    {
        $version=(int)$input['version'];$obfs=(string)($input['obfs']??'');
        $host=strtolower((string)($input['obfs_host']??''));
        abort_if($version!==6&&$input['mode']!=='default',422,'Mode requires Snell V6');
        abort_if(($version===4||$obfs!=='')&&(!$managedNetwork||!self::v45Enabled()),422,'Snell V4/HTTP obfs requires isolated managed network opt-in');
        abort_if(($obfs!==''&&($obfs!=='http'||!in_array($version,[4,5],true)))||
            ($host!==''&&($obfs!=='http'||!Format::validObfsHost($host))),422,'Invalid Snell HTTP obfs configuration');
        return $obfs==='http'?['obfs'=>'http','obfs_host'=>$host]:[];
    }

    public function createNode(Request $r,bool $product=false,?string $remoteSni=null)
    {
        self::gate();
        $v=$r->validate([
            'scope_id'=>'required|integer|min:1','name'=>'required|string|max:100',
            'host'=>'required|regex:/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D',
            'port'=>'required|integer|between:1024,65535','version'=>'required|integer|in:4,5,6',
            'obfs'=>'sometimes|nullable|in:http','obfs_host'=>'sometimes|nullable|string|max:253',
            'mode'=>'required|in:default,unshaped',
            'group_ids'=>'required|array|min:1|max:50','group_ids.*'=>'required|integer|min:1|distinct|exists:v2_server_group,id',
            'rate'=>'required|numeric|min:0.01|max:100','ingress_preview'=>'sometimes|boolean','network_mode'=>'sometimes|boolean','udp_relay'=>'sometimes|boolean',
        ]);
        abort_if(preg_match('/[\x00-\x1f\x7f,=\[\]]/u',$v['name']) || ((int)$v['version']!==6 && $v['mode']!=='default'),422,'Invalid name or mode');
        $ingress=!empty($v['ingress_preview']);$network=!empty($v['network_mode']);
        abort_if($network&&(!$product||$ingress||!NativeNetworkMode::enabled()||!NativeNetworkMode::validHost($v['host'])),422,'Managed network mode unavailable or invalid endpoint');
        abort_if($ingress&&(!$product||!NativeProductIngress::enabled()||!NativeProductIngress::privateIPv4($v['host'])),422,'Restricted private ingress unavailable');
        if($product){
            abort_if(trim($v['name'])!==$v['name'],422,'Invalid name');
            try{NativeBilling::rateUnits((string)$v['rate']);}catch(\DomainException $e){abort(422,'Invalid rate precision');}
        }
        $transport=self::v45Settings($v,$product&&$network);
        $udp=(bool)($v['udp_relay']??false);
        abort_if($udp&&(!$network||!NativeNetworkSubscription::udpEnabled()),422,'UDP relay requires the managed network profile');
        $advanced=$product?NativeProductPolicy::validate($r):[];
        $id=DB::transaction(function()use($v,$product,$ingress,$advanced,$network,$transport,$udp,$remoteSni){
            $s=DB::table('xse_native_scopes')->where('id',$v['scope_id'])->lockForUpdate()->first();
            abort_unless($s,404);
            $machineId=NativeProductMachine::id($s);
            abort_if($network&&($s->kind!=='machine'||$machineId===null),422,'Normal network requires native Machine');
            if($product){
                NativeMaintenance::assertMutable((int)$s->id);
                abort_if($ingress&&$s->kind!=='node',422,'Ingress preview requires single-node scope');
                abort_unless(($s->kind==='node'&&!$s->enabled)||($s->kind==='machine'&&$machineId!==null),409,
                    'Product requires fresh single-node or bound native Machine scope');
                if($machineId!==null)NativeProductMachine::assertPort($s,(int)$v['port']);
            }else abort_if($machineId!==null,409,'Use managed Machine lifecycle');
            $count=DB::table('xse_native_nodes')->where('scope_id',$s->id)
                ->where(function($q){$q->whereNull('product_retired_at')->orWhere('product_retired_at',0);})
                ->whereNotIn('node_id',NativeNodeDetach::ready()?DB::table('xse_native_node_detach')->where('state','detached')->select('node_id'):[])->count();
            $capacity=$s->kind==='node'?1:NativeProductMachine::MAX_NODES;
            abort_if($count>=$capacity,409,'Scope node capacity reached');
            $host=strtolower($v['host']);
            abort_if(NativeProductMachine::endpointReserved($host,(int)$v['port']),409,'Endpoint already registered');
            $n=new Server();
            $n->type='snell';$n->name=$v['name'];$n->host=$host;$n->port=(string)$v['port'];$n->server_port=(int)$v['port'];
            $n->machine_id=null;$n->parent_id=null;$n->group_ids=array_map('strval',$v['group_ids']);$n->rate=$v['rate'];
            // Never expose a preview node through existing subscriptions or machine sync.
            $n->show=false;$n->enabled=false;
            $n->protocol_settings=['backend'=>'native_preview','version'=>(int)$v['version'],'mode'=>$v['mode'],'udp_relay'=>$udp]+$transport;
            if($product)NativeProductPolicy::apply($n,$advanced);
            $n->saveQuietly();
            $binding=['node_id'=>$n->id,'scope_id'=>$s->id,
                'endpoint_hash'=>hash('sha256',$host.':'.(int)$v['port']),
                'derivation_key_enc'=>Crypt::encryptString(bin2hex(random_bytes(32)))];
            if($product)$binding+=['product_managed'=>true,'product_revision'=>1,'product_ingress'=>$ingress,'product_network'=>$network];
            DB::table('xse_native_nodes')->insert($binding);
            if($remoteSni!==null){
                abort_unless($product&&$network&&!$udp&&empty($v['obfs'])&&in_array((int)$v['version'],[5,6],true),422,'Incompatible ShadowTLS draft');
                $operator=(int)Auth::id();
                abort_unless($operator>0,403);
                $policy=NativeShadowTLS::inheritedRemote((int)$s->id,$remoteSni);
                $fresh=DB::table('xse_native_nodes')->where('node_id',$n->id)->lockForUpdate()->first();
                NativeShadowTLS::copyDraft($s,$fresh,$n,$policy,$operator);
            }
            return (int)$n->id;
        });
        return self::reply(['node_id'=>$id,'enabled'=>false,'published'=>false]+($remoteSni!==null?['shadowtls_inherited'=>true]:[])+($product?['revision'=>1,'state'=>'draft']:[]));
    }
    public function setEnabled(Request $r)
    {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'nullable|integer|min:1','enabled'=>'required|boolean']);
        DB::transaction(function()use($v){
            $s=DB::table('xse_native_scopes')->where('id',$v['scope_id'])->lockForUpdate()->first();
            abort_unless($s,404);
            abort_if(NativeProductMachine::id($s)!==null,409,'Use managed Machine lifecycle');
            // Generic preview toggles cannot bypass managed lifecycle,
            // even if the product admin flag was turned off later.
            foreach(DB::table('xse_native_nodes')->where('scope_id',$s->id)->get() as $b)
                abort_if($b->product_managed??false,409,'Use managed node lifecycle');
            if (!empty($v['node_id'])) {
                $q=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id']);
                abort_unless($q->exists(),404);
                $q->update(['enabled'=>(bool)$v['enabled']]);
            } else {
                DB::table('xse_native_scopes')->where('id',$s->id)->update(['enabled'=>(bool)$v['enabled']]);
            }
        });
        return self::reply(['ok'=>true]);
    }
    public function inventory(Request $r)
    {
        $probe=null;
        $response=DB::transaction(function()use($r,&$probe){
            $s=self::scope($r,'inventory',120);$lab=NativeShadowTLS::lab($r,$s);$network=NativeNetworkMode::requested($r,$s,$lab);$networkShadow=NativeShadowTLS::networkPolicy($r,$s,$network);
            $nodes=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('enabled',true)->orderBy('node_id')->pluck('node_id')->map(fn($id)=>(int)$id)->all();
            if(NativeProductMachine::id($s)!==null){
                // This is admission inventory only; the settlement credential
                // stays valid when the original Machine is disabled/deleted.
                $nodes=NativeProductMachine::inventory($s,$nodes,$lab,$network,$networkShadow);
                if($network&&NativeShadowTLS::networkEnabled())NativeShadowTLS::rememberBackend((int)$s->id,$networkShadow);
            }
            $extra=[];
            if($r->input('listener_probe')===1&&NativeProductMachine::id($s)!==null){
                if ($r->input('inventory_lease') === 1) {
                    $extra['lease_seconds'] = self::LEASE;
                    if($network&&NativeShadowTLS::networkEnabled()&&$r->has('managed_tls')){
                        $tls=NativeMachineTLS::exchange($s,$networkShadow,$r->input('managed_tls'));
                        if($tls!==null){
                            $extra['managed_tls']=$tls;
                            // Suppress unconfirmed endpoints while a rollback or restart converges.
                            $target=$tls['sni']?:($r->input('managed_tls.base')??'');
                            if($tls['action']==='sync'&&($networkShadow['sni']??'')!==$target)
                                NativeShadowTLS::rememberBackend((int)$s->id,null);
                        }
                    }
                }
                $probe=[(int)$s->id,$nodes,$r->input('settlement_faults',[]),$r->input('runtime_build')];
                $retired=NativeProductMachine::reconcileListeners($s,$r->input('stopped_listeners',[]));
                $detach=NativeNodeDetach::reconcile($s,$r->input('stopped_listeners',[]));
                $all=array_merge($retired,$detach);
                $offset=$all?(intdiv(time(),15)%(int)ceil(count($all)/64))*64:0;
                $extra['retired_listeners']=array_slice($all,$offset,64);
            }
            // Machine mode polls inventory even before child nodes exist.
            $copy=NativeMachineAdmin::recoverCredential($s,$r->bearerToken());
            DB::table('xse_native_scopes')->where('id',$s->id)->update(['last_seen'=>time()]+$copy);
            return self::reply(['scope_id'=>(int)$s->id,'kind'=>$s->kind,'nodes'=>$nodes]+$extra+
                (NativeProductMachine::id($s)!==null?['native_machine_id'=>NativeProductMachine::id($s)]:[])+($lab!==null?['transport_contract'=>1]:($networkShadow!==null?['transport_contract'=>2]:[]))+($network?['network_contract'=>1]:[]));
        });
        if($probe!==null){
            NativeLedger::heartbeat($probe[0],$probe[1],$probe[2]);
            NativeBuildVersion::observe($probe[0],$probe[3]);
        }
        return $response;
    }
    /** Read-only, scope-bound native statistics; no grants, user data or receipt mutation. */
    public function billingSummary(Request $r)
    {
        self::gate();
        NativeProductController::gate();
        abort_unless(filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN),404);
        abort_if(strlen($r->getContent())>4096,413);
        $v=$r->validate(['node_ids'=>'required|array|min:1|max:16','node_ids.*'=>'required|integer|min:1|distinct',
            'month'=>['sometimes','required','date_format:Y-m','regex:/^20[0-9]{2}-(0[1-9]|1[0-2])$/D']]);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'billing-summary',120);
            $ids=array_map('intval',$v['node_ids']);sort($ids,SORT_NUMERIC);
            $bindings=DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
                ->where('b.scope_id',$s->id)->whereIn('b.node_id',$ids)->where('b.product_managed',true)
                ->where('b.billing_enabled',true)->where('n.type','snell')->orderBy('b.node_id')->get(['b.node_id']);
            abort_unless($bindings->count()===count($ids),404,'Node outside billing scope');
            // Keep native accounting month/timezone semantics. Retired/disabled
            // admission does not erase statistics for a still-valid scope.
            $month=$v['month']??date('Y-m');$at=strtotime($month.'-01');
            $start=strtotime(date('Y-m-01',$at));$end=strtotime('+1 month',$start);
            $nodes=[];
            foreach($bindings as $b){
                $totals=NativeBilling::monthly('server',(int)$b->node_id,$start);
                abort_if($totals['upload']<0||$totals['download']<0,409,'Native statistics require review');
                $nodes[]=['node_id'=>(int)$b->node_id,'upload'=>$totals['upload'],'download'=>$totals['download']];
            }
            return self::reply(['scope_id'=>(int)$s->id,'month'=>$month,'period_start'=>$start,'period_end'=>$end,
                'timezone'=>date_default_timezone_get(),'nodes'=>$nodes]);
        },3);
    }
    /** Read-only, scope-bound native settlement evidence; never replay or debit. */
    public function billingReconcile(Request $r)
    {
        self::gate();
        NativeProductController::gate();
        abort_unless(filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN),404);
        abort_if(strlen($r->getContent())>32768,413);
        $v=$r->validate(['node_ids'=>'required|array|min:1|max:16','node_ids.*'=>'required|integer|min:1|distinct',
            'month'=>['sometimes','required','date_format:Y-m','regex:/^20[0-9]{2}-(0[1-9]|1[0-2])$/D'],
            'pending_reports'=>'sometimes|array|max:128','pending_reports.*'=>'required|array:node_id,report_id,digest',
            'pending_reports.*.node_id'=>'required|integer|min:1','pending_reports.*.report_id'=>'required|string|regex:/^[a-f0-9]{32}$/D',
            'pending_reports.*.digest'=>'required|string|regex:/^[a-f0-9]{64}$/D']);
        $ids=array_map('intval',$v['node_ids']);sort($ids,SORT_NUMERIC);
        $pending=[];$seen=[];
        foreach($v['pending_reports']??[] as $p){
            $node=(int)$p['node_id'];$key=$node.':'.$p['report_id'];
            abort_if(!in_array($node,$ids,true)||isset($seen[$key]),422,'Invalid pending report selector');
            $seen[$key]=true;$pending[]=['node_id'=>$node,'report_id'=>$p['report_id'],'digest'=>$p['digest']];
        }
        return DB::transaction(function()use($r,$v,$ids,$pending){
            $s=self::scope($r,'billing-reconcile',30);
            $bindings=DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
                ->where('b.scope_id',$s->id)->whereIn('b.node_id',$ids)->where('b.product_managed',true)
                ->where('b.billing_enabled',true)->where('n.type','snell')->get(['b.node_id']);
            abort_unless($bindings->count()===count($ids),404,'Node outside billing scope');
            try{return self::reply(NativeBillingAudit::inspectLocked((int)$s->id,$ids,$v['month']??date('Y-m'),$pending));}
            catch(\DomainException $e){abort(409,'Billing evidence unavailable');}
        },3);
    }
    public function maintenanceChallenge(Request $r)
    {
        return DB::transaction(function()use($r){
            $s=self::scope($r,'maintenance-check',120);
            abort_unless($s->kind==='machine'&&NativeProductMachine::id($s)!==null,409,'Managed Machine required');
            return self::reply(NativeMaintenance::challenge($s));
        },3);
    }
    public function maintenanceAck(Request $r)
    {
        $v=$r->validate(['challenge'=>'required|regex:/^[a-f0-9]{32}$/D','nodes'=>'present|array|max:64',
            'nodes.*'=>'required|array:node_id,pending_reports,blocked_grants,capture_sequence,digest',
            'nodes.*.node_id'=>'required|integer|min:1|distinct','nodes.*.pending_reports'=>'required|integer|in:0',
            'nodes.*.blocked_grants'=>'required|integer|in:0','nodes.*.capture_sequence'=>'required|integer|min:1',
            'nodes.*.digest'=>'required|regex:/^[a-f0-9]{64}$/D']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'maintenance-ack',120);
            return self::reply(NativeMaintenance::acknowledge($s,$v));
        },3);
    }
    /** Bounded diagnostic sample: does not renew heartbeat, grants or settlement. */
    public function machineRuntime(Request $r)
    {
        self::gate();abort_if(strlen($r->getContent())>4096,413);
        $v=$r->validate(['machine_id'=>'required|integer|min:1','runtime'=>'required|array','native_component'=>'sometimes|nullable|array']);
        $m=NativeMachineRuntime::validate($v['runtime']);$native=NativeMachineRuntime::validateNative($v['native_component']??null);
        return DB::transaction(function()use($r,$v,$m,$native){
            $s=self::scope($r,'machine-runtime',12);
            abort_unless($s->kind==='machine'&&NativeProductMachine::id($s)===(int)$v['machine_id']&&
                DB::table('v2_server_machine')->where('id',$v['machine_id'])->exists(),403,'Machine identity mismatch');
            // A paused supervisor is allowed to show diagnostic load; it
            // cannot issue grants, renew a lease or alter native host stats.
            return self::reply(NativeMachineRuntime::record($s,$m,$native));
        },1);
    }
    public function runtimeReport(Request $r)
    {
        self::gate();
        abort_if(strlen($r->getContent())>4096,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','online_users'=>'required|integer|between:0,2000',
            'connections'=>'required|integer|between:0,1000000','metrics_version'=>'sometimes|integer|in:2',
            'metrics'=>'sometimes|array:active_users,active_connections,total_users,kernel_status,applied_transport',
            'metrics.active_users'=>'required_with:metrics|integer|between:0,2000',
            'metrics.active_connections'=>'required_with:metrics|integer|between:0,1000000',
            'metrics.total_users'=>'required_with:metrics|integer|between:0,2000',
            'metrics.kernel_status'=>'required_with:metrics|boolean',
            'metrics.applied_transport'=>'sometimes|array:mode,generation,outer',
            'metrics.applied_transport.mode'=>'required_with:metrics.applied_transport|in:snell,shadowtls-v3',
            'metrics.applied_transport.generation'=>'required_with:metrics.applied_transport|integer|min:0',
            'metrics.applied_transport.outer'=>'sometimes|array:active,pending,accepted_total,handshake_completed_total,handshake_failed_total,handshake_canceled_total,admission_rejected_total,quality',
            'metrics.applied_transport.outer.quality'=>'sometimes|array',
            'metrics.applied_transport.outer.active'=>'required_with:metrics.applied_transport.outer|integer|between:0,1000000',
            'metrics.applied_transport.outer.pending'=>'required_with:metrics.applied_transport.outer|integer|between:0,1000000',
            'metrics.applied_transport.outer.accepted_total'=>'required_with:metrics.applied_transport.outer|integer|between:0,9007199254740991',
            'metrics.applied_transport.outer.handshake_completed_total'=>'required_with:metrics.applied_transport.outer|integer|between:0,9007199254740991',
            'metrics.applied_transport.outer.handshake_failed_total'=>'required_with:metrics.applied_transport.outer|integer|between:0,9007199254740991',
            'metrics.applied_transport.outer.handshake_canceled_total'=>'required_with:metrics.applied_transport.outer|integer|between:0,9007199254740991',
            'metrics.applied_transport.outer.admission_rejected_total'=>'required_with:metrics.applied_transport.outer|integer|between:0,9007199254740991']);
        $users=(int)$v['online_users'];$connections=(int)$v['connections'];
        abort_if($connections<$users||isset($v['metrics_version'])!==isset($v['metrics']),422,'Invalid runtime counts or version');
        $metrics=null;
        if(isset($v['metrics'])){
            abort_unless(count($v['metrics'])===(isset($v['metrics']['applied_transport'])?5:4),422,'Incomplete native runtime metrics');
            $m=$v['metrics'];$metrics=['active_users'=>(int)$m['active_users'],'active_connections'=>(int)$m['active_connections'],
                'total_users'=>(int)$m['total_users'],'kernel_status'=>(bool)$m['kernel_status']];
            if(isset($m['applied_transport'])){
                $metrics['applied_transport']=['mode'=>$m['applied_transport']['mode'],'generation'=>(int)$m['applied_transport']['generation']];
                if(isset($m['applied_transport']['outer'])){
                    $o=$m['applied_transport']['outer'];
                    $outer=array_map('intval',array_diff_key($o,['quality'=>true]));
                    // Preserve types for strict quality validation in acceptLocked().
                    if(array_key_exists('quality',$o))$outer['quality']=$o['quality'];
                    $metrics['applied_transport']['outer']=$outer;
                }
            }
            abort_if($metrics['active_users']>$users||$metrics['active_connections']!==$connections||
                (!$metrics['kernel_status']&&($connections!==0||$metrics['total_users']!==0)),422,'Inconsistent runtime metrics');
        }
        return DB::transaction(function()use($r,$v,$users,$connections,$metrics){
            $s=self::scope($r,'runtime-telemetry',120);
            $sample=NativeRuntimeTelemetry::acceptLocked($s,(int)$v['node_id'],$users,$connections,$metrics,'http');
            // Keep the old strict Go decoder compatible: opt-in only.
            return self::reply(['node_id'=>(int)$v['node_id'],'observed_at'=>$sample['observed_at']]+
                ($metrics===null?[]:['metrics_version'=>2,'report_interval'=>$sample['report_interval'],'cache_ttl'=>$sample['cache_ttl']]));
        },3);
    }
    public function snapshot(Request $r)
    {
        self::gate();
        $v=$r->validate(['node_id'=>'required|integer|min:1','nonce'=>'required|regex:/^[a-f0-9]{32}$/D','billing'=>'sometimes|boolean','reset_drain'=>'sometimes|boolean','quota_reservation'=>'sometimes|boolean','quota_instance'=>'sometimes|regex:/^[a-f0-9]{32}$/D','ingress_ip'=>'sometimes|required|string|max:15','udp_contract'=>'sometimes|integer|in:1']);
        $response=DB::transaction(function()use($r,$v){
            $s=self::scope($r,'snapshot',240);$lab=NativeShadowTLS::lab($r,$s);$network=NativeNetworkMode::requested($r,$s,$lab);$networkShadow=NativeShadowTLS::networkPolicy($r,$s,$network);
            $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->where('enabled',true)->first();
            abort_unless($b,404);
            $n=Server::where('type','snell')->lockForUpdate()->find($b->node_id);
            abort_unless($n && !$n->show && !$n->enabled && !$n->machine_id && !$n->parent_id && ($n->protocol_settings['backend']??'')==='native_preview',409);
            if(NativeProductMachine::id($s)!==null){
                abort_unless($b->product_managed,409,'Managed Machine required');
                NativeProductMachine::assertPort($s,(int)$n->server_port,(int)$n->id);
            }
            NativeNetworkMode::assertSnapshot($s,$b,$n,$network);
            NativeProductIngress::assertSnapshot($s,$b,$n,$v['ingress_ip']??null);
            $p=$n->protocol_settings;
            try{$strict=NativeBillingMode::assertConfiguration();}
            catch(\DomainException $e){abort(409,'Invalid billing profile');}
            abort_if(($b->product_managed??false)&&($strict||empty($v['billing'])||!$b->billing_enabled||$b->product_retired_at),409,'Managed node requires compatible billing');
            abort_if(!$strict&&(!empty($v['reset_drain'])||!empty($v['quota_reservation'])),409,'Strict billing profile required');
            abort_if(!empty($v['reset_drain'])&&empty($v['billing']),422,'Reset drain requires billing');
            abort_if($strict&&NativeResetBarrier::enabled()&&!empty($v['billing'])&&empty($v['reset_drain']),409,'Reset drain capable node required');
            $quota=!empty($v['quota_reservation']);
            abort_if($quota&&(empty($v['billing'])||empty($v['reset_drain'])||empty($v['quota_instance'])),422,'Quota requires billing, reset drain and instance');
            abort_if(!$quota&&isset($v['quota_instance']),422,'Unexpected quota instance');
            abort_if($quota&&(!NativeQuotaReservation::enabled()||!NativeResetBarrier::enabled()||
                !NativePeriodFence::enabled()||!filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN)),409,'Quota preview not enabled');
            $snellTransport=self::v45Settings($p,$network);
            $shadow=NativeShadowTLS::offer($s,$b,$n,$lab,!empty($v['billing']),$strict,$networkShadow);
            abort_if($shadow!==null&&($snellTransport!==[]||(int)$p['version']===4),409,'Incompatible Snell transports');
            $users=[];
            // Authoritative native entitlement filter, including configured limits.
            foreach(($b->product_managed&&NativeProductPolicy::capped($n))?[]:ServerService::getAvailableUsers($n) as $u){
                $uuid=(string)$u->uuid;
                abort_unless(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$uuid),409,'Invalid user credential');
                $users[]=['id'=>(int)$u->id,'uuid'=>$uuid,'speed_limit'=>(int)($u->speed_limit??0),'device_limit'=>(int)($u->device_limit??0)];
                abort_if(count($users)>2000,409,'Preview user capacity exceeded');
            }
            usort($users,fn($a,$b)=>$a['id']<=>$b['id']);
            if (!empty($v['billing'])) {
                try {$users=NativeBilling::issueLocked($b,$n,$users,$quota,$v['quota_instance']??null);}
                catch (\DomainException $e){abort(409,'Billing grant unavailable');}
                catch (\OverflowException $e){abort(507,'Grant capacity exhausted');}
            } elseif ($b->billing_enabled ?? false) {abort(409,'Billing-enabled node requires billing snapshot');}
            else {
                abort_if(!$strict&&NativeStrictEvidence::nodeLocked((int)$n->id),409,'Fenced node requires strict profile');
                $users=$strict?NativeQuotaReservation::unreservedObservationLocked($users):NativeBillingMode::compatibleObservationLocked($users);
            }
            $now=time();
            DB::table('xse_native_scopes')->where('id',$s->id)->update(['last_seen'=>$now]);
            $reply=['scope_id'=>(int)$s->id,'node_id'=>(int)$n->id,'nonce'=>$v['nonce'],
                'lease_seconds'=>self::LEASE,'version'=>(int)$p['version'],'mode'=>(string)$p['mode'],
                'port'=>(int)$n->server_port,'derivation_key'=>Crypt::decryptString($b->derivation_key_enc),'users'=>$users];
            if($snellTransport!==[])$reply['obfs']=$snellTransport['obfs'];
            if($b->product_ingress??false){
                NativeProductIngress::offerLocked($b,$v['nonce'],$users,$now);
                $reply['ingress_ip']=(string)$n->host;
            }
            if($network){$reply['network_contract']=1;
                $udp=isset($v['udp_contract'])&&$shadow===null&&NativeNetworkSubscription::udpEnabled()&&($p['udp_relay']??false)===true;
                if($udp)$reply['udp_relay']=true;
                if(NativeNetworkSubscription::offerLocked($s,$b,$n,$v['nonce'],$users,$now,$udp))$reply['network_subscription_ready']=true;
            }
            if($lab!==null||$networkShadow!==null){$reply['transport_contract']=$networkShadow!==null?2:1;$reply['transport_generation']=NativeShadowTLS::publicView((int)$n->id)['generation'];}
            if($shadow!==null){$reply['shadowtls']=$shadow;
                if(!$network&&NativeShadowTLSSubscription::offerLocked($s,$b,$n,$v['nonce'],$users,$now))$reply['shadowtls_subscription_ready']=true;
            }
            if($quota)$reply['quota_instance']=$v['quota_instance'];
            if(!empty($v['reset_drain'])){
                try{$reply['drain_targets']=NativeResetBarrier::targetsLocked((int)$s->id,(int)$n->id);}
                catch(\DomainException $e){abort(409,'Reset drain unavailable');}
            }
            return self::reply($reply);
        });
        // Discover after releasing billing locks. Preserve the strict JSON contract.
        return $response->header('X-Snell-Watch',
            !empty($v['billing']) && NativeWatchSettings::advertise() ? '1' : '0');
    }
    public function shadowTLSReady(Request $r)
    {
        self::gate();abort_if(strlen($r->getContent())>65536,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','nonce'=>'required|regex:/^[a-f0-9]{32}$/D',
            'generation'=>'required|integer|min:1','user_ids'=>'present|array|max:2000','user_ids.*'=>'required|integer|min:1|distinct']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'shadowtls-ready',240);
            NativeShadowTLSSubscription::readyLocked($s,$v);
            return self::reply(['ok'=>true]);
        },1);
    }
    public function networkReady(Request $r)
    {
        self::gate();abort_if(strlen($r->getContent())>65536,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','nonce'=>'required|regex:/^[a-f0-9]{32}$/D',
            'user_ids'=>'present|array|max:2000','user_ids.*'=>'required|integer|min:1|distinct']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'network-ready',240);
            $v+=$r->validate(['udp_relay'=>'sometimes|boolean']);
            NativeNetworkSubscription::readyLocked($s,$v);
            return self::reply(['ok'=>true]);
        },1);
    }
    public function ingressReady(Request $r)
    {
        self::gate();
        abort_if(strlen($r->getContent())>65536,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','nonce'=>'required|regex:/^[a-f0-9]{32}$/D',
            'listen_ip'=>'required|string|max:15','user_ids'=>'present|array|max:2000',
            'user_ids.*'=>'required|integer|min:1|distinct']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'ingress-ready',240);
            NativeProductIngress::readyLocked($s,$v);
            return self::reply(['ok'=>true]);
        },3);
    }
    public function devices(Request $r)
    {
        self::gate();
        abort_if(strlen($r->getContent())>524288,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','rows'=>'present|array|max:2000']);
        // Redis is an observational state store; do not retry a mixed SQL /
        // Redis transaction automatically. Next complete report repairs state.
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'devices',120);
            try{return self::reply(NativeDeviceAdapter::syncLocked((int)$s->id,(int)$v['node_id'],$v['rows']));}
            catch(\InvalidArgumentException $e){abort(422,'Invalid device state');}
            catch(\DomainException $e){abort(409,'Device scope or policy conflict');}
        },1);
    }
    public function report(Request $r)
    {
        self::gate();
        abort_if(strlen($r->getContent())>524288,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','report_id'=>'required|regex:/^[a-f0-9]{32}$/D','rows'=>'required|array|min:1|max:2000']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'report',240);
            try {
                $receipt=NativeReceipt::recordLocked((int)$s->id,(int)$v['node_id'],$v['report_id'],$v['rows']);
            } catch (\InvalidArgumentException $e) { abort(422,'Invalid report'); }
              catch (\DomainException $e) { abort(409,'Report conflict or node outside scope'); }
              catch (\OverflowException $e) { abort(507,'Receipt capacity exhausted'); }
            return self::reply($receipt);
        });
    }
    public function settle(Request $r)
    {
        self::gate();
        abort_unless(filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN),404);
        abort_if(strlen($r->getContent())>524288,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','report_id'=>'required|regex:/^[a-f0-9]{32}$/D',
            'rows'=>'required|array|min:1|max:2000','grants'=>'required|array|min:1|max:2000','isolate'=>'sometimes|boolean']);
        try {
            return DB::transaction(function()use($r,$v){
                $s=self::scope($r,'settle',480);
                try {$receipt=NativeBilling::settleLocked((int)$s->id,(int)$v['node_id'],$v['report_id'],$v['rows'],$v['grants'],!empty($v['isolate']));}
                catch (NativeBillingPeriodConflict $e){throw $e;}
                catch (\InvalidArgumentException $e){abort(422,'Invalid billing report');}
                catch (\DomainException $e){abort(409,'Billing conflict; reconcile pending report');}
                catch (\OverflowException $e){abort(507,'Receipt capacity exhausted');}
                return self::reply($receipt);
            },3);
        } catch (NativeBillingPeriodConflict $e) {
            // The debit transaction has completely rolled back. Preserve
            // evidence in a separate authenticated transaction, NOT an ACK.
            return DB::transaction(function()use($r,$v){
                $s=self::scope($r,'settle-reconciliation',120);
                try{NativeReconciliation::stageLocked((int)$s->id,(int)$v['node_id'],$v['report_id'],$v['rows'],$v['grants']);}
                catch(\InvalidArgumentException $e){abort(422,'Invalid reconciliation report');}
                catch(\DomainException $e){abort(409,'Reconciliation conflict');}
                catch(\OverflowException $e){abort(507,'Reconciliation capacity exhausted');}
                return self::reply(['status'=>'reconciliation_required'])->setStatusCode(409);
            },3);
        }
    }

    public function resetStatus(Request $r)
    {
        self::gate();
        $v=$r->validate(['user_id'=>'required|integer|min:1']);
        try{return self::reply(NativeResetBarrier::status((int)$v['user_id']));}
        catch(\DomainException $e){abort(409,'Reset barrier unavailable');}
    }
    public function quotaRecovery(Request $r)
    {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1',
            'instance_id'=>'required|regex:/^[a-f0-9]{32}$/D','user_id'=>'sometimes|integer|min:1',
            'after'=>'sometimes|regex:/^[a-f0-9]{64}$/D','limit'=>'sometimes|integer|between:1,200']);
        try{return self::reply(NativeQuotaRecovery::inspect((int)$v['scope_id'],(int)$v['node_id'],$v['instance_id'],
            isset($v['user_id'])?(int)$v['user_id']:null,$v['after']??null,(int)($v['limit']??100)));}
        catch(\InvalidArgumentException $e){abort(422,'Invalid quota recovery query');}
        catch(\DomainException $e){abort(409,'Quota recovery evidence unavailable');}
    }
    public function quotaHandoff(Request $r)
    {
        self::gate();
        abort_if(strlen($r->getContent())>524288,413);
        $v=$r->validate(['node_id'=>'required|integer|min:1','from_instance'=>'required|regex:/^[a-f0-9]{32}$/D',
            'to_instance'=>'required|regex:/^[a-f0-9]{32}$/D','proofs'=>'present|array|max:2000']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'quota-handoff',240);
            try{return self::reply(NativeQuotaReservation::handoffLocked((int)$s->id,(int)$v['node_id'],
                $v['from_instance'],$v['to_instance'],$v['proofs']));}
            catch(\InvalidArgumentException $e){abort(422,'Invalid quota handoff proof');}
            catch(\DomainException $e){abort(409,'Quota handoff conflict or unavailable');}
        },3);
    }
    public function drainTargets(Request $r)
    {
        $v=$r->validate(['node_id'=>'required|integer|min:1']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'drain-targets',240);
            try{return self::reply(['targets'=>NativeResetBarrier::targetsLocked((int)$s->id,(int)$v['node_id'])]);}
            catch(\DomainException $e){abort(409,'Reset drain unavailable');}
        },3);
    }
    public function drainAck(Request $r)
    {
        $v=$r->validate(['node_id'=>'required|integer|min:1','request_id'=>'required|regex:/^[a-f0-9]{32}$/D',
            'grant_id'=>'required|regex:/^[a-f0-9]{64}$/D','revision'=>'required|integer|min:0']);
        return DB::transaction(function()use($r,$v){
            $s=self::scope($r,'drain-ack',480);
            try{return self::reply(NativeResetBarrier::acknowledgeLocked((int)$s->id,(int)$v['node_id'],
                $v['request_id'],$v['grant_id'],(int)$v['revision']));}
            catch(\InvalidArgumentException $e){abort(422,'Invalid reset ACK');}
            catch(\DomainException $e){abort(409,'Reset ACK conflict');}
        },3);
    }

    public function reconciliationDetail(Request $r)
    {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','report_id'=>'required|regex:/^[a-f0-9]{32}$/D']);
        try{return self::reply(NativeReconciliation::detail((int)$v['scope_id'],$v['report_id']));}
        catch(\DomainException $e){abort(409,'Reconciliation evidence unavailable');}
    }


    public function reconciliationPending(Request $r)
    {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','after'=>'sometimes|integer|min:0','limit'=>'sometimes|integer|between:1,200']);
        return self::reply(NativeHistoricalReview::pending((int)$v['scope_id'],(int)($v['after']??0),(int)($v['limit']??100)));
    }

    public function reconciliationResolve(Request $r)
    {
        self::gate();
        abort_unless(filter_var(config('snell-extension.native_historical_review',false),FILTER_VALIDATE_BOOLEAN),404);
        $operator=Auth::guard('sanctum')->user();
        abort_unless($operator&&$operator->is_admin,403);
        $v=$r->validate(['scope_id'=>'required|integer|min:1','report_id'=>'required|regex:/^[a-f0-9]{32}$/D',
            'user_id'=>'required|integer|min:1','digest'=>'required|regex:/^[a-f0-9]{64}$/D',
            'action'=>'required|in:historical,waive,adjusted','record_day'=>'required_if:action,historical,adjusted|nullable|date_format:Y-m-d',
            'adjustment'=>'required_if:action,adjusted|array:policy_hash,rate_units,upload,download',
            'adjustment.policy_hash'=>'required_with:adjustment|regex:/^[a-f0-9]{64}$/D',
            'adjustment.rate_units'=>'required_with:adjustment|integer|min:1|max:10000',
            'adjustment.upload'=>'required_with:adjustment|integer|min:0|max:1099511627776',
            'adjustment.download'=>'required_with:adjustment|integer|min:0|max:1099511627776',
            'reason'=>'required|string|max:500']);
        $a=$v['adjustment']??null;
        abort_if(($v['action']==='adjusted')!==($a!==null)||($a!==null&&count($a)!==4),422,'Invalid historical adjustment');
        if($a!==null)$a=['policy_hash'=>$a['policy_hash'],'rate_units'=>(int)$a['rate_units'],'upload'=>(int)$a['upload'],'download'=>(int)$a['download']];
        try {
            return self::reply(NativeHistoricalReview::resolve((int)$v['scope_id'],$v['report_id'],(int)$v['user_id'],
                $v['digest'],$v['action'],$v['record_day']??null,$v['reason'],(int)$operator->id,$a));
        } catch(\InvalidArgumentException $e){abort(422,'Invalid review decision');}
          catch(\DomainException $e){abort(409,'Historical review conflict or unavailable evidence');}
    }

    public function monthly(Request $r)
    {
        self::gate();
        if((string)$r->query('dashboard')==='1'){
            $v=$r->validate(['dashboard'=>'required|integer|in:1',
                'from'=>['sometimes','required','date_format:Y-m-d','regex:/^20[0-9]{2}-(0[1-9]|1[0-2])-([0-2][0-9]|3[01])$/D'],
                'to'=>['sometimes','required','date_format:Y-m-d','regex:/^20[0-9]{2}-(0[1-9]|1[0-2])-([0-2][0-9]|3[01])$/D'],
                'scope_id'=>'sometimes|required|integer|min:1','node_id'=>'sometimes|required|integer|min:1',
                'uid'=>'sometimes|required|integer|min:1']);
            $header=$r->header('X-Snell-User-Email');
            abort_if(is_array($header)||(is_string($header)&&strlen($header)>768),422,'Invalid user email');
            if(is_string($header)&&$header!=='')$v['email']=rawurldecode($header);
            $v['from']=$v['from']??date('Y-m-01');$v['to']=$v['to']??date('Y-m-d');
            try{return DB::transaction(fn()=>self::reply(NativeTrafficReport::inspect($v)),1);}
            catch(\InvalidArgumentException $e){abort(422,$e->getMessage());}
            catch(\DomainException $e){abort(409,'Traffic evidence unavailable');}
        }
        $v=$r->validate(['kind'=>'required|in:user,server','id'=>'required|integer|min:1','month'=>'required|date_format:Y-m']);
        return self::reply(NativeBilling::monthly($v['kind'],(int)$v['id'],strtotime($v['month'].'-01')));
    }
    public function archiveReceipts(Request $r)
    {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','cutoff'=>'required|integer|min:1','limit'=>'sometimes|integer|between:1,500']);
        try{return self::reply(['archived'=>NativeLedger::archive((int)$v['scope_id'],(int)$v['cutoff'],(int)($v['limit']??200))]);}
        catch(\InvalidArgumentException $e){abort(422,'Invalid archive request');}
        catch(\DomainException $e){abort(409,'Archive reconciliation required');}
    }

    public function receiptDetail(Request $r)
    {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','report_id'=>'required|regex:/^[a-f0-9]{32}$/D']);
        try{return self::reply(NativeLedger::detail((int)$v['scope_id'],$v['report_id']));}
        catch(\DomainException $e){abort(409,'Receipt unavailable or reconciliation required');}
    }
}
