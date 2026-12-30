<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

/**
 * M6 first product management slice, still hidden from ordinary
 * subscriptions and ordinary NodeRegistry. Only new managed single
 * nodes; never adopt a historical preview or strict scope in place.
 */
final class NativeProductController
{
    public static function gate(): void {
        abort_unless(config('app.debug')===false&&
            filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_product_admin',false),FILTER_VALIDATE_BOOLEAN),404);
        try{abort_if(NativeBillingMode::assertConfiguration(),409,'Product preview requires native-compatible profile');}
        catch(\DomainException $e){abort(409,'Invalid product billing profile');}
    }

    private static function reply(array $data) {
        return response()->json($data)->header('Cache-Control','no-store, private');
    }

    /** Bounded native resources, without any Machine or scope credential. */
    public function context(Request $r) {
        self::gate();
        $v=$r->validate(['kind'=>'required|in:group,machine,scope','after'=>'sometimes|integer|min:0','limit'=>'sometimes|integer|between:1,100']);
        $limit=(int)($v['limit']??100);$after=(int)($v['after']??0);
        if($v['kind']==='group'){
            $rows=DB::table('v2_server_group')->where('id','>',$after)->orderBy('id')->limit($limit+1)->get(['id','name']);
        }elseif($v['kind']==='machine'){
            $rows=DB::table('v2_server_machine')->where('id','>',$after)->orderBy('id')->limit($limit+1)->get(['id','name','is_active']);
        }else{
            // Existing historical node scopes are never offered for adoption.
            $rows=DB::table('xse_native_scopes as s')->where('s.id','>',$after)->where(function($q){
                $q->whereNotNull('s.native_machine_id')->orWhere(function($q){
                    $q->where('s.kind','node')->where('s.enabled',false)->whereNotExists(function($q){
                        $q->selectRaw('1')->from('xse_native_nodes as b')->whereColumn('b.scope_id','s.id');
                    });
                });
            })->orderBy('s.id')->limit($limit+1)->get(['s.id','s.name','s.kind','s.enabled','s.native_machine_id','s.last_seen','s.machine_admission_enabled']);
        }
        $more=$rows->count()>$limit;
        $items=$rows->take($limit)->map(function($row){
            $item=(array)$row;$item['id']=(int)$row->id;
            if(isset($row->is_active))$item['is_active']=(bool)$row->is_active;
            if(isset($row->enabled))$item['enabled']=(bool)$row->enabled;
            if(isset($row->native_machine_id)){
                $item['native_machine_id']=(int)$row->native_machine_id;
                $item['shadowtls_remote_sni']=NativeShadowTLS::remoteSNI((int)$row->id);
            }
            if(isset($row->last_seen))$item['last_seen']=(int)$row->last_seen;
            if(isset($row->machine_admission_enabled))$item['machine_admission_enabled']=(bool)$row->machine_admission_enabled;
            return $item;
        })->values()->all();
        return self::reply(['items'=>$items,'next_after'=>$more?end($items)['id']:null,'v45_obfs'=>NativeControlController::v45Enabled(),'udp_relay_available'=>NativeNetworkSubscription::udpEnabled()]);
    }

    public function index(Request $r) {
        self::gate();
        $v=$r->validate(['after'=>'sometimes|integer|min:0','limit'=>'sometimes|integer|between:1,100']);
        $limit=(int)($v['limit']??50);
        $latest=DB::table('xse_native_usage_resets')->selectRaw('node_id, MAX(id) AS last_id')->groupBy('node_id');
        $rows=DB::table('xse_native_nodes as b')->join('xse_native_scopes as s','s.id','=','b.scope_id')
            ->leftJoin('v2_server_machine as m','m.id','=','s.native_machine_id')
            ->leftJoinSub($latest,'latest_usage','latest_usage.node_id','=','b.node_id')
            ->leftJoin('xse_native_usage_resets as ur','ur.id','=','latest_usage.last_id')
            ->join('v2_server as n','n.id','=','b.node_id')->where('b.product_managed',true)
            ->where('n.type','snell')->where('b.node_id','>',(int)($v['after']??0))->orderBy('b.node_id')->limit($limit+1)
            ->get(['b.node_id','b.scope_id','b.enabled','b.billing_enabled','b.product_revision','b.product_activated_at',
                'b.policy_generation','b.product_retired_at','b.product_ingress','b.product_network','b.product_publish','b.product_ready_at','s.enabled as scope_enabled','s.last_seen','s.runtime_generation','s.native_machine_id','n.name','n.host','n.server_port','n.group_ids',
                'n.rate','n.protocol_settings','n.port as public_port','n.sort','n.u','n.d','n.tags','n.code','n.transfer_enable','n.rate_time_enable','n.rate_time_ranges','s.machine_admission_enabled',
                'm.is_active as native_machine_active','ur.sequence as usage_sequence','ur.baseline_upload','ur.baseline_download','ur.recorded_at as usage_reset_at']);
        $more=$rows->count()>$limit;
        $rows=$rows->take($limit);
        $detach=NativeNodeDetach::catalog($rows->pluck("node_id")->all());
        $periods=NativeNodeTrafficPeriod::forRows($rows);
        $rows=$rows->map(function($row)use($periods,$detach){
            $op=$detach[$row->node_id]??null;
            $period=$periods[(int)$row->node_id];
            $capped=NativeProductPolicy::capped($row,$period);
            $settings=json_decode($row->protocol_settings,true,512,JSON_THROW_ON_ERROR);
            $groups=json_decode($row->group_ids,true,512,JSON_THROW_ON_ERROR);
            $shadow=NativeShadowTLS::publicView((int)$row->node_id);
            return ['node_id'=>(int)$row->node_id,'scope_id'=>(int)$row->scope_id,'name'=>$row->name,'host'=>$row->host,
                'port'=>(int)$row->server_port,'public_port'=>(string)$row->public_port,'sort'=>$row->sort===null?null:(int)$row->sort,
                'traffic_upload'=>(string)$row->u,'traffic_download'=>(string)$row->d,
                'traffic_period_valid'=>$period['traffic_period_valid'],'traffic_period_sequence'=>$period['traffic_period_sequence'],
                'traffic_period_upload'=>$period['traffic_period_upload'],'traffic_period_download'=>$period['traffic_period_download'],
                'traffic_period_baseline_upload'=>$period['traffic_period_baseline_upload'],'traffic_period_baseline_download'=>$period['traffic_period_baseline_download'],
                'deleted'=>(bool)$row->product_retired_at,'deleted_at'=>$row->product_retired_at?(int)$row->product_retired_at:null,
                'usage_reset_sequence'=>(int)($row->usage_sequence??0),'usage_reset_at'=>$row->usage_reset_at===null?null:(int)$row->usage_reset_at,
                'usage_baseline_upload'=>(string)($row->baseline_upload??0),'usage_baseline_download'=>(string)($row->baseline_download??0),
                'machine_admission_enabled'=>(bool)$row->machine_admission_enabled,
                'group_ids'=>array_map('intval',$groups??[]),'rate'=>(string)$row->rate,
                'tags'=>json_decode($row->tags??'[]',true,512,JSON_THROW_ON_ERROR)??[],
                'code'=>$row->code,'transfer_enable'=>(string)($row->transfer_enable??0),'limit_reached'=>$capped,
                'rate_time_enable'=>(bool)$row->rate_time_enable,'rate_time_ranges'=>json_decode($row->rate_time_ranges??'[]',true,512,JSON_THROW_ON_ERROR)??[],
                'version'=>(int)$settings['version'],'mode'=>(string)$settings['mode'],
                'obfs'=>(string)($settings['obfs']??''),'obfs_host'=>(string)($settings['obfs_host']??''),
                'shadowtls_available'=>($row->product_network?NativeShadowTLS::networkEnabled():NativeShadowTLS::enabled())&&$row->native_machine_id!==null&&!$row->product_ingress,
                'shadowtls_remote_sni'=>$row->product_network?NativeShadowTLS::remoteSNI((int)$row->scope_id):null,
                'shadowtls'=>$shadow,
                'udp_relay'=>(bool)($settings['udp_relay']??false),
                'udp_relay_available'=>NativeNetworkSubscription::udpEnabled()&&$row->product_network&&!$row->product_retired_at&&!$shadow['enabled']&&$op===null,
                'udp_relay_active'=>!$shadow['enabled']&&($settings['udp_relay']??false)===true&&NativeNetworkSubscription::udpActive($row),
                'shadowtls_publication'=>NativeShadowTLSSubscription::view((int)$row->scope_id,(int)$row->node_id,(int)$row->product_revision,(int)$row->runtime_generation,$shadow,
                    (bool)$row->enabled&&!(bool)$row->product_retired_at&&(bool)$row->scope_enabled&&(bool)$row->machine_admission_enabled&&(bool)$row->native_machine_active&&!$capped),
                'revision'=>(int)$row->product_revision,'policy_generation'=>(int)$row->policy_generation,'state'=>$row->product_retired_at?'retired':($row->enabled?'enabled':($row->product_activated_at?'stopped':'draft')),
                'scope_enabled'=>(bool)$row->scope_enabled,'last_snapshot_at'=>(int)$row->last_seen,
                'snell_runtime_status'=>NativeMachineAdmin::heartbeat((bool)$row->scope_enabled,(int)$row->last_seen),
                'native_machine_active'=>(bool)$row->native_machine_active,
                'settlement_fault'=>NativeLedger::fault((int)$row->scope_id,(int)$row->node_id),
                'runtime'=>NativeRuntimeTelemetry::read((int)$row->scope_id,(int)$row->node_id,(int)$row->product_revision,(int)$row->runtime_generation,
                    (bool)$row->enabled&&!(bool)$row->product_retired_at&&(bool)$row->scope_enabled&&(bool)$row->machine_admission_enabled&&(bool)$row->native_machine_active&&!$capped),
                'association_state'=>$op->state??'attached','detached_at'=>(int)($op->finished_at??0),
                'native_machine_id'=>$op&&$op->state==='detached'?null:($row->native_machine_id===null?null:(int)$row->native_machine_id),
                'network_mode'=>(bool)$row->product_network,'network_ready'=>$row->product_network&&NativeNetworkSubscription::catalogReady($row),
                 'ingress_preview'=>(bool)$row->product_ingress,'ingress_ready_at'=>(int)$row->product_ready_at,
                'publication_enabled'=>(bool)$row->product_publish,
                'published'=>!$capped&&($row->product_network?((bool)$row->product_publish&&NativeNetworkSubscription::catalogReady($row)):NativeProductIngress::publicationFresh($row))];
        })->values()->all();
        return self::reply(['nodes'=>$rows,'next_after'=>$more?end($rows)['node_id']:null,'time_rate_available'=>filter_var(config('snell-extension.native_time_rate',false),FILTER_VALIDATE_BOOLEAN)]);
    }

    /**
     * Reorder the visible native + managed non-retired catalog as one unit.
     * Expected identity/type/sort/revision snapshots reject stale admin views.
     * No changes to activation, subscription visibility, authorization or accounting.
     */
    public function sortCatalog(Request $r) {
        self::gate();
        abort_unless(filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN),404);
        $v=$r->validate([
            'nodes'=>'required|array|min:1|max:1000',
            'nodes.*.id'=>'required|integer|min:1|distinct',
            'nodes.*.type'=>'required|string|max:32',
            'nodes.*.sort'=>'present|nullable|integer',
            'nodes.*.revision'=>'present|nullable|integer|min:1',
        ]);
        return DB::transaction(function()use($v){
            // Lifecycle code locks binding before server. Do not acquire Scope
            // locks after server locks; this operation only writes sort.
            $bindings=DB::table('xse_native_nodes')->where('product_managed',true)
                ->where('product_retired_at',0)->orderBy('node_id')->lockForUpdate()
                ->get(['node_id','product_revision'])->keyBy('node_id');
            $rows=DB::table('v2_server')->where(function($q)use($bindings){
                $q->where('type','!=','snell')->orWhere(function($q)use($bindings){
                    $q->where('type','snell')->whereIn('id',$bindings->keys()->all());
                });
            })->orderBy('id')->lockForUpdate()->get(['id','type','sort'])->keyBy('id');
            abort_unless($rows->count()===count($v['nodes']),409,'Node catalog changed; refresh before sorting');
            foreach($v['nodes'] as $entry){
                $row=$rows->get((int)$entry['id']);
                abort_unless($row&&$row->type===$entry['type'],409,'Node catalog identity changed');
                $binding=$bindings->get((int)$entry['id']);
                $revision=$row->type==='snell'?(int)$binding->product_revision:null;
                $sort=$row->sort===null?null:(int)$row->sort;
                abort_unless($sort===($entry['sort']===null?null:(int)$entry['sort'])&&
                    $revision===($entry['revision']===null?null:(int)$entry['revision']),409,'Stale node catalog');
            }
            // Position only; do not touch retired or legacy extension nodes.
            foreach(array_values($v['nodes']) as $i=>$entry)
                DB::table('v2_server')->where('id',(int)$entry['id'])->update(['sort'=>$i+1]);
            return self::reply(['updated'=>count($v['nodes'])]);
        },3);
    }

