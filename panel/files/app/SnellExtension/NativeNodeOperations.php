<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Support\Facades\DB;

/** Caller holds Scope, binding and Server locks, with revision checked. */
final class NativeNodeOperations
{
    public static function resetTrafficLocked(object $scope,object $binding,Server $node,array $request,int $operator): array
    {
        $prior=DB::table('xse_native_usage_resets')->where('node_id',$node->id)->orderByDesc('sequence')->lockForUpdate()->first();
        $sequence=(int)($prior->sequence??0);
        abort_unless($sequence===(int)$request['expected_sequence'],409,'Statistics reset sequence changed');
        $view=NativeNodeTrafficPeriod::view($node);
        $u=filter_var((string)$node->u,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $d=filter_var((string)$node->d,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        abort_unless($view['traffic_period_valid']&&$u!==false&&$d!==false&&$sequence<PHP_INT_MAX,409,'Invalid native traffic baseline');
        if($prior)abort_unless((int)$prior->scope_id===(int)$scope->id&&$u>=(int)$prior->baseline_upload&&$d>=(int)$prior->baseline_download,409,'Native counter regressed');
        $now=time();$sequence++;
        DB::table('xse_native_usage_resets')->insert(['scope_id'=>$scope->id,'node_id'=>$node->id,'sequence'=>$sequence,
            'baseline_upload'=>$u,'baseline_download'=>$d,'operator_id'=>$operator,'recorded_at'=>$now]);
        $settings=$node->protocol_settings;$settings['xse_traffic_reset_sequence']=$sequence;
        $node->protocol_settings=$settings;$node->saveQuietly();
        NativeRuntimeTelemetry::forgetNative((int)$node->id);
        return ['node_id'=>(int)$node->id,'scope_id'=>(int)$scope->id,'revision'=>(int)$binding->product_revision,
            'usage_reset_sequence'=>$sequence,'usage_reset_at'=>$now,'usage_baseline_upload'=>(string)$u,'usage_baseline_download'=>(string)$d,
            'display_only'=>false,'traffic_period_reset'=>true]+NativeNodeTrafficPeriod::view($node);
    }

    /** Logical deletion keeps late grants settleable and receipts replayable. */
    public static function deleteLocked(object $scope,object $binding,Server $node): array
    {
        abort_if((int)$binding->product_revision>=PHP_INT_MAX,409,'Node revision exhausted');
        $revision=(int)$binding->product_revision+1;$now=time();
        DB::table('xse_native_nodes')->where('node_id',$node->id)->update([
            'enabled'=>false,'product_retired_at'=>$now,'product_revision'=>$revision]+NativeProductIngress::clearPublication());
        NativeRuntimeTelemetry::forgetNative((int)$node->id);
        return ['node_id'=>(int)$node->id,'scope_id'=>(int)$scope->id,'revision'=>$revision,
            'state'=>'retired','deleted'=>true,'deleted_at'=>$now,'published'=>false];
    }
}
