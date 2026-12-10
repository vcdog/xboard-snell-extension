<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * Bind a managed Snell scope to an existing native Xboard Machine identity.
 * Keep runtime credentials and ordinary dispatcher registration separate.
 * All callers hold the scope row lock before admission checks.
 */
final class NativeProductMachine
{
    public const MAX_NODES = 16;
    public static function id(object $scope): ?int
    {
        return isset($scope->native_machine_id)?(int)$scope->native_machine_id:null;
    }

    public static function active(object $scope): bool
    {
        return $scope->kind==='machine'&&self::id($scope)!==null&&
            (bool)($scope->machine_admission_enabled??true)&&
            DB::table('v2_server_machine')->where('id',self::id($scope))->where('is_active',true)->exists();
    }

    private static function available(object $scope,int $port,?int $nodeId=null): bool
    {
        // Distinct hostnames do not make the same local listener port safe.
        // Keep retired endpoints reserved until an explicit migration exists.
        $siblings=DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
            ->where('b.scope_id',$scope->id)->where('n.server_port',$port);
        if($nodeId!==null)$siblings->where('b.node_id','!=',$nodeId);
        if($siblings->exists()||NativeShadowTLS::portReserved((int)$scope->id,$port))return false;
        // Existing ordinary nodes take precedence; do not edit or stop them.
        return !DB::table('v2_server')->where('machine_id',self::id($scope))->where('server_port',$port)->exists();
    }

    public static function assertPort(object $scope,int $port,?int $nodeId=null): void
    {
        abort_unless(self::active($scope),409,'Native Machine unavailable');
        abort_unless(self::available($scope,$port,$nodeId),409,'Machine listener port already reserved');
    }

    public static function inventory(object $scope,array $ids,?array $lab=null,bool $network=false,?array $networkShadow=null): array
    {
        abort_unless(count($ids)<=self::MAX_NODES,409,'Native Machine inventory exceeds node capacity');
        if(!self::active($scope)||($network&&!NativeNetworkMode::enabled()))return [];
        $rows=DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
            ->where('b.scope_id',$scope->id)->whereIn('b.node_id',$ids)->where('b.product_managed',true)
            ->where('b.product_retired_at',0)->where('b.product_network',$network)->where('n.type','snell')->where('n.show',false)
            ->where('n.enabled',false)->whereNull('n.machine_id')->whereNull('n.parent_id')
            ->orderBy('b.node_id')->get(['b.node_id','n.server_port','n.u','n.d','n.transfer_enable','n.protocol_settings']);
        $periods=NativeNodeTrafficPeriod::forRows($rows);
        $result=[];
        foreach($rows as $row)
            if(!NativeProductPolicy::capped($row,$periods[(int)$row->node_id])&&self::available($scope,(int)$row->server_port,(int)$row->node_id)&&
                NativeShadowTLS::admissible($scope,(int)$row->node_id,(int)$row->server_port,$lab,$networkShadow))$result[]=(int)$row->node_id;
        return $result;
    }
}