    private static function locked(array $v): array {
        $s=DB::table('xse_native_scopes')->where('id',$v['scope_id'])->lockForUpdate()->first();
        abort_unless($s&&($s->kind==='node'||($s->kind==='machine'&&NativeProductMachine::id($s)!==null)),404);
        NativeMaintenance::assertMutable((int)$s->id);
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->lockForUpdate()->first();
        abort_unless($b&&$b->product_managed,404);
        $n=Server::where('type','snell')->lockForUpdate()->find($b->node_id);
        abort_unless($n&&!$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&
            ($n->protocol_settings['backend']??'')==='native_preview',409,'Node no longer satisfies product preview boundary');
        abort_unless((int)$b->product_revision===(int)$v['revision'],409,'Stale node revision');
        abort_if($b->product_retired_at,409,'Retired node is immutable');
        abort_if(!hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),409,'Node endpoint evidence mismatch');
        NativeNodeDetach::assertMutable((int)$n->id);
        return [$s,$b,$n];
    }

    /**
     * Start a new display-only observation window. Never zero native counters,
     * reissue grants, change billing generations, or rewrite a receipt.
     */
    public function resetUsage(Request $r) {
        self::gate();
        abort_unless(filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN),404);
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1',
            'revision'=>'required|integer|min:1','expected_sequence'=>'required|integer|min:0','kind'=>'sometimes|in:display,traffic']);
        $operator=(int)Auth::id();
        abort_unless($operator>0,403,'Authenticated operator required');
        return DB::transaction(function()use($v,$operator){
            [$s,$b,$n]=self::locked($v);
            if(($v['kind']??'display')==='traffic')return self::reply(NativeNodeOperations::resetTrafficLocked($s,$b,$n,$v,$operator));
            $prior=DB::table('xse_native_usage_resets')->where('node_id',$n->id)->orderByDesc('sequence')->lockForUpdate()->first();
            $sequence=(int)($prior->sequence??0);
            abort_unless($sequence===(int)$v['expected_sequence'],409,'Statistics reset sequence changed');
            $up=filter_var((string)$n->u,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            $down=filter_var((string)$n->d,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            abort_if($up===false||$down===false||$sequence>=PHP_INT_MAX,409,'Invalid native traffic counter');
            if($prior)abort_if((int)$prior->scope_id!==(int)$s->id||$up<(int)$prior->baseline_upload||$down<(int)$prior->baseline_download,
                409,'Native counter regressed; investigate accounting before resetting statistics');
            $now=time();$sequence++;
            DB::table('xse_native_usage_resets')->insert(['scope_id'=>$s->id,'node_id'=>$n->id,'sequence'=>$sequence,
                'baseline_upload'=>$up,'baseline_download'=>$down,'operator_id'=>$operator,'recorded_at'=>$now]);
            return self::reply(['node_id'=>(int)$n->id,'usage_reset_sequence'=>$sequence,'usage_reset_at'=>$now,
                'usage_baseline_upload'=>(string)$up,'usage_baseline_download'=>(string)$down,'display_only'=>true]);
        },3);
    }

    public function editDraft(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1',
            'name'=>'required|string|max:100','group_ids'=>'required|array|min:1|max:50',
            'group_ids.*'=>'required|integer|min:1|distinct|exists:v2_server_group,id',
            'rate'=>'required|numeric|min:0.01|max:100','version'=>'required|integer|in:4,5,6','mode'=>'required|in:default,unshaped',
            'obfs'=>'sometimes|nullable|in:http','obfs_host'=>'sometimes|nullable|string|max:253','udp_relay'=>'sometimes|boolean',
            'host'=>'sometimes|required|regex:/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D','port'=>'sometimes|required|integer|between:1024,65535']);
        abort_if(trim($v['name'])!==$v['name']||preg_match('/[\x00-\x1f\x7f,=\[\]]/u',$v['name'])||
            ((int)$v['version']!==6&&$v['mode']!=='default'),422,'Invalid name or mode');
        try{NativeBilling::rateUnits((string)$v['rate']);}catch(\DomainException $e){abort(422,'Invalid rate precision');}
        $advanced=NativeProductPolicy::validate($r);
        return DB::transaction(function()use($v,$advanced){
            [$s,$b,$n]=self::locked($v);
            // No endpoint change, key rotation or billing reinterpretation
            // after first activation, even if no grant has arrived yet.
            abort_if(($s->kind==='node'&&$s->enabled)||$b->enabled||$b->product_activated_at||NativeStrictEvidence::nodeLocked((int)$n->id)||
                DB::table('xse_native_billing_grants')->where('node_id',$n->id)->exists()||
                DB::table('xse_native_receipts')->where('node_id',$n->id)->exists(),409,'Only unused drafts can be edited');
            abort_if((int)$n->u!==0||(int)$n->d!==0,409,'Draft has historical traffic');
            $host=strtolower($v['host']??$n->host);$port=(int)($v['port']??$n->server_port);
            abort_if(($b->product_network??false)&&!NativeNetworkMode::validHost($host),422,'Invalid managed network endpoint');
            abort_if(($b->product_ingress??false)&&!NativeProductIngress::privateIPv4($host),422,'Invalid private ingress endpoint');
            abort_if(NativeProductMachine::endpointReserved($host,$port,(int)$n->id),409,'Endpoint already registered');
            if(NativeProductMachine::id($s)!==null)NativeProductMachine::assertPort($s,$port,(int)$n->id);
            $n->host=$host;$n->port=(string)$port;$n->server_port=$port;
            $n->name=$v['name'];$n->group_ids=array_map('strval',$v['group_ids']);$n->rate=$v['rate'];
            // An older editor must not silently strip existing HTTP obfs.
            $transport=NativeControlController::v45Settings($v+array_intersect_key($n->protocol_settings,['obfs'=>true,'obfs_host'=>true]),(bool)$b->product_network);
            abort_if(NativeShadowTLS::publicView((int)$n->id)['enabled']&&((int)$n->protocol_settings['version']!==(int)$v['version']||
                $n->protocol_settings['mode']!==$v['mode']||$transport!==[]),409,'Disable transport before changing protocol');
            $udp=(bool)($v['udp_relay']??($n->protocol_settings['udp_relay']??false));
            abort_if(array_key_exists('udp_relay',$v)&&$udp&&(!$b->product_network||!NativeNetworkSubscription::udpEnabled()||NativeShadowTLS::publicView((int)$n->id)['enabled']),422,'Managed UDP relay unavailable');
            $n->protocol_settings=NativeNodeTrafficPeriod::preserve($n->protocol_settings,['backend'=>'native_preview','version'=>(int)$v['version'],'mode'=>$v['mode'],'udp_relay'=>$udp]+$transport);
            NativeProductPolicy::apply($n,$advanced);
            // Offline draft corrections must remain possible. Enabling requires fresh inventory.
            NativeShadowTLS::assertActivation($s,$b,$n,false);
            $n->saveQuietly();
            DB::table('xse_native_nodes')->where('node_id',$n->id)->update(['product_revision'=>(int)$b->product_revision+1,'endpoint_hash'=>hash('sha256',$host.':'.$port)]);
            return self::reply(['node_id'=>(int)$n->id,'revision'=>(int)$b->product_revision+1,'state'=>'draft']);
        },3);
    }

    public function udp(Request $r) {
        self::gate();
        abort_unless(Auth::guard('sanctum')->user()?->is_admin,403);
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1',
            'revision'=>'required|integer|min:1','udp_relay'=>'required|boolean']);
        return DB::transaction(function()use($v){
            [$s,$b,$n]=self::locked($v);
            $udp=(bool)$v['udp_relay'];
            $settings=$n->protocol_settings;
            abort_unless($b->product_network&&$s->kind==='machine',409,'Managed network node required');
            abort_if($udp&&(!NativeNetworkSubscription::udpEnabled()||NativeShadowTLS::publicView((int)$n->id)['enabled']),409,'Managed UDP relay unavailable');
            $revision=(int)$b->product_revision;
            if((bool)($settings['udp_relay']??false)!==$udp){
                $settings['udp_relay']=$udp;
                $n->protocol_settings=$settings;
                $n->saveQuietly();
                DB::table('xse_native_nodes')->where('node_id',$n->id)->update(['product_revision'=>++$revision]);
            }
            return self::reply(['node_id'=>(int)$n->id,'scope_id'=>(int)$s->id,'revision'=>$revision,
                'udp_relay'=>$udp,'udp_relay_active'=>$udp&&NativeNetworkSubscription::udpReady($s,(object)array_replace((array)$b,['product_revision'=>$revision]),$n)]);
        },3);
    }

    public function transportDraft(Request $r) {
        self::gate();$proposal=NativeShadowTLS::proposal($r);
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1']);
        $operator=(int)Auth::id();abort_unless($operator>0,403);
        return DB::transaction(function()use($v,$proposal,$operator){
            [$s,$b,$n]=self::locked($v);
            return self::reply(NativeShadowTLS::editDraft($s,$b,$n,$proposal,$operator));
        },3);
    }

    public function transportPublication(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1',
            'expected_sequence'=>'required|integer|min:0','action'=>'required|in:publish,unpublish']);
        $operator=(int)Auth::id();abort_unless($operator>0,403);
        return DB::transaction(function()use($v,$operator){
            [$s,$b,$n]=self::locked($v);
            return self::reply(NativeShadowTLSSubscription::changeLocked($s,$b,$n,$v,$operator));
        },1);
    }
    public function publication(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1',
            'action'=>'required|in:publish,unpublish']);
        return DB::transaction(function()use($v){
            [$s,$b,$n]=self::locked($v);
            abort_unless($b->product_ingress||($b->product_network??false),409,'Not a managed publication node');
            $publish=$v['action']==='publish';
            if($publish){
                if($b->product_network??false)abort_unless(NativeNetworkSubscription::ready($s,$b,$n),409,'Fresh applied network readiness required');
                else abort_unless(!NativeProductPolicy::capped($n)&&NativeProductIngress::subscriptionEnabled()&&$s->enabled&&$b->enabled&&$b->billing_enabled&&
                    NativeProductIngress::readyFresh($b),409,'Fresh applied ingress readiness required');
            }
            $revision=(int)$b->product_revision+1;
            DB::table('xse_native_nodes')->where('node_id',$n->id)->update(['product_publish'=>$publish,'product_revision'=>$revision]);
            return self::reply(['node_id'=>(int)$n->id,'revision'=>$revision,'publication_enabled'=>$publish]);
        },3);
    }
    /** Metadata-only edit after activation. No endpoint, entitlement or rate changes. */
    public function metadata(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1',
            'name'=>'required|string|max:100','tags'=>'present|array|max:20','tags.*'=>'required|string|max:32|distinct']);
        abort_if(trim($v['name'])!==$v['name']||preg_match('/[\x00-\x1f\x7f,=\[\]]/u',$v['name']),422,'Invalid name');
        foreach($v['tags'] as $tag)abort_if(trim($tag)!==$tag||preg_match('/[\x00-\x1f\x7f]/u',$tag),422,'Invalid tag');
        return DB::transaction(function()use($v){
            [$s,$b,$n]=self::locked($v);
            // Reviewed traffic plugins may depend on name/tags. Never change
            // their input while historical grant semantics could be affected.
            try{$policy=NativeCompatibleRate::policy($n);}catch(\DomainException $e){abort(409,'Billing policy unavailable');}
            abort_if($b->product_activated_at&&$policy['filters'],409,'Used node metadata with traffic filters requires drain/review');
            $n->name=$v['name'];$n->tags=array_values($v['tags']);$n->saveQuietly();
            DB::table('xse_native_nodes')->where('node_id',$n->id)->increment('product_revision');
            return self::reply(['node_id'=>(int)$n->id,'revision'=>(int)$b->product_revision+1,'metadata_only'=>true]);
        },3);
    }

    /** All-or-nothing, scope-ordered batch; reuse the exact single-node state gate. */
    public function batchState(Request $r) {
        self::gate();
        $v=$r->validate(['action'=>'required|in:enable,stop,retire','nodes'=>'required|array|min:1|max:100',
            'nodes.*'=>'required|array:scope_id,node_id,revision','nodes.*.scope_id'=>'required|integer|min:1',
            'nodes.*.node_id'=>'required|integer|min:1|distinct','nodes.*.revision'=>'required|integer|min:1']);
        return DB::transaction(function()use($v){
            $nodes=$v['nodes'];
            usort($nodes,fn($a,$b)=>((int)$a['scope_id']<=>(int)$b['scope_id'])?:((int)$a['node_id']<=>(int)$b['node_id']));
            // Lock every participating scope first to serialize against copies.
            $ids=array_values(array_unique(array_map(fn($n)=>(int)$n['scope_id'],$nodes)));
            foreach($ids as $id)abort_unless(DB::table('xse_native_scopes')->where('id',$id)->lockForUpdate()->first(['id']),404);
            $results=[];
            foreach($nodes as $entry){
                [$s,$b,$n]=self::locked($entry);
                $results[]=self::stateLocked($s,$b,$n,$v['action']);
            }
            return self::reply(['updated'=>count($results),'nodes'=>$results]);
        },3);
    }

    public function state(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1',
            'action'=>'required|in:enable,stop,retire,delete']);
        return DB::transaction(function()use($v){
            [$s,$b,$n]=self::locked($v);
            return self::reply($v['action']==='delete'?NativeNodeOperations::deleteLocked($s,$b,$n):self::stateLocked($s,$b,$n,$v['action']));
        },3);
    }

    /** Internal transition; caller must hold the Scope, binding and node locks. */
    public static function stateLocked(object $s,object $b,Server $n,string $action): array {
            NativeNodeDetach::assertMutable((int)$n->id);
            $change=['product_revision'=>(int)$b->product_revision+1];
            if($action==='enable'){
                if($b->product_network??false)abort_unless(NativeNetworkMode::enabled()&&NativeProductMachine::active($s)&&NativeNetworkMode::validHost((string)$n->host),409,'Managed network mode disabled');
                NativeShadowTLS::assertActivation($s,$b,$n);
                abort_if(NativeProductPolicy::capped($n),409,'Node lifetime traffic limit reached');
                if($b->product_ingress??false)abort_unless(NativeProductIngress::enabled(),409,'Restricted ingress disabled');
                if(NativeProductMachine::id($s)!==null)
                    NativeProductMachine::assertPort($s,(int)$n->server_port,(int)$n->id);
                abort_unless(filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)&&
                    filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN)&&
                    ((!empty($b->product_network)&&NativeNetworkMode::groupUsers())||
                        preg_match('/^[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*$/D',trim((string)config('snell-extension.native_billing_users','')))),
                    409,'Explicit admission profile and isolated billing required');
                abort_if(NativeStrictEvidence::nodeLocked((int)$n->id),409,'Strict evidence prevents compatible activation');
                try{NativeCompatibleRate::policy($n);NativeBillingMode::requireLedger(false);}
                catch(\DomainException $e){abort(409,'Billing policy unavailable');}
                // Scope remains able to submit already-issued grants when
                // admission is stopped. Never disable it as a stop button.
                DB::table('xse_native_scopes')->where('id',$s->id)->update(['enabled'=>true]);
                $change+=['enabled'=>true,'billing_enabled'=>true,'product_activated_at'=>$b->product_activated_at?:time()];
                $state='enabled';
            }else{
                $change['enabled']=false;
                $change+=NativeProductIngress::clearPublication();
                // Retire is a tombstone, not deletion or credential
                // destruction. Keep old endpoint, grants and receipts.
                if($action==='retire'){
                    abort_if($b->enabled,409,'Stop admission before retiring');
                    $change['product_retired_at']=time();$state='retired';
                }else $state=$b->product_activated_at?'stopped':'draft';
            }
            DB::table('xse_native_nodes')->where('node_id',$n->id)->update($change);
            NativeRuntimeTelemetry::forgetNative((int)$n->id);
            return ['node_id'=>(int)$n->id,'revision'=>$change['product_revision'],'state'=>$state,'published'=>false];
    }
}
