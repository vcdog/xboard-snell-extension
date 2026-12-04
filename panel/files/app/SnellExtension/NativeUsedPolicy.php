<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Used policy edits require the existing complete Machine drain/audit. */
final class NativeUsedPolicy
{
    public static function validate(Request $r): array {
        $v=$r->validate(['rate'=>'required|numeric|min:0.01|max:100','rate_time_enable'=>'required|boolean',
            'rate_time_ranges'=>'present|array|max:48','transfer_enable'=>'required|integer|min:0|max:9223372036854775807']);
        abort_if($r->hasAny(['code','tags','group_ids','host','port','version','mode']),422,'Only billing fields may be changed');
        $p=NativeProductPolicy::validate($r);
        try{$units=NativeBilling::rateUnits((string)$v['rate']);}
        catch(\DomainException $e){abort(422,'Invalid fixed rate precision');}
        return ['rate'=>sprintf('%d.%02d',intdiv($units,100),$units%100),
            'rate_time_enable'=>(bool)$p['rate_time_enable'],'rate_time_ranges'=>$p['rate_time_ranges'],
            'transfer_enable'=>(string)$v['transfer_enable']];
    }
    public static function current(Server $n): array {
        $ranges=[];
        foreach($n->rate_time_ranges??[] as $r){
            $units=NativeBilling::rateUnits((string)$r['rate']);
            $ranges[]=['start'=>$r['start'],'end'=>$r['end'],'rate'=>sprintf('%d.%02d',intdiv($units,100),$units%100)];
        }
        $units=NativeBilling::rateUnits((string)$n->rate);
        return ['rate'=>sprintf('%d.%02d',intdiv($units,100),$units%100),'rate_time_enable'=>(bool)$n->rate_time_enable,
            'rate_time_ranges'=>$ranges,'transfer_enable'=>(string)($n->transfer_enable??0)];
    }
    public static function locked(object $s,int $id,int $rev): array {
        $b=DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$id)->lockForUpdate()->first();
        $n=Server::where('type','snell')->lockForUpdate()->find($id);
        abort_unless($b&&$n&&$b->product_managed&&$b->product_activated_at&&$b->billing_enabled&&
            !$b->product_retired_at&&!$b->product_ingress&&(int)$b->product_revision===$rev&&
            !$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&($n->protocol_settings['backend']??'')==='native_preview'&&
            hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port))&&
            !NativeStrictEvidence::nodeLocked($id),409,'Used policy source unavailable or stale');
        return [$b,$n];
    }
    public static function candidate(object $b,Server $n,array $p): Server {
        $next=clone $n;
        $next->rate=$p['rate'];$next->rate_time_enable=$p['rate_time_enable'];
        $next->rate_time_ranges=$p['rate_time_ranges'];$next->transfer_enable=$p['transfer_enable'];
        try{
            $old=NativeCompatibleRate::policy($n);
            $new=NativeCompatibleRate::policy($next);
            abort_if($old['filters']||$new['filters'],409,'Used filtered node requires separately reviewed policy');
            NativeBilling::validateUsedPolicy($b,$next,$p['rate_time_ranges']);
        }catch(\DomainException $e){abort(409,'Billing policy or native statistics precision unavailable');}
        return $next;
    }
    public static function finish(object $s,object $op): array {
        [$b,$n]=self::locked($s,(int)$op->source_node_id,(int)$op->source_revision);
        $before=json_decode($op->policy_before,true,512,JSON_THROW_ON_ERROR);
        $after=json_decode($op->policy_after,true,512,JSON_THROW_ON_ERROR);
        abort_unless(self::current($n)===$before,409,'Source policy changed since approval');
        $next=self::candidate($b,$n,$after);
        abort_if((int)$b->policy_generation>=PHP_INT_MAX||(int)$b->product_revision>=PHP_INT_MAX,409,'Policy generation exhausted');
        $machine=DB::table('v2_server_machine')->where('id',NativeProductMachine::id($s))->first();
        abort_unless($machine&&$machine->is_active,409,'Native Machine disabled');
        $next->saveQuietly();
        DB::table('xse_native_nodes')->where('node_id',$n->id)->update([
            'policy_generation'=>(int)$b->policy_generation+1,'product_revision'=>(int)$b->product_revision+1]);
        NativeRuntimeTelemetry::forgetNative((int)$n->id);
        DB::table('xse_native_scopes')->where('id',$s->id)->update(['machine_admission_enabled'=>(bool)$op->resume_admission]);
        DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'completed','finished_at'=>time()]);
        return ['id'=>(int)$op->id,'state'=>'completed','node_id'=>(int)$n->id,
            'revision'=>(int)$b->product_revision+1,'policy_generation'=>(int)$b->policy_generation+1,
            'limit_reached'=>NativeProductPolicy::capped($next)];
    }
}
