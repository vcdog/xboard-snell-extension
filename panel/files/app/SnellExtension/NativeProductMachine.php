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

    // The unique endpoint_hash owns a live host:port. After an authenticated
    // stop we move only that reservation to a node-specific tombstone. The
    // original host, port, node identity, grants and all ledger rows remain.
    private static function bindings()
    {
        return DB::table('v2_server as n')->leftJoin('xse_native_nodes as b','b.node_id','=','n.id')
            ->select(['n.id','n.type','n.host','n.server_port','n.machine_id','n.parent_id','n.show','n.enabled as native_enabled',
                'b.scope_id','b.product_managed','b.enabled','b.product_publish','b.product_retired_at','b.product_revision','b.endpoint_hash']);
    }

    private static function retired(object $row): bool
    {
        return $row->type==='snell'&&$row->product_managed&&(int)$row->product_retired_at>0&&
            (int)$row->product_revision>0&&!$row->enabled&&!$row->product_publish&&!$row->native_enabled&&!$row->show&&
            $row->machine_id===null&&$row->parent_id===null;
    }

    private static function tombstone(object $row): string
    {
        $identity=implode('|',[$row->scope_id,$row->id,$row->product_revision,$row->product_retired_at,
            hash('sha256',strtolower($row->host).':'.(int)$row->server_port)]);
        return 'released:'.substr(hash('sha256',$identity),0,55);
    }

    private static function reserved($query): bool
    {
        foreach($query->get() as $row){
            if(!NativeNodeDetach::released($row)&&(!self::retired($row)||!hash_equals(self::tombstone($row),(string)$row->endpoint_hash)))return true;
        }
        return false;
    }

    public static function listenerReserved(int $scope,array $ports,?int $except=null): bool
    {
        $query=self::bindings()->where('b.scope_id',$scope)->whereIn('n.server_port',$ports);
        if($except!==null)$query->where('n.id','!=',$except);
        return self::reserved($query);
    }

    public static function endpointReserved(string $host,int $port,?int $except=null): bool
    {
        $query=self::bindings()->whereRaw('LOWER(n.host) = ?',[$host])->where('n.server_port',$port);
        if($except!==null)$query->where('n.id','!=',$except);
        return self::reserved($query);
    }

    private static function proof(object $s,object $row,int $epoch,string $key): string
    {
        return hash_hmac('sha256',implode('|',['listener-stop-v1',$s->id,$s->native_machine_id,$s->runtime_generation,
            $row->id,$row->product_revision,$row->product_retired_at,$row->endpoint_hash,$epoch]),$key);
    }

    /** Only the authenticated supervisor requests probes, under the inventory
     * scope lock. Do not infer closure from age, a heartbeat or a child count.
     * Bad or stale optional evidence never revokes healthy siblings. */
    public static function reconcileListeners(object $s,mixed $stopped): array
    {
        $key=config('app.key');
        if(!is_string($key)||$key===''||$s->kind!=='machine'||!self::id($s)||!$s->enabled)return [];
        $pending=fn()=>self::bindings()->where('b.scope_id',$s->id)->where('b.product_retired_at','>',0)
            ->where('b.product_managed',true)->where('b.enabled',false)->where('b.product_publish',false)
            ->where('b.endpoint_hash','not like','released:%')->where('n.type','snell');
        $valid=fn($row)=>self::retired($row)&&hash_equals(hash('sha256',strtolower($row->host).':'.(int)$row->server_port),$row->endpoint_hash);
        $epoch=intdiv(time(),60);
        $acks=[];
        if(is_array($stopped)&&array_is_list($stopped)&&count($stopped)<=64){
            foreach($stopped as $ack){
                if(!is_array($ack)||!is_int($ack['node_id']??null)||!is_int($ack['revision']??null)||
                    !is_int($ack['port']??null)||!is_string($ack['challenge']??null)||strlen($ack['challenge'])!==64)continue;
                $acks[$ack['node_id']]=$ack;
            }
        }
        if($acks){
            foreach($pending()->whereIn('n.id',array_keys($acks))->orderBy('n.id')->lockForUpdate()->get() as $row){
                $ack=$acks[$row->id];
                if(!$valid($row)||$ack['revision']!==(int)$row->product_revision||$ack['port']!==(int)$row->server_port)continue;
                if(!hash_equals(self::proof($s,$row,$epoch,$key),$ack['challenge'])&&
                   !hash_equals(self::proof($s,$row,$epoch-1,$key),$ack['challenge']))continue;
                DB::table('xse_native_nodes')->where('scope_id',$s->id)->where('node_id',$row->id)
                    ->where('endpoint_hash',$row->endpoint_hash)->where('product_revision',$row->product_revision)
                    ->where('product_retired_at',$row->product_retired_at)->where('enabled',false)->where('product_publish',false)
                    ->update(['endpoint_hash'=>self::tombstone($row)]);
            }
        }
        // Rotate batches so occupied ports cannot starve later retirements.
        $count=$pending()->count();
        if(!$count)return [];
        $offset=(intdiv(time(),15)%(int)ceil($count/64))*64;
        $probes=[];
        foreach($pending()->orderBy('n.id')->offset($offset)->limit(64)->get() as $row){
            if($valid($row))$probes[]=['node_id'=>(int)$row->id,'port'=>(int)$row->server_port,
                'revision'=>(int)$row->product_revision,'challenge'=>self::proof($s,$row,$epoch,$key)];
        }
        return $probes;
    }

    private static function available(object $scope,int $port,?int $nodeId=null): bool
    {
        // Distinct hostnames do not make the same local listener port safe.
        if(self::listenerReserved((int)$scope->id,[$port],$nodeId)||NativeShadowTLS::portReserved((int)$scope->id,$port))return false;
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
        $blocked=NativeNodeDetach::catalog($rows->pluck('node_id')->all());
        $periods=NativeNodeTrafficPeriod::forRows($rows);
        $result=[];
        foreach($rows as $row)
            if(!isset($blocked[$row->node_id])&&!NativeProductPolicy::capped($row,$periods[(int)$row->node_id])&&self::available($scope,(int)$row->server_port,(int)$row->node_id)&&
                NativeShadowTLS::admissible($scope,(int)$row->node_id,(int)$row->server_port,$lab,$networkShadow))$result[]=(int)$row->node_id;
        return $result;
    }
}
