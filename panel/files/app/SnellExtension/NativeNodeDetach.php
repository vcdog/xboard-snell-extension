<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A detached node retains its immutable settlement scope and complete history. */
final class NativeNodeDetach
{
    public static function ready(): bool { return Schema::hasTable('xse_native_node_detach'); }
    public static function catalog(array $ids): array {
        return $ids&&self::ready()?DB::table('xse_native_node_detach')->whereIn('node_id',$ids)->get()->keyBy('node_id')->all():[];
    }
    public static function assertMutable(int $node): void {
        abort_if(self::ready()&&DB::table('xse_native_node_detach')->where('node_id',$node)->exists(),
            409,'Node detach is pending or completed; configuration and billing history retained');
    }
    public static function associated($query,string $column='b.node_id') {
        if(self::ready())$query->whereNotIn($column,DB::table('xse_native_node_detach')->where('state','detached')->select('node_id'));
        return $query;
    }
    public static function admitted($query,string $column='b.node_id') {
        if(self::ready())$query->whereNotIn($column,DB::table('xse_native_node_detach')->select('node_id'));
        return $query;
    }
    public static function view(object $op): array {
        return ['node_id'=>(int)$op->node_id,'scope_id'=>(int)$op->scope_id,'revision'=>(int)$op->revision,
            'association_state'=>$op->state,'requested_at'=>(int)$op->created_at,'detached_at'=>(int)$op->finished_at];
    }
    private static function unused(object $b,Server $n): bool {
        if($b->enabled||$b->product_activated_at||$b->billing_enabled||(string)$n->u!=='0'||(string)$n->d!=='0'||
            NativeStrictEvidence::nodeLocked((int)$n->id))return false;
        foreach(['xse_native_billing_grants','xse_native_receipts','xse_native_reconciliation','xse_native_usage_resets'] as $table)
            if(DB::table($table)->where('node_id',$n->id)->exists())return false;
        return true;
    }
    public function begin(Request $r) {
        NativeProductController::gate();abort_unless(self::ready(),503,'Node detach migration required');
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1']);
        $operator=(int)Auth::id();abort_unless($operator>0,403);
        NativeLedger::requireTransactional(['xse_native_scopes','xse_native_nodes','xse_native_node_detach','v2_server']);
        $data=DB::transaction(function()use($v,$operator){
            $s=DB::table('xse_native_scopes')->where('id',$v['scope_id'])->lockForUpdate()->first();
            abort_unless($s&&$s->kind==='machine'&&NativeProductMachine::id($s)!==null,404);
            NativeMaintenance::assertMutable((int)$s->id);
            $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->lockForUpdate()->first();
            $n=Server::where('type','snell')->lockForUpdate()->find($v['node_id']);
            abort_unless($b&&$n&&$b->product_managed,404);
            $prior=DB::table('xse_native_node_detach')->where('node_id',$n->id)->lockForUpdate()->first();
            if($prior){
                abort_unless((int)$prior->scope_id===(int)$s->id&&(int)$prior->requested_revision===(int)$v['revision'],409,'Detach revision changed');
                return self::view($prior);
            }
            abort_unless($s->enabled&&NativeProductMachine::active($s)&&!$b->product_retired_at&&
                (int)$b->product_revision===(int)$v['revision']&&(int)$b->product_revision<PHP_INT_MAX-1&&
                !$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&($n->protocol_settings['backend']??'')==='native_preview'&&
                hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),409,'Node association changed');
            $unused=self::unused($b,$n);$revision=(int)$b->product_revision+1;
            // Stop only this node in the same transaction. Existing grants stay settleable.
            NativeProductController::stateLocked($s,$b,$n,'stop');
            DB::table('xse_native_node_detach')->insert([
                'node_id'=>$n->id,'scope_id'=>$s->id,'machine_id'=>$s->native_machine_id,
                'requested_revision'=>(int)$v['revision'],'revision'=>$revision,'port'=>(int)$n->server_port,
                'endpoint_hash'=>$b->endpoint_hash,'nonce'=>bin2hex(random_bytes(16)),'expected_unused'=>$unused,
                'state'=>'draining','operator_id'=>$operator,'created_at'=>time()]);
            return self::view(DB::table('xse_native_node_detach')->where('node_id',$n->id)->first());
        },3);
        return response()->json($data)->header('Cache-Control','no-store, private');
    }
    /** Reclaim only the original endpoint. Activation and publication remain separate. */
    public function rebind(Request $r) {
        NativeProductController::gate();
        $admin=Auth::guard('sanctum')->user();
        abort_unless($admin?->is_admin&&(int)$admin->id>0,403);
        $v=$r->validate(['scope_id'=>'required|integer|min:1','node_id'=>'required|integer|min:1','revision'=>'required|integer|min:1']);
        NativeLedger::requireTransactional(['v2_server_machine','v2_server','xse_native_nodes','xse_native_scopes',
            'xse_native_node_detach','xse_native_lifecycle_events','xse_native_maintenance','xse_native_reconciliation']);
        $data=DB::transaction(function()use($v,$admin){
            $machine=DB::table('xse_native_scopes')->where('id',$v['scope_id'])->value('native_machine_id');
            abort_unless($machine&&DB::table('v2_server_machine')->where('id',$machine)->lockForUpdate()->first(),409,'原服务器不存在');
            $s=DB::table('xse_native_scopes')->where('id',$v['scope_id'])->lockForUpdate()->first();
            abort_unless($s&&(int)$s->native_machine_id===(int)$machine&&$s->enabled&&NativeProductMachine::active($s),409,'请先启用原服务器及 Snell 接入');
            NativeMaintenance::assertMutable((int)$s->id);
            $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$v['node_id'])->lockForUpdate()->first();
            $n=Server::where('type','snell')->lockForUpdate()->find($v['node_id']);
            $op=DB::table('xse_native_node_detach')->where('node_id',$v['node_id'])->lockForUpdate()->first();
            abort_unless($b&&$n&&$op&&$op->state==='detached'&&$op->finished_at>0&&
                preg_match('/^[a-f0-9]{64}$/D',(string)$op->proof_digest)&&
                (int)$op->scope_id===(int)$s->id&&(int)$op->machine_id===(int)$machine&&
                (int)$op->revision===(int)$v['revision']&&(int)$op->revision===(int)$b->product_revision&&
                (int)$op->revision<PHP_INT_MAX&&$b->product_managed&&!$b->product_retired_at&&
                !$b->enabled&&!$b->product_publish&&!$b->product_ingress&&!$n->show&&!$n->enabled&&
                $n->machine_id===null&&$n->parent_id===null&&($n->protocol_settings['backend']??'')==='native_preview'&&
                (int)$op->port===(int)$n->server_port&&hash_equals(self::tombstone($op),$b->endpoint_hash)&&
                hash_equals($op->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),409,'解绑状态或节点版本已变化，请刷新');
            abort_if(DB::table('xse_native_reconciliation')->where('scope_id',$s->id)->where('node_id',$n->id)
                ->where('state','pending')->lockForUpdate()->first(),409,'请先处理节点对账记录');
            $others=DB::table('xse_native_nodes as b')->where('b.scope_id',$s->id)
                ->where(fn($q)=>$q->whereNull('b.product_retired_at')->orWhere('b.product_retired_at',0));
            abort_if(self::associated($others)->count()>=NativeProductMachine::MAX_NODES,409,'原服务器节点数已达上限');
            abort_if(NativeProductMachine::endpointReserved(strtolower($n->host),(int)$n->server_port,(int)$n->id),409,'原地址和端口已被占用');
            NativeProductMachine::assertPort($s,(int)$n->server_port,(int)$n->id);
            NativeShadowTLS::assertActivation($s,$b,$n);
            $revision=(int)$op->revision+1;
            DB::table('xse_native_lifecycle_events')->insert(['action'=>'rebind','machine_id'=>$machine,'scope_id'=>$s->id,
                'node_id'=>$n->id,'revision'=>$revision,'operator_id'=>$admin->id,'created_at'=>time(),
                'evidence'=>json_encode(['detach'=>$op],JSON_THROW_ON_ERROR)]);
            DB::table('xse_native_nodes')->where('node_id',$n->id)->update(['product_revision'=>$revision,'endpoint_hash'=>$op->endpoint_hash]);
            DB::table('xse_native_node_detach')->where('node_id',$n->id)->delete();
            return ['node_id'=>(int)$n->id,'scope_id'=>(int)$s->id,'revision'=>$revision,'association_state'=>'attached'];
        },3);
        return response()->json($data)->header('Cache-Control','no-store, private');
    }
    public static function tombstone(object $op): string {
        return 'detached:'.substr(hash('sha256',implode('|',[$op->scope_id,$op->node_id,$op->nonce,$op->revision,$op->endpoint_hash])),0,55);
    }
    public static function released(object $row): bool {
        if(!str_starts_with((string)$row->endpoint_hash,'detached:'))return false;
        $op=self::catalog([(int)$row->id])[(int)$row->id]??null;
        return $op&&$op->state==='detached'&&(int)$op->finished_at>0&&
            (int)$op->scope_id===(int)$row->scope_id&&(int)$op->revision===(int)$row->product_revision&&
            (int)$op->port===(int)$row->server_port&&hash_equals($op->endpoint_hash,hash('sha256',strtolower($row->host).':'.(int)$row->server_port))&&
            !$row->enabled&&!$row->product_publish&&!$row->native_enabled&&!$row->show&&
            $row->machine_id===null&&$row->parent_id===null&&hash_equals(self::tombstone($op),(string)$row->endpoint_hash);
    }
    private static function proof(object $s,object $op,int $epoch,string $key): string {
        return hash_hmac('sha256',implode('|',['node-detach-v1',$s->id,$s->native_machine_id,$s->runtime_generation,
            $op->node_id,$op->revision,$op->nonce,$op->endpoint_hash,$op->port,(int)$op->expected_unused,$epoch]),$key);
    }
    /** Under authenticated inventory scope lock. Optional bad evidence cannot stop siblings. */
    public static function reconcile(object $s,mixed $acks): array {
        if(!self::ready()||!$s->enabled||!NativeProductMachine::active($s))return [];
        $key=config('app.key');if(!is_string($key)||$key==='')return [];
        $epoch=intdiv(time(),60);$input=[];
        if(is_array($acks)&&array_is_list($acks)&&count($acks)<=64)foreach($acks as $ack){
            if(is_array($ack)&&is_int($ack['node_id']??null))$input[$ack['node_id']]=$ack;
        }
        $probes=[];
        $ops=DB::table('xse_native_node_detach')->where('scope_id',$s->id)->where('state','draining')->orderBy('node_id')->limit(64)->get();
        foreach($ops as $entry){
            $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$entry->node_id)->lockForUpdate()->first();
            $n=Server::where('type','snell')->lockForUpdate()->find($entry->node_id);
            $op=DB::table('xse_native_node_detach')->where('node_id',$entry->node_id)->lockForUpdate()->first();
            if(!$b||!$n||!$op||$op->state!=='draining'||$b->enabled||$b->product_publish||$b->product_retired_at||
                !$b->product_managed||$n->enabled||$n->show||$n->machine_id||$n->parent_id||
                (int)$op->machine_id!==(int)$s->native_machine_id||(int)$b->product_revision!==(int)$op->revision||
                (int)$n->server_port!==(int)$op->port||!hash_equals($op->endpoint_hash,$b->endpoint_hash)||
                !hash_equals($op->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)))continue;
            $ack=$input[$op->node_id]??[];
            $challenge=$ack['challenge']??null;
            $valid=($ack['drained']??null)===true&&($ack['require_drained']??null)===true&&
                ($ack['expected_unused']??false)===(bool)$op->expected_unused&&
                ($ack['revision']??null)===(int)$op->revision&&($ack['port']??null)===(int)$op->port&&
                is_string($challenge)&&(hash_equals(self::proof($s,$op,$epoch,$key),$challenge)||
                    hash_equals(self::proof($s,$op,$epoch-1,$key),$challenge));
            if($valid&&!DB::table('xse_native_reconciliation')->where('scope_id',$s->id)->where('node_id',$n->id)->where('state','pending')->exists()){
                $revision=(int)$op->revision+1;
                $op->revision=$revision;
                DB::table('xse_native_nodes')->where('node_id',$n->id)->update(['product_revision'=>$revision,'endpoint_hash'=>self::tombstone($op)]);
                DB::table('xse_native_node_detach')->where('node_id',$n->id)->update(['state'=>'detached','revision'=>$revision,
                    'finished_at'=>time(),'proof_digest'=>hash('sha256',$challenge)]);
                NativeRuntimeTelemetry::forgetNative((int)$n->id);
            }else{
                $probes[]=['node_id'=>(int)$n->id,'port'=>(int)$op->port,'revision'=>(int)$op->revision,
                    'challenge'=>self::proof($s,$op,$epoch,$key),'require_drained'=>true,'expected_unused'=>(bool)$op->expected_unused];
            }
        }
        return $probes;
    }
}
