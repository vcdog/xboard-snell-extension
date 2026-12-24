<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Scope-wide maintenance barrier. This is deliberately conservative:
 * no automatic completion without a current authenticated node proof.
 * No receipt/grant deletion or in-place settlement identity migration.
 */
final class NativeMaintenance
{
    private const OPEN=['draining','ready','rotated'];
    private const MAX_NODES=64;
    private const PROOF_TTL=120;
    private static function gate(): void {
        NativeProductController::gate();
        abort_unless(filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN),404);
    }
    private static function reply(array $r) {
        return response()->json($r)->header('Cache-Control','no-store, private');
    }
    public static function pending(int $scope,bool $lock=false): ?object {
        $q=DB::table('xse_native_maintenance')->where('scope_id',$scope)->whereIn('state',self::OPEN)->orderByDesc('id');
        if($lock)$q->lockForUpdate();
        return $q->first();
    }
    public static function assertMutable(int $scope): void {
        abort_if(self::pending($scope,true)!==null,409,'Machine maintenance in progress');
    }
    private static function scope(int $id): object {
        $s=DB::table('xse_native_scopes')->where('id',$id)->lockForUpdate()->first();
        abort_unless($s&&$s->enabled&&$s->kind==='machine'&&NativeProductMachine::id($s)!==null,409,'Enabled managed Machine scope required');
        return $s;
    }
    private static function nodes(object $s,bool $requireRetired=false): array {
        $rows=DB::table('xse_native_nodes')->where('scope_id',$s->id)->orderBy('node_id')->limit(self::MAX_NODES+1)->lockForUpdate()->get();
        abort_if($rows->count()>self::MAX_NODES,409,'Historical node inventory exceeds maintenance bound');
        $used=[];
        foreach($rows as $b){
            abort_unless($b->product_managed&&!$b->product_ingress,409,'Legacy or ingress binding requires manual review');
            if($requireRetired)abort_unless((int)$b->product_retired_at>0&&!$b->enabled&&!$b->product_publish,
                409,'仍有关联的 Snell 节点，请先退役所有节点，包括草稿和已停用的节点。');
            if($b->product_activated_at||$b->billing_enabled)$used[]=(int)$b->node_id;
        }
        return $used;
    }
    private static function retiredInventory(object $s): array {
        abort_unless($s->kind==='machine',409,'Snell 服务器绑定异常，请检查关联记录。');
        abort_if(self::pending((int)$s->id,true)||DB::table('xse_native_maintenance')
            ->where('target_scope_id',$s->id)->whereIn('state',self::OPEN)->lockForUpdate()->first(['id']),
            409,'该服务器正在维护或迁移，请先完成或取消任务。');
        $used=self::nodes($s,true);
        abort_if(DB::table('xse_native_reconciliation')->where('scope_id',$s->id)->where('state','pending')->exists(),
            409,'该服务器有待处理的 Snell 对账记录，请先完成对账。');
        foreach(['xse_native_billing_grants','xse_native_receipts'] as $table){
            abort_if(DB::table($table)->where('scope_id',$s->id)->whereNotIn('node_id',$used)->exists(),
                409,'Snell 计费记录与历史节点不匹配，请先核对账本。');
        }
        return $used;
    }
    public static function auditOfflineRetirement(object $s): array {
        $used=self::retiredInventory($s);
        self::audit($s,$used);
        return $used;
    }
    /** Caller holds Machine and Scope locks. Return whether settlement must remain available. */
    public static function checkMachineDrop(object $s): bool {
        $used=self::retiredInventory($s);
        if(!$used)return false;
        // Individual node tombstones alone do not prove that the agent drained its ledger.
        $op=DB::table('xse_native_maintenance')->where('scope_id',$s->id)->where('state','completed')
            ->orderByDesc('id')->lockForUpdate()->first();
        abort_unless(!$s->machine_admission_enabled&&$op&&$op->action==='retire'&&$op->ack_at&&$op->finished_at&&
            $op->proof!==null&&self::ids($op)===$used,409,'该服务器曾启用 Snell 节点，请先完成整机 Snell 退役和节点端排空确认。');
        return true;
    }
    private static function ids(object $op): array {
        return json_decode($op->node_ids,true,512,JSON_THROW_ON_ERROR);
    }
    public static function view(object $op): array {
        return ['id'=>(int)$op->id,'scope_id'=>(int)$op->scope_id,'action'=>$op->action,'state'=>$op->state,
            'node_ids'=>self::ids($op),'source_node_id'=>$op->source_node_id===null?null:(int)$op->source_node_id,
            'target_node_id'=>$op->target_node_id===null?null:(int)$op->target_node_id,
            'ack_at'=>(int)$op->ack_at,'proof_fresh'=>(int)$op->ack_at>0&&time()-(int)$op->ack_at<=self::PROOF_TTL,
            'new_token_seen_at'=>(int)$op->new_token_seen_at]+
            ($op->action==='policy'?['source_revision'=>(int)$op->source_revision,'policy_before'=>json_decode($op->policy_before,true,512,JSON_THROW_ON_ERROR),
                'policy_after'=>json_decode($op->policy_after,true,512,JSON_THROW_ON_ERROR)]:[])+
            ($op->action==='transport'?['source_revision'=>(int)$op->source_revision,'transport_before'=>json_decode($op->policy_before,true,512,JSON_THROW_ON_ERROR),
                'transport_after'=>json_decode($op->policy_after,true,512,JSON_THROW_ON_ERROR)]:[]);
    }
    private static function target(object $s,int $id,int $revision): array {
        abort_unless(NativeProductMachine::active($s),409,'Target Machine is not admitting');
        self::assertMutable((int)$s->id);
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$id)->lockForUpdate()->first();
        $n=Server::where('type','snell')->lockForUpdate()->find($id);
        abort_unless($b&&$n&&$b->product_managed&&!$b->product_ingress&&!$b->enabled&&!$b->billing_enabled&&!$b->product_activated_at&&!$b->product_retired_at&&
            (int)$b->product_revision===$revision&&!$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&
            !NativeStrictEvidence::nodeLocked($id)&&!DB::table('xse_native_billing_grants')->where('node_id',$id)->exists()&&
            !DB::table('xse_native_receipts')->where('node_id',$id)->exists()&&(int)$n->u===0&&(int)$n->d===0&&
            hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),409,'Target draft changed or already used');
        NativeNodeDetach::assertMutable($id);
        NativeProductMachine::assertPort($s,(int)$n->server_port,$id);
        abort_if(NativeProductPolicy::capped($n),409,'Target limit reached');
        return [$b,$n];
    }
    public function begin(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','action'=>'required|in:rotate,retire,migrate,policy,transport',
            'source_node_id'=>'required_if:action,migrate,policy,transport|integer|min:1','source_revision'=>'required_if:action,migrate,policy,transport|integer|min:1',
            'target_scope_id'=>'required_if:action,migrate|integer|min:1','target_node_id'=>'required_if:action,migrate|integer|min:1',
            'target_revision'=>'required_if:action,migrate|integer|min:1']);
        $proposal=$v['action']==='policy'?NativeUsedPolicy::validate($r):($v['action']==='transport'?NativeShadowTLS::proposal($r):null);
        $operator=(int)Auth::id();abort_unless($operator>0,403);
        return DB::transaction(function()use($v,$operator,$proposal){
            $sid=(int)$v['scope_id'];$migration=$v['action']==='migrate';
            $ids=[$sid];if($migration){abort_if((int)$v['target_scope_id']===$sid,422,'Different target Machine required');$ids[]=(int)$v['target_scope_id'];}
            sort($ids,SORT_NUMERIC);$scopes=[];foreach($ids as $id)$scopes[$id]=self::scope($id);
            $s=$scopes[$sid];
            // A deleted host may retain a settlement identity, never a new maintenance session.
            abort_unless(DB::table('v2_server_machine')->where('id',$s->native_machine_id)->exists(),409,'原生服务器已删除。');
            self::assertMutable($sid);$used=self::nodes($s);
            if(isset($v['source_node_id']))NativeNodeDetach::assertMutable((int)$v['source_node_id']);
            if($migration){
                $b=DB::table('xse_native_nodes')->where('scope_id',$sid)->where('node_id',$v['source_node_id'])->lockForUpdate()->first();
                abort_unless($b&&$b->product_managed&&$b->product_activated_at&&!$b->product_retired_at&&
                    (int)$b->product_revision===(int)$v['source_revision'],409,'Source used node changed');
                abort_if(NativeShadowTLS::publicView((int)$b->node_id)['enabled'],409,'Disable ShadowTLS in audited maintenance before migrating');
                self::target($scopes[(int)$v['target_scope_id']],(int)$v['target_node_id'],(int)$v['target_revision']);
            }
            $policyFields=[];
            if($proposal!==null){
                [$b,$n]=NativeUsedPolicy::locked($s,(int)$v['source_node_id'],(int)$v['source_revision']);
                if($v['action']==='transport'){
                    $before=NativeShadowTLS::publicView((int)$n->id);
                    NativeShadowTLS::assertCandidate($s,$b,$n,$proposal);
                }else{
                    $before=NativeUsedPolicy::current($n);
                    NativeUsedPolicy::candidate($b,$n,$proposal);
                    abort_if($before===$proposal,422,'No billing policy change');
                }
                $policyFields=['source_node_id'=>(int)$n->id,'source_revision'=>(int)$b->product_revision,
                    'policy_before'=>json_encode($before,JSON_THROW_ON_ERROR),'policy_after'=>json_encode($proposal,JSON_THROW_ON_ERROR)];
            }
            $id=DB::table('xse_native_maintenance')->insertGetId($policyFields+['scope_id'=>$sid,'challenge'=>bin2hex(random_bytes(16)),
                'action'=>$v['action'],'state'=>'draining','node_ids'=>json_encode($used,JSON_THROW_ON_ERROR),
                'source_node_id'=>$migration?(int)$v['source_node_id']:null,'target_scope_id'=>$migration?(int)$v['target_scope_id']:null,
                'target_node_id'=>$migration?(int)$v['target_node_id']:null,'target_revision'=>$migration?(int)$v['target_revision']:null,
                'resume_admission'=>(bool)$s->machine_admission_enabled,'operator_id'=>$operator,'created_at'=>time()]);
            NativeRuntimeTelemetry::advanceScope($sid);
            DB::table('xse_native_scopes')->where('id',$sid)->update(['machine_admission_enabled'=>false]);
            return self::reply(self::view(DB::table('xse_native_maintenance')->where('id',$id)->first()));
        },3);
    }
    public function status(Request $r) {
        self::gate();$v=$r->validate(['scope_id'=>'required|integer|min:1']);
        return self::reply(['maintenance'=>($op=self::pending((int)$v['scope_id']))?self::view($op):null]);
    }
    /** Node-authenticated caller holds the scope lock. */
    public static function challenge(object $s): array {
        $op=self::pending((int)$s->id,true);
        if(!$op)return ['scope_id'=>(int)$s->id,'challenge'=>null,'node_ids'=>[]];
        abort_if($s->machine_admission_enabled,409,'Maintenance admission invariant violated');
        if($op->state==='rotated'){
            DB::table('xse_native_maintenance')->where('id',$op->id)->update(['new_token_seen_at'=>time()]);
            return ['scope_id'=>(int)$s->id,'challenge'=>null,'node_ids'=>[]];
        }
        return ['scope_id'=>(int)$s->id,'challenge'=>$op->challenge,'node_ids'=>self::ids($op)];
    }
    public static function acknowledge(object $s,array $v): array {
        $op=self::pending((int)$s->id,true);
        abort_unless($op&&in_array($op->state,['draining','ready'],true)&&!$s->machine_admission_enabled&&
            hash_equals($op->challenge,$v['challenge']),409,'Maintenance challenge changed');
        $proof=$v['nodes'];usort($proof,fn($a,$b)=>(int)$a['node_id']<=>(int)$b['node_id']);
        abort_unless(array_map(fn($n)=>(int)$n['node_id'],$proof)===self::ids($op)&&self::nodes($s)===self::ids($op),409,'Incomplete local ledger inventory');
        foreach($proof as $n)abort_unless((int)$n['pending_reports']===0&&(int)$n['blocked_grants']===0&&
            (int)$n['capture_sequence']>0,409,'Local drain evidence incomplete');
        DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'ready','ack_at'=>time(),'proof'=>json_encode($proof,JSON_THROW_ON_ERROR)]);
        return ['scope_id'=>(int)$s->id,'challenge'=>$op->challenge,'accepted'=>true];
    }
    /** Audit every relevant month, bounded, and compare to lifetime raw counters. */
    private static function audit(object $s,array $ids): void {
        $budget=128;
        foreach($ids as $id){
            $n=Server::where('type','snell')->lockForUpdate()->find($id);
            $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$id)->lockForUpdate()->first();
            abort_unless($n&&$b&&$b->product_managed&&$b->billing_enabled&&!NativeStrictEvidence::nodeLocked($id),409,'Historical billing boundary unavailable');
            abort_if(DB::table('xse_native_reconciliation')->where('scope_id',$s->id)->where('node_id',$id)->where('state','pending')->exists(),409,'Unresolved reconciliation');
            $earliest=min(array_filter([(int)$b->product_activated_at,time(),
                (int)DB::table('xse_native_receipts')->where('scope_id',$s->id)->where('node_id',$id)->min('received_at'),
                (int)DB::table('v2_stat_server')->where('server_id',$id)->where('server_type','snell')->min('record_at')]));
            $at=strtotime(date('Y-m-01',$earliest));$last=strtotime(date('Y-m-01'));$u=0;$d=0;
            for(;$at<=$last;$at=strtotime('+1 month',$at)){
                abort_if(--$budget<0,409,'Historical audit exceeds bounded maintenance budget');
                try{$a=NativeBillingAudit::inspectLocked((int)$s->id,[$id],date('Y-m',$at));}
                catch(\DomainException $e){abort(409,'Historical billing audit unavailable');}
                $v=$a['nodes'][0];
                abort_unless($a['status']==='balanced'&&(int)$v['pending_reconciliation']===0,409,'Historical billing mismatch or incomplete evidence');
                abort_if($u>PHP_INT_MAX-$v['expected_upload']||$d>PHP_INT_MAX-$v['expected_download'],409,'Counter overflow');
                $u+=$v['expected_upload'];$d+=$v['expected_download'];
            }
            abort_unless($u===(int)$n->u&&$d===(int)$n->d,409,'Lifetime node counter does not match audited ledger');
        }
    }
    public function cancel(Request $r) {
        self::gate();$v=$r->validate(['scope_id'=>'required|integer|min:1','id'=>'required|integer|min:1']);
        return DB::transaction(function()use($v){
            $s=self::scope((int)$v['scope_id']);$op=self::pending((int)$s->id,true);
            abort_unless($op&&(int)$op->id===(int)$v['id']&&in_array($op->state,['draining','ready'],true)&&!$s->machine_admission_enabled,409,'Maintenance cannot be cancelled after rotation');
            DB::table('xse_native_scopes')->where('id',$s->id)->update(['machine_admission_enabled'=>(bool)$op->resume_admission]);
            DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'cancelled','finished_at'=>time()]);
            return self::reply(['id'=>(int)$op->id,'state'=>'cancelled']);
        },3);
    }
    public function finish(Request $r) {
        self::gate();
        $v=$r->validate(['scope_id'=>'required|integer|min:1','id'=>'required|integer|min:1','reissue'=>'sometimes|boolean','activate_target'=>'sometimes|boolean']);
        return DB::transaction(function()use($v){
            $sid=(int)$v['scope_id'];
            // Discover target scope, then acquire stable ordered scope locks.
            $hint=DB::table('xse_native_maintenance')->where('id',$v['id'])->where('scope_id',$sid)->first();
            abort_unless($hint,404);
            $ids=[$sid];if($hint->target_scope_id)$ids[]=(int)$hint->target_scope_id;
            sort($ids,SORT_NUMERIC);$scopes=[];foreach($ids as $id)$scopes[$id]=self::scope($id);
            $s=$scopes[$sid];$op=self::pending($sid,true);
            abort_unless($op&&(int)$op->id===(int)$v['id']&&!$s->machine_admission_enabled,409,'Maintenance changed');
            if($op->state==='rotated'){
                if(!empty($v['reissue'])){
                    abort_unless($op->action==='rotate'&&(int)$op->new_token_seen_at===0,409,'New credential already authenticated');
                    $token=bin2hex(random_bytes(32));
                    DB::table('xse_native_scopes')->where('id',$sid)->update(NativeMachineAdmin::credentialFields($token));
                    return self::reply(['id'=>(int)$op->id,'state'=>'rotated','token'=>$token,'scope_id'=>$sid]);
                }
                abort_unless($op->action==='rotate'&&(int)$op->new_token_seen_at>0,409,'Install new credential and wait for authenticated confirmation');
                $machine=DB::table('v2_server_machine')->where('id',NativeProductMachine::id($s))->first();
                abort_unless($machine&&$machine->is_active,409,'Native Machine disabled');
                DB::table('xse_native_scopes')->where('id',$sid)->update(['machine_admission_enabled'=>(bool)$op->resume_admission]);
                DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'completed','finished_at'=>time()]);
                return self::reply(['id'=>(int)$op->id,'state'=>'completed']);
            }
            abort_unless($op->state==='ready'&&time()-(int)$op->ack_at<=self::PROOF_TTL&&(int)$op->ack_at>0&&
                self::nodes($s)===self::ids($op),409,'Fresh complete node drain proof required');
            self::audit($s,self::ids($op));
            if($op->action==='policy')return self::reply(NativeUsedPolicy::finish($s,$op));
            if($op->action==='transport')return self::reply(NativeShadowTLS::finish($s,$op));
            if($op->action==='rotate'){
                $token=bin2hex(random_bytes(32));
                DB::table('xse_native_scopes')->where('id',$sid)->update(NativeMachineAdmin::credentialFields($token));
                DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'rotated','new_token_seen_at'=>0]);
                return self::reply(['id'=>(int)$op->id,'state'=>'rotated','token'=>$token,'scope_id'=>$sid]);
            }
            $q=DB::table('xse_native_nodes')->where('scope_id',$sid)->where('product_managed',true)->where('product_retired_at',0);
            if($op->action==='migrate'){
                [$target,$n]=self::target($scopes[(int)$op->target_scope_id],(int)$op->target_node_id,(int)$op->target_revision);
                $q->where('node_id',$op->source_node_id);
                abort_unless((clone $q)->exists(),409,'Source no longer available');
                // Keep destination as a hidden, unused draft. The operator
                // explicitly activates it after reviewing destination policy.
                DB::table('xse_native_scopes')->where('id',$sid)->update(['machine_admission_enabled'=>(bool)$op->resume_admission]);
            }
            $q->update(['enabled'=>false,'product_retired_at'=>time(),'product_revision'=>DB::raw('product_revision + 1')]+NativeProductIngress::clearPublication());
            $activated=false;
            if($op->action==='migrate'&&!empty($v['activate_target'])){
                NativeProductController::stateLocked($scopes[(int)$op->target_scope_id],$target,$n,'enable');$activated=true;
            }
            DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'completed','finished_at'=>time()]);
            return self::reply(['id'=>(int)$op->id,'state'=>'completed','target_node_id'=>$op->target_node_id===null?null:(int)$op->target_node_id,'target_activated'=>$activated]);
        },3);
    }
}
