<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R4 Machine administration adapter. Native Machine is the sole host identity.
 * Scope.enabled is the settlement credential gate, not an admission switch.
 */
final class NativeMachineAdmin
{
    private const INSTALLER = 'https://raw.githubusercontent.com/vcdog/Xboard-Node/m6.9-uat-r2.5.3/deploy/snell/install-snell.sh';

    private static function gate(): void
    {
        NativeProductController::gate();
        abort_unless(filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN),404);
    }

    private static function reply(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control','no-store, private');
    }

    private static function machine(int $id,bool $lock=false): object
    {
        $q=DB::table('v2_server_machine')->where('id',$id);
        if($lock)$q->lockForUpdate();
        $row=$q->first(['id','name','is_active','last_seen_at']);
        abort_unless($row,404,'Native Machine not found');
        return $row;
    }

    private static function scope(int $id,bool $lock=false): ?object
    {
        $q=DB::table('xse_native_scopes')->where('native_machine_id',$id);
        if($lock)$q->lockForUpdate();
        return $q->first();
    }

    public static function heartbeat(bool $enabled,int $last): string
    {
        return !$enabled?'credential_disabled':(!$last?'never_seen':(time()-$last<=60?'online':'offline'));
    }

    /** Keep the authentication hash and optional admin copy in the same write. */
    public static function credentialFields(string $token): array
    {
        $fields=['token_hash'=>hash('sha256',$token)];
        if(Schema::hasColumn('xse_native_scopes','machine_token_enc'))
            $fields['machine_token_enc']=Crypt::encryptString($token);
        return $fields;
    }

    private static function verifiedToken(object $scope): ?string
    {
        if(!isset($scope->machine_token_enc))return null;
        try{$token=Crypt::decryptString($scope->machine_token_enc);}
        catch(DecryptException){return null;}
        return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)&&
            hash_equals($scope->token_hash,hash('sha256',$token))?$token:null;
    }

    /** Called only under the authenticated inventory row lock. Never rotate on read. */
    public static function recoverCredential(object $scope,string $token): array
    {
        if($scope->kind!=='machine'||!isset($scope->native_machine_id)||!$scope->enabled||
            !$scope->machine_admission_enabled||!property_exists($scope,'machine_token_enc')||
            !hash_equals($scope->token_hash,hash('sha256',$token))||self::verifiedToken($scope)!==null)return [];
        return ['machine_token_enc'=>Crypt::encryptString($token)];
    }

    public function credential(Request $r): JsonResponse
    {
        self::gate();
        abort_unless(Auth::guard('sanctum')->user()?->is_admin,403);
        $v=$r->validate(['machine_id'=>'required|integer|min:1','scope_id'=>'required|integer|min:1']);
        return DB::transaction(function()use($v){
            $machine=self::machine((int)$v['machine_id'],true);
            $scope=self::scope((int)$machine->id,true);
            abort_unless($machine->is_active&&$scope&&$scope->kind==='machine'&&(int)$scope->id===(int)$v['scope_id']
                &&$scope->enabled&&$scope->machine_admission_enabled,409,'Snell Machine unavailable');
            NativeMaintenance::assertMutable((int)$scope->id);
            $token=self::verifiedToken($scope);
            abort_unless($token!==null,409,'Snell credential unavailable');
            return self::reply(['machine_id'=>(int)$machine->id,'scope_id'=>(int)$scope->id,
                'snell_enabled'=>true,'token'=>$token]);
        },3);
    }

    private static function state(object $machine,?object $scope): array
    {
        $active=(bool)$machine->is_active;
        $last=$scope?(int)$scope->last_seen:0;
        $enabled=$scope&&(bool)$scope->machine_admission_enabled;
        $authenticated=$scope&&(bool)$scope->enabled;
        $state=!$scope?'not_configured':self::heartbeat($authenticated,$last);
        return [
            'machine_id'=>(int)$machine->id,
            'machine_active'=>$active,
            'native_last_seen_at'=>(int)($machine->last_seen_at??0),
            'snell_enabled'=>$enabled,
            'admission_available'=>$active&&$enabled&&$authenticated,
            'scope_id'=>$scope?(int)$scope->id:null,
            'snell_last_seen_at'=>$last,
            'snell_runtime_status'=>$state,
            'managed_tls'=>$enabled&&$scope?NativeMachineTLS::view((int)$scope->id,(int)$machine->id):null,
            'shadowtls_backend'=>$enabled&&$scope?NativeShadowTLS::reportedBackend((int)$scope->id):null,
            'snell_load'=>NativeMachineRuntime::read($scope),
            'installer_url'=>$enabled?self::INSTALLER:null,
        ];
    }

    /**
     * Native save remains unchanged when the optional Snell field is absent.
     * The explicit opt-in updates the native row and the scope atomically.
     * Native edit normally returns data:true; opt-in returns structured data.
     */
    public static function save(Request $r,Closure $nativeSave): JsonResponse
    {
        self::gate();
        $v=$r->validate(['snell_enabled'=>'required|boolean']);
        return DB::transaction(function()use($r,$nativeSave,$v){
            // Lock order matches the existing createScope native Machine path.
            if($r->filled('id')){
                $r->validate(['id'=>'required|integer|min:1']);
                self::machine((int)$r->input('id'),true);
            }
            $response=self::saveNativeState($r,$nativeSave);
            abort_unless($response instanceof JsonResponse&&$response->isSuccessful(),409,'Native Machine save failed');
            $body=$response->getData(true);
            abort_unless(($body['status']??null)==='success',409,'Native Machine save failed');
            $native=$body['data']??null;
            $id=$r->filled('id')?(int)$r->input('id'):(int)($native['id']??0);
            abort_unless($id>0,409,'Native Machine ID unavailable');
            $result=self::setLocked($id,(bool)$v['snell_enabled']);
            $body['data']=(is_array($native)?$native:['id'=>$id])+['snell'=>$result];
            $response->setData($body);
            return $response->header('Cache-Control','no-store, private');
        },3);
    }

    /** Preserve original response and validation; fence telemetry on native enable changes. */
    public static function saveNativeState(Request $r,Closure $nativeSave): JsonResponse
    {
        if(!$r->filled('id')||!$r->has('is_active')||!Schema::hasColumn('xse_native_scopes','runtime_generation'))
            return $nativeSave();
        $v=$r->validate(['id'=>'required|integer|exists:v2_server_machine,id']);
        return DB::transaction(function()use($v,$nativeSave){
            $id=(int)$v['id'];$before=self::machine($id,true);$scope=self::scope($id,true);
            $response=$nativeSave();
            if($response instanceof JsonResponse&&$response->isSuccessful()&&
                ($response->getData(true)['status']??null)==='success'&&$scope&&
                (bool)$before->is_active!==(bool)self::machine($id)->is_active)
                NativeRuntimeTelemetry::advanceScope((int)$scope->id);
            return $response;
        },3);
    }

    /** The caller holds a transaction; repeat enable does not rotate tokens. */
    private static function setLocked(int $id,bool $enabled): array
    {
        $machine=self::machine($id,true);
        $scope=self::scope($id,true);
        $token=null;
        if($scope&&$enabled)NativeMaintenance::assertMutable((int)$scope->id);
        if($enabled&&!$scope){
            abort_unless($machine->is_active,409,'Enable native Machine before creating Snell scope');
            $token=bin2hex(random_bytes(32));
            DB::table('xse_native_scopes')->insert([
                'name'=>mb_substr((string)$machine->name,0,100),
                'kind'=>'machine','native_machine_id'=>$id,
                'enabled'=>true,
                'machine_admission_enabled'=>true,'last_seen'=>0,
            ]+self::credentialFields($token));
        }elseif($scope){
            abort_if($enabled&&!$scope->enabled,409,'Snell credential disabled; manual recovery required');
            abort_if($enabled&&!$scope->machine_admission_enabled&&!$machine->is_active,409,'Enable native Machine before enabling Snell');
            // Do not delete nodes, rotate keys, or revoke settlement credentials.
            if((bool)$scope->machine_admission_enabled!==$enabled)NativeRuntimeTelemetry::advanceScope((int)$scope->id);
            DB::table('xse_native_scopes')->where('id',$scope->id)->update(['machine_admission_enabled'=>$enabled]);
        }
        $result=self::state($machine,self::scope($id));
        if($token!==null)$result['token']=$token;
        return $result;
    }

    /** Offline exception only. No agent acknowledgement is inferred or synthesized. */
    public function forceRetire(Request $r): JsonResponse {
        self::gate();
        $admin=Auth::guard('sanctum')->user();
        abort_unless($admin?->is_admin&&(int)$admin->id>0,403);
        $v=$r->validate(['machine_id'=>'required|integer|min:1','scope_id'=>'required|integer|min:1',
            'confirm_name'=>'required|string','acknowledge'=>'required|accepted']);
        $result=self::retireOffline((int)$v['machine_id'],(int)$v['scope_id'],$v['confirm_name'],(int)$admin->id);
        return self::reply($result);
    }

    /** Admin route or local maintenance console (operator 0). Caller must confirm the exact name. */
    public static function retireOffline(int $id,int $scopeId,string $name,int $operator): array {
        self::gate();
        NativeLedger::requireTransactional(['v2_server_machine','v2_server','xse_native_scopes','xse_native_nodes',
            'xse_native_lifecycle_events','xse_native_maintenance','xse_native_node_detach','xse_native_reconciliation',
            'xse_native_billing_grants','xse_native_receipts','xse_native_quota_reservations']);
        return DB::transaction(function()use($id,$scopeId,$name,$operator){
            $m=self::machine($id,true);
            $s=self::scope($id,true);
            abort_unless($s&&(int)$s->id===$scopeId&&$name!==''&&hash_equals((string)$m->name,$name),409,'服务器身份或名称已变化');
            abort_unless(!$s->machine_admission_enabled&&(int)$s->last_seen>0&&
                max((int)$s->last_seen,(int)$m->last_seen_at)<time()-300,409,'请先关闭接入，等待原生和 Snell 心跳均离线满 5 分钟');
            abort_if(DB::table('v2_server')->where('machine_id',$id)->lockForUpdate()->first(['id']),409,'请先解除原生节点关联');
            abort_if(DB::table('xse_native_node_detach')->where('scope_id',$scopeId)->lockForUpdate()->first()||
                DB::table('xse_native_quota_reservations')->where('scope_id',$scopeId)->where('closed_at',0)->lockForUpdate()->first(),
                409,'仍有解绑记录或未结算配额，请先核对');
            $used=NativeMaintenance::auditOfflineRetirement($s);
            DB::table('xse_native_lifecycle_events')->insert(['action'=>'force_retire','machine_id'=>$id,
                'scope_id'=>$scopeId,'operator_id'=>$operator,'created_at'=>time(),'evidence'=>json_encode([
                    'name'=>$name,'native_last_seen'=>(int)$m->last_seen_at,'snell_last_seen'=>(int)$s->last_seen,
                    'used_node_ids'=>$used,'agent_drain_confirmed'=>false,'panel_ledger_verified'=>true,
                    'receipts'=>DB::table('xse_native_receipts')->where('scope_id',$scopeId)->count(),
                    'grants'=>DB::table('xse_native_billing_grants')->where('scope_id',$scopeId)->count(),
                ],JSON_THROW_ON_ERROR)]);
            DB::table('xse_native_scopes')->where('id',$scopeId)->update(['enabled'=>false,
                'machine_admission_enabled'=>false,'machine_token_enc'=>null,'token_hash'=>hash('sha256',random_bytes(32))]);
            abort_unless(DB::table('v2_server_machine')->where('id',$id)->delete()===1,409,'服务器已变化');
            DB::afterCommit(fn()=>\App\Services\NodeSyncService::notifyMachineNodesChanged($id));
            return ['machine_id'=>$id,'scope_id'=>$scopeId,'deleted'=>true];
        },3);
    }
    /**
     * Native drop adapter, including the original fallback route.
     * Remove only the host. Keep its Scope identity and all historical rows.
     * Unbound native drop retains upstream behavior unless explicitly safe.
     */
    public static function drop(Request $r,Closure $nativeDrop): JsonResponse
    {
        $v=$r->validate(['id'=>'required|integer|exists:v2_server_machine,id','xse_safe_delete'=>'sometimes|boolean']);
        return DB::transaction(function()use($v,$nativeDrop){
            $id=(int)$v['id'];$machine=self::machine($id,true);
            $scope=self::scope($id,true);
            if($scope||($v['xse_safe_delete']??false)){
                abort_if(DB::table('v2_server')->where('machine_id',$id)->lockForUpdate()->first(['id']),
                    409,'请先解除该服务器关联的原生节点。');
            }
            if($scope){
                $settlement=NativeMaintenance::checkMachineDrop($scope);
                abort_if($machine->is_active&&$scope->machine_admission_enabled&&self::heartbeat((bool)$scope->enabled,(int)$scope->last_seen)==='online',
                    409,'Snell 组件仍在线，请先关闭 Snell 接入或停止组件并等待心跳过期。');
                // Never re-enable a revoked token. Retired ledgers still need receipt replay.
                $disabled=['enabled'=>$settlement&&(bool)$scope->enabled,'machine_admission_enabled'=>false];
                if(property_exists($scope,'machine_token_enc'))$disabled['machine_token_enc']=null;
                DB::table('xse_native_scopes')->where('id',$scope->id)->update($disabled);
            }
            $response=$nativeDrop();
            abort_unless($response instanceof JsonResponse&&$response->isSuccessful()&&
                ($response->getData(true)['status']??null)==='success',409,'Native Machine delete failed');
            return $response;
        },3);
    }

    /**
     * Machine-scoped compare-and-set for native associations. Serialize
     * with managed Snell creation via the same Machine/Scope locks.
     */
    public function linkNative(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['machine_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1',
            'action'=>'required|in:attach,detach','expected_enabled'=>'required|boolean']);
        return DB::transaction(function()use($v){
            $mid=(int)$v['machine_id'];$machine=self::machine($mid,true);$scope=self::scope($mid,true);
            $n=Server::where('type','!=','snell')->lockForUpdate()->find($v['node_id']);
            abort_unless($n,404,'Native node not found');
            abort_unless((bool)$n->enabled===(bool)$v['expected_enabled'],409,'Node activation changed');
            $attach=$v['action']==='attach';
            if($attach){
                abort_unless($machine->is_active&&!$n->machine_id&&!$n->parent_id,409,'Node or Machine is not available for attachment');
                $port=filter_var($n->server_port,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
                abort_unless($port!==false,422,'Invalid local listener port');
                abort_if(DB::table('v2_server')->where('machine_id',$mid)->where('server_port',$port)->exists(),409,'Native listener port occupied');
                if($scope)abort_if(NativeProductMachine::listenerReserved((int)$scope->id,[$port]),409,'Snell listener port reserved');
                if($scope)abort_if(NativeShadowTLS::portReserved((int)$scope->id,$port),409,'ShadowTLS fixture port reserved');
                $n->machine_id=$mid;
            }else{
                abort_unless((int)$n->machine_id===$mid,409,'Node association changed');
                $n->machine_id=null;
            }
            abort_unless($n->save(),409,'Native association save failed');
            return self::reply(['node_id'=>(int)$n->id,'machine_id'=>$n->machine_id===null?null:(int)$n->machine_id]);
        },3);
    }

    /** Existing Machine capability management without creating another host. */
    public function tlsPolicy(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['machine_id'=>'required|integer|min:1','scope_id'=>'required|integer|min:1',
            'revision'=>'required|integer|min:0','action'=>'required|in:probe,apply,restore','sni'=>'nullable|string|max:253']);
        $operator=(int)Auth::guard('sanctum')->id();
        abort_unless($operator>0,403);
        return DB::transaction(function()use($v,$operator){
            $scope=self::scope((int)$v['machine_id'],true);
            abort_unless($scope&&(int)$scope->id===(int)$v['scope_id'],409,'Scope changed');
            $id=NativeMachineTLS::queue($scope,$operator,(int)$v['revision'],$v['action'],$v['sni']??'');
            return self::reply(['machine_id'=>(int)$v['machine_id'],'scope_id'=>(int)$scope->id,'revision'=>$id]);
        });
    }
    public function capability(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['machine_id'=>'required|integer|min:1','snell_enabled'=>'required|boolean']);
        return DB::transaction(fn()=>self::reply(self::setLocked((int)$v['machine_id'],(bool)$v['snell_enabled'])),3);
    }

    /**
     * Bounded Machine catalog supplement for the native fetch list.
     * Never return credentials or count Snell nodes as native dispatcher nodes.
     * One page query and one grouped count query, not one request per Machine.
     */
    public function catalog(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['after'=>'sometimes|integer|min:0','limit'=>'sometimes|integer|between:1,100']);
        $limit=(int)($v['limit']??100);
        return DB::transaction(function()use($v,$limit){
            $rows=DB::table('v2_server_machine as m')
                ->leftJoin('xse_native_scopes as s','s.native_machine_id','=','m.id')
                ->where('m.id','>',(int)($v['after']??0))->orderBy('m.id')->limit($limit+1)
                ->get(['m.id','m.is_active','m.last_seen_at','s.id as scope_id','s.enabled as scope_enabled',
                    's.machine_admission_enabled','s.last_seen','s.runtime_generation']);
            $more=$rows->count()>$limit;$rows=$rows->take($limit)->values();
            $ids=$rows->pluck('scope_id')->filter()->values()->all();
            $counts=[];$allCounts=[];
            if($ids){
                $allCounts=DB::table('xse_native_nodes')->whereIn('scope_id',$ids)->groupBy('scope_id')
                    ->selectRaw('scope_id, COUNT(*) as node_count')->pluck('node_count','scope_id')->all();
                $counts=DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
                    ->whereIn('b.scope_id',$ids)->where('b.product_managed',true)->where('b.product_retired_at',0)
                    ->where('n.type','snell')->whereNotIn('b.node_id',NativeNodeDetach::ready()?DB::table('xse_native_node_detach')->where('state','detached')->select('node_id'):[])->groupBy('b.scope_id')
                    ->selectRaw('b.scope_id, COUNT(*) as node_count')->pluck('node_count','scope_id')->all();
            }
            $items=$rows->map(function($row)use($counts,$allCounts){
                $scope=$row->scope_id===null?null:(object)['id'=>$row->scope_id,'enabled'=>$row->scope_enabled,
                    'machine_admission_enabled'=>$row->machine_admission_enabled,'last_seen'=>$row->last_seen,'runtime_generation'=>$row->runtime_generation];
                $result=self::state($row,$scope);
                $result['snell_nodes_count']=$scope?(int)($counts[$scope->id]??0):0;
                $result['unused_scope']=$scope===null||((int)$scope->last_seen===0&&(int)($allCounts[$scope->id]??0)===0);
                unset($result['installer_url']);
                return $result;
            })->all();
            return self::reply(['items'=>$items,'next_after'=>$more?end($items)['machine_id']:null]);
        });
    }

    /** Historical observations are independent of current admission and credentials. */
    public function history(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['machine_id'=>'required|integer|min:1','range_hours'=>'required|integer|in:1,6,12,24']);
        $machine=self::machine((int)$v['machine_id']);$scope=self::scope((int)$machine->id);
        $now=time();$hours=(int)$v['range_hours'];
        return self::reply(['machine_id'=>(int)$machine->id,'range_hours'=>$hours,'server_now'=>$now,
            'retention_hours'=>24,'resolution_seconds'=>60,
            'samples'=>$scope?NativeMachineHistory::read((int)$scope->id,$hours,$now):[]]);
    }

    /** Read-only, secret-free component status and extension-node inventory. */
    public function status(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['machine_id'=>'required|integer|min:1']);
        return DB::transaction(function()use($v){
            $machine=self::machine((int)$v['machine_id']);
            $scope=self::scope((int)$machine->id);
            $result=self::state($machine,$scope);
            $result['bootstrap_rotation_available']=$scope&&$result['admission_available']&&
                (int)$scope->last_seen===0&&!DB::table('xse_native_nodes')->where('scope_id',$scope->id)->exists();
            $op=$scope?NativeMaintenance::pending((int)$scope->id):null;
            $result['maintenance']=$op?NativeMaintenance::view($op):null;
            $result['build_versions']=NativeBuildVersion::view($scope?(int)$scope->id:null);
            $result['credential_storage_ready']=$scope&&property_exists($scope,'machine_token_enc');
            $result['credential_available']=$result['admission_available']&&!$op&&isset($scope->machine_token_enc);
            if($op)$result['bootstrap_rotation_available']=false;
            $result['nodes']=[];
            $detach=$scope?NativeNodeDetach::catalog(DB::table('xse_native_nodes')->where('scope_id',$scope->id)->pluck('node_id')->all()):[];
            if($scope){
                $result['nodes']=DB::table('xse_native_nodes as b')
                    ->join('v2_server as n','n.id','=','b.node_id')
                    ->where('b.scope_id',$scope->id)->where('b.product_managed',true)
                    ->where('b.product_retired_at',0)->where('n.type','snell')
                    ->whereNotIn('b.node_id',array_keys(array_filter($detach,fn($op)=>$op->state==='detached')))
                    ->orderBy('b.node_id')->limit(NativeProductMachine::MAX_NODES)
                    ->get(['b.node_id','n.name','n.host','n.server_port','b.enabled','b.product_activated_at','b.product_revision','n.u','n.d','n.transfer_enable','n.protocol_settings'])
                    ->map(function($n)use($scope,$result,$detach){
                        $settings=json_decode($n->protocol_settings,true,512,JSON_THROW_ON_ERROR);
                        return [
                            'version'=>(int)$settings['version'],'obfs'=>(string)($settings['obfs']??''),
                            'state'=>$n->enabled?'enabled':($n->product_activated_at?'stopped':'draft'),
                            'id'=>(int)$n->node_id,'name'=>$n->name,'type'=>'snell','association_state'=>$detach[$n->node_id]->state??'attached',
                            'host'=>$n->host,'port'=>(int)$n->server_port,
                            'activated'=>(bool)$n->enabled,'revision'=>(int)$n->product_revision,
                            'shadowtls'=>NativeShadowTLS::publicView((int)$n->node_id),
                            'runtime'=>NativeRuntimeTelemetry::read((int)$scope->id,(int)$n->node_id,(int)$n->product_revision,(int)$scope->runtime_generation,
                                $result['admission_available']&&(bool)$n->enabled&&!NativeProductPolicy::capped($n)),
                        ];
                    })->all();
            }
            $result['communication']=NativeWatchPresence::summary($scope,$result['admission_available'],$result['nodes']);
            return self::reply($result);
        });
    }

    /**
     * Only never-used scopes may be rotated in this slice. A used scope can
     * carry outstanding grants/receipts and needs a drain-aware rotation flow.
     * The old native Machine token is never read or modified.
     */
    public function rotateBootstrapToken(Request $r): JsonResponse
    {
        self::gate();
        $v=$r->validate(['machine_id'=>'required|integer|min:1','missing_scope_id'=>'sometimes|integer|min:1']);
        return DB::transaction(function()use($v){
            $machine=self::machine((int)$v['machine_id'],true);
            $scope=self::scope((int)$machine->id,true);
            abort_unless($scope&&$scope->enabled&&$scope->machine_admission_enabled&&$machine->is_active,409,'Enabled Snell Machine required');
            if(isset($v['missing_scope_id']))
                abort_unless((int)$scope->id===(int)$v['missing_scope_id']&&$scope->kind==='machine'&&
                    property_exists($scope,'machine_token_enc')&&$scope->machine_token_enc===null,409,'Refresh Snell credential status');
            NativeMaintenance::assertMutable((int)$scope->id);
            abort_if((int)$scope->last_seen!==0||DB::table('xse_native_nodes')->where('scope_id',$scope->id)->exists(),409,'Used scope requires drain-aware credential rotation');
            $token=bin2hex(random_bytes(32));
            DB::table('xse_native_scopes')->where('id',$scope->id)->update(self::credentialFields($token));
            return self::reply(self::state($machine,self::scope((int)$machine->id))+['token'=>$token]);
        },3);
    }
}
