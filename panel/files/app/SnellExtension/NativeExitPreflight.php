<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * A conservative database-only exit observation. Never changes admission,
 * publication, grants, receipts, native servers or database schema.
 * It cannot prove that remote processes have stopped, nor certify a future
 * upstream protocol migration. Run after an operator-imposed change freeze.
 */
final class NativeExitPreflight
{
    private const MAX_SCOPES=1000;
    private const MAX_NODES=10000;

    public static function retirementEvidence(object $op,array $expected): bool {
        if($op->action!=='retire'||$op->state!=='completed'||(int)$op->ack_at<=0||
            (int)$op->finished_at<(int)$op->ack_at)return false;
        try{
            $ids=json_decode($op->node_ids,true,512,JSON_THROW_ON_ERROR);
            $proof=json_decode($op->proof??'null',true,512,JSON_THROW_ON_ERROR);
        }catch(\JsonException $e){return false;}
        if(!is_array($ids)||!array_is_list($ids)||!is_array($proof)||!array_is_list($proof)||
            count($ids)!==count($expected)||count($proof)!==count($expected))return false;
        foreach($ids as $id)if(!is_int($id)||$id<1)return false;
        sort($ids,SORT_NUMERIC);sort($expected,SORT_NUMERIC);
        if($ids!==$expected)return false;
        $actual=[];
        foreach($proof as $p){
            if(!is_array($p)||!is_int($p['node_id']??null)||($p['pending_reports']??null)!==0||
                ($p['blocked_grants']??null)!==0||!is_int($p['capture_sequence']??null)||$p['capture_sequence']<=0||
                !is_string($p['digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['digest']))return false;
            $actual[]=$p['node_id'];
        }
        sort($actual,SORT_NUMERIC);return $actual===$expected;
    }

    public static function inspect(): array {
        // A transaction gives a consistent read on the supported default
        // engines; callers must still quiesce extension writes and recheck.
        return DB::transaction(function(){
            $blockers=[];
            $add=function(string $code,int $count)use(&$blockers){if($count>0)$blockers[$code]=$count;};
            $add('legacy_agents_enabled',(int)DB::table('xse_agents')->where('enabled',true)->count());
            $add('legacy_instances_active_or_unsettled',(int)DB::table('xse_instances')->where(function($q){
                $q->where('desired',true)->orWhere('ready',true)->orWhereColumn('observed_u','!=','charged_u')->orWhereColumn('observed_d','!=','charged_d');
            })->count());
            $add('pending_reconciliation',(int)DB::table('xse_native_reconciliation')->where('state','pending')->count());
            $add('pending_quota_refresh',(int)DB::table('xse_native_quota_pending')->count());
            $add('pending_reset_barriers',(int)DB::table('xse_native_reset_barriers')->where('state','pending')->count());
            $add('open_quota_reservations',(int)DB::table('xse_native_quota_reservations')->whereNull('closed_at')->count());
            $add('open_maintenance',(int)DB::table('xse_native_maintenance')->whereIn('state',['draining','ready','rotated'])->count());
            $add('strict_history_requires_separate_review',(int)DB::table('xse_native_period_fences')->count()+
                (int)DB::table('xse_native_billing_grants')->where(function($q){$q->whereNotNull('node_generation')->orWhereNotNull('user_generation');})->count());
            $scopes=DB::table('xse_native_scopes')->orderBy('id')->limit(self::MAX_SCOPES+1)->get(['id','kind','enabled','machine_admission_enabled','native_machine_id']);
            $nodes=DB::table('xse_native_nodes as b')->leftJoin('v2_server as n','n.id','=','b.node_id')->orderBy('b.node_id')->limit(self::MAX_NODES+1)
                ->get(['b.node_id','b.scope_id','b.enabled','b.billing_enabled','b.product_managed','b.product_ingress','b.product_activated_at','b.product_retired_at','b.product_publish',
                    'n.id as server_id','n.type','n.show','n.enabled as native_enabled','n.machine_id','n.parent_id']);
            $add('inventory_limit_exceeded',(int)($scopes->count()>self::MAX_SCOPES||$nodes->count()>self::MAX_NODES));
            $add('native_snell_rows_outside_managed_inventory',(int)DB::table('v2_server as n')->where('n.type','snell')->whereNotExists(function($q){
                $q->selectRaw('1')->from('xse_native_nodes as b')->whereColumn('b.node_id','n.id');
            })->count());
            $known=[];$used=[];$fenced=0;$unsafe=0;$legacy=0;$proofMissing=0;
            foreach($scopes as $s){
                $id=(int)$s->id;$known[$id]=$s;
                if($s->enabled&&($s->kind!=='machine'||$s->native_machine_id===null||$s->machine_admission_enabled))$fenced++;
            }
            foreach($nodes as $n){
                $id=(int)$n->node_id;$sid=(int)$n->scope_id;
                if(!$n->product_managed||$n->product_ingress)$legacy++;
                if(!isset($known[$sid])||$n->server_id===null||$n->type!=='snell'||$n->show||$n->native_enabled||
                    $n->machine_id!==null||$n->parent_id!==null||$n->enabled||$n->product_publish||!(int)$n->product_retired_at)$unsafe++;
                if($n->product_activated_at||$n->billing_enabled)$used[$sid][]=$id;
            }
            foreach($used as $sid=>$ids){
                // Existing maintenance finish already required a fresh node
                // drain proof and historical audit. Do not mint or fake one.
                $op=DB::table('xse_native_maintenance')->where('scope_id',$sid)->where('action','retire')->where('state','completed')->orderByDesc('id')->first();
                if(!$op||!self::retirementEvidence($op,$ids))$proofMissing++;
            }
            $add('scope_admission_not_fenced',$fenced);
            $add('unsafe_or_unretired_native_nodes',$unsafe);
            $add('legacy_or_private_ingress_requires_review',$legacy);
            $add('used_scope_missing_completed_retirement_evidence',$proofMissing);
            return ['status'=>$blockers?'blocked':'database_preflight_passed',
                'database_observation_only'=>true,'blockers'=>$blockers,'scope_count'=>$scopes->count(),'node_count'=>$nodes->count(),
                'runtime_drained'=>null,'database_migration_verified'=>null,'source_restore_authorized'=>false,
                'production_ready'=>false,'observed_at'=>gmdate('c')];
        },1);
    }
}
