<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Local fixtures and authenticated Machine network transports. */
final class NativeShadowTLS
{
    public static function enabled(): bool {
        return config('app.debug')===false&&filter_var(config('snell-extension.native_shadowtls_lab',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_product_admin',false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function networkEnabled(): bool {
        return NativeNetworkMode::enabled()&&filter_var(config('snell-extension.native_shadowtls_network',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_product_admin',false),FILTER_VALIDATE_BOOLEAN);
    }
    public static function validSNI(string $sni): bool {
        return strlen($sni)<=253&&preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$sni)&&
            !filter_var($sni,FILTER_VALIDATE_IP)&&!preg_match('/^[0-9.]+$/D',$sni);
    }
    private static function networkPort(int $port): bool {
        return $port===443||($port>=1024&&$port<=65535);
    }
    // Only an authenticated Machine inventory advertises a remote backend.
    // This hint expires. Every snapshot still has to match the operator policy.
    public static function rememberBackend(int $scope,?array $policy): void {
        $key="xse:shadowtls:remote:v1:$scope";
        if($policy===null){Cache::forget($key);return;}
        // Keep the previous string representation for remote backends during rolling upgrades.
        Cache::put($key,$policy['handshake_port']===443?$policy['sni']:$policy,180);
    }
    public static function reportedBackend(int $scope): ?array {
        if(!self::networkEnabled())return null;
        try{$v=Cache::get("xse:shadowtls:remote:v1:$scope");}catch(\Throwable $e){return null;}
        if(is_string($v))$v=['handshake_port'=>443,'sni'=>$v];
        if(!is_array($v)||!is_int($v['handshake_port']??null)||!self::networkPort($v['handshake_port'])||
            !is_string($v['sni']??null)||!self::validSNI($v['sni']))return null;
        return ['handshake_port'=>$v['handshake_port'],'sni'=>$v['sni']];
    }
    public static function remoteSNI(int $scope): ?string {
        $v=self::reportedBackend($scope);
        return ($v['handshake_port']??null)===443?$v['sni']:null;
    }
    /** Pin the administrator's selection to this Machine's latest authenticated inventory. */
    public static function inheritedRemote(int $scope,string $expected): array {
        $sni=self::remoteSNI($scope);
        abort_unless($sni!==null&&$sni===$expected,409,'Refresh the Machine remote TLS capability');
        return ['enabled'=>true,'network_transport'=>true,'handshake_port'=>443,
            'target_port'=>null,'sni'=>$sni,'rotate_password'=>false];
    }
    public static function networkPolicy(Request $r,object $s,bool $network): ?array {
        if(!$r->has('network_shadowtls'))return null;
        abort_unless($network&&self::networkEnabled()&&$s->kind==='machine'&&NativeProductMachine::id($s)!==null,409,'Normal network ShadowTLS unavailable');
        $v=$r->validate(['network_shadowtls'=>'required|array:handshake_port,sni',
            'network_shadowtls.handshake_port'=>'required|integer|between:443,65535','network_shadowtls.sni'=>'required|string|max:253']);
        $port=(int)$v['network_shadowtls']['handshake_port'];$sni=$v['network_shadowtls']['sni'];
        abort_unless(self::networkPort($port)&&self::validSNI($sni),422,'Invalid TLS backend');
        return ['handshake_port'=>$port,'sni'=>$sni];
    }
    public static function configuredNetwork(int $node): ?array {
        $r=self::row($node);
        return $r&&$r->enabled&&$r->target_port===null?['handshake_port'=>(int)$r->handshake_port,'sni'=>(string)$r->sni]:null;
    }
    public static function lab(Request $r,object $s): ?array {
        if(!$r->has('shadowtls_lab'))return null;
        abort_unless(self::enabled()&&$s->kind==='machine'&&NativeProductMachine::id($s)!==null,409,'ShadowTLS lab unavailable');
        $v=$r->validate(['shadowtls_lab'=>'required|array:handshake_port,target_port',
            'shadowtls_lab.handshake_port'=>'required|integer|between:1024,65535',
            'shadowtls_lab.target_port'=>'required|integer|between:1024,65535']);
        $a=(int)$v['shadowtls_lab']['handshake_port'];$b=(int)$v['shadowtls_lab']['target_port'];
        abort_if($a===$b,422,'Distinct local fixture ports required');
        return ['handshake_port'=>$a,'target_port'=>$b];
    }
    public static function proposal(Request $r): array {
        abort_unless(self::enabled()||self::networkEnabled(),404);
        abort_if($r->hasAny(['password','outer_password','outer_key_enc','shadow_password','host','port','version','mode',
            'rate','rate_time_enable','rate_time_ranges','transfer_enable','group_ids']),422,'Only local transport metadata is editable');
        $v=$r->validate(['shadowtls_enabled'=>'required|boolean','rotate_password'=>'sometimes|boolean','network_transport'=>'sometimes|boolean',
            'handshake_port'=>'nullable|integer|between:443,65535','target_port'=>'nullable|integer|between:1024,65535',
            'sni'=>'nullable|string|max:253']);
        $enabled=(bool)$v['shadowtls_enabled'];$rotate=(bool)($v['rotate_password']??false);$network=(bool)($v['network_transport']??false);
        if(!$enabled){
            abort_if($rotate||isset($v['handshake_port'])||isset($v['target_port'])||isset($v['sni']),422,'Disabled transport requires empty fixture fields');
            return ['enabled'=>false,'handshake_port'=>null,'target_port'=>null,'sni'=>null,'rotate_password'=>false]+($network?['network_transport'=>true]:[]);
        }
        $a=(int)($v['handshake_port']??0);$b=isset($v['target_port'])?(int)$v['target_port']:null;$sni=(string)($v['sni']??'');
        abort_unless(($network?self::networkPort($a)&&$b===null:($a>=1024&&$b!==null&&$b>=1024&&$a!==$b))&&self::validSNI($sni),
            422,'Invalid ShadowTLS backend metadata');
        return ['enabled'=>true,'handshake_port'=>$a,'target_port'=>$b,'sni'=>$sni,'rotate_password'=>$rotate]+($network?['network_transport'=>true]:[]);
    }
    private static function row(int $node): ?object {
        return DB::table('xse_shadowtls_transport')->where('node_id',$node)->first();
    }
    public static function publicView(int $node): array {
        $r=self::row($node);
        return ['enabled'=>(bool)($r->enabled??false),'handshake_port'=>$r&&$r->enabled?(int)$r->handshake_port:null,
            'target_port'=>$r&&$r->enabled&&$r->target_port!==null?(int)$r->target_port:null,'sni'=>$r&&$r->enabled?$r->sni:null,
            'generation'=>(int)($r->generation??0)];
    }
    private static function liveRows(int $scope) {
        return DB::table('xse_shadowtls_transport as t')->join('xse_native_nodes as b','b.node_id','=','t.node_id')
            ->where('t.scope_id',$scope)->whereColumn('t.scope_id','b.scope_id')->where('t.enabled',true)->where('b.product_retired_at',0);
    }
    public static function portReserved(int $scope,int $port): bool {
        return NativeNodeDetach::associated(self::liveRows($scope))->where(fn($q)=>$q->where('t.handshake_port',$port)->orWhere('t.target_port',$port))->exists();
    }
    private static function portsAvailable(object $s,int $node,int $listen,int $a,int $b): bool {
        if($a<1024||$a>65535||$b<1024||$b>65535||$a===$b||$listen===$a||$listen===$b)return false;
        if(DB::table('v2_server')->where('machine_id',NativeProductMachine::id($s))->whereIn('server_port',[$a,$b])->exists())return false;
        if(NativeProductMachine::listenerReserved((int)$s->id,[$a,$b]))return false;
        // A Machine may share the exact same pair of operator-owned fixtures.
        // Different pairs, or swapping handshake and echo, are forbidden.
        return !self::liveRows((int)$s->id)->where('t.node_id','!=',$node)
            ->where(fn($q)=>$q->where('t.handshake_port','!=',$a)->orWhereNull('t.target_port')->orWhere('t.target_port','!=',$b))->exists();
    }
    private static function networkPortsAvailable(object $s,int $node,int $listen,int $a,string $sni): bool {
        if(!self::networkPort($a)||$listen===$a||!self::validSNI($sni))return false;
        if($a!==443&&DB::table('v2_server')->where('machine_id',NativeProductMachine::id($s))->where('server_port',$a)->exists())return false;
        if($a!==443&&NativeProductMachine::listenerReserved((int)$s->id,[$a]))return false;
        return !self::liveRows((int)$s->id)->where('t.node_id','!=',$node)
            ->where(fn($q)=>$q->where('t.handshake_port','!=',$a)->orWhereNotNull('t.target_port')->orWhere('t.sni','!=',$sni))->exists();
    }
    public static function assertCandidate(object $s,object $b,Server $n,array $p): void {
        $network=(bool)($b->product_network??false);
        abort_unless(($network?self::networkEnabled():self::enabled())&&$network===(bool)($p['network_transport']??false)&&
            $s->kind==='machine'&&NativeProductMachine::id($s)!==null&&
            $b->product_managed&&!$b->product_ingress&&!$b->product_retired_at,409,'Matching managed transport profile required');
        $old=self::publicView((int)$n->id);
        $same=true;foreach(['enabled','handshake_port','target_port','sni'] as $k)if($old[$k]!==$p[$k])$same=false;
        abort_if(($p['rotate_password']&&!$old['enabled'])||($same&&!$p['rotate_password']),422,'No transport change');
        if($p['enabled']){
            abort_if(($n->protocol_settings['udp_relay']??false)===true,409,'Disable UDP relay before enabling ShadowTLS');
            if($network){
                NativeMachineTLS::assertStable((int)$s->id,(int)$s->native_machine_id);
                $remote=self::remoteSNI((int)$s->id);
                abort_unless($p['handshake_port']===443?$remote===$p['sni']:$remote===null,
                    409,'Refresh the Machine inventory and match its approved TLS backend');
            }
            abort_if((int)($n->protocol_settings['version']??0)===4||!empty($n->protocol_settings['obfs']),422,'ShadowTLS cannot combine with V4 or HTTP obfs');
            abort_unless($network?($p['target_port']===null&&NativeNetworkMode::validHost((string)$n->host)&&
                self::networkPortsAvailable($s,(int)$n->id,(int)$n->server_port,$p['handshake_port'],$p['sni'])):
                ((string)$n->host==='127.0.0.1'&&$p['target_port']!==null&&self::portsAvailable($s,(int)$n->id,(int)$n->server_port,$p['handshake_port'],$p['target_port'])),
                409,'Matching endpoint and free operator TLS backend ports required');
        }
    }
    private static function apply(object $s,object $b,Server $n,array $p,int $operator): array {
        self::assertCandidate($s,$b,$n,$p);
        $old=self::publicView((int)$n->id);
        abort_if($old['generation']>=PHP_INT_MAX||(int)$b->product_revision>=PHP_INT_MAX,409,'Transport generation exhausted');
        $key=null;
        if($p['enabled']){
            $inner=Crypt::decryptString($b->derivation_key_enc);
            do{$outer=bin2hex(random_bytes(32));}while(hash_equals($inner,$outer));
            $key=Crypt::encryptString($outer);
        }
        DB::table('xse_shadowtls_transport')->updateOrInsert(['node_id'=>$n->id],[
            'scope_id'=>$s->id,'enabled'=>$p['enabled'],'generation'=>$old['generation']+1,
            'handshake_port'=>$p['handshake_port'],'target_port'=>$p['target_port'],'sni'=>$p['sni'],
            'outer_key_enc'=>$key,'operator_id'=>$operator,'updated_at'=>time()]);
        NativeRuntimeTelemetry::forgetNative((int)$n->id);
        return self::publicView((int)$n->id);
    }
    public static function editDraft(object $s,object $b,Server $n,array $p,int $operator): array {
        abort_unless(!$b->enabled&&!$b->billing_enabled&&!$b->product_activated_at&&!NativeStrictEvidence::nodeLocked((int)$n->id)&&
            !DB::table('xse_native_billing_grants')->where('node_id',$n->id)->exists()&&
            !DB::table('xse_native_receipts')->where('node_id',$n->id)->exists()&&(int)$n->u===0&&(int)$n->d===0,
            409,'Used transport requires Machine maintenance');
        abort_unless(NativeProductMachine::active($s),409,'Machine not admitting');
        $view=self::apply($s,$b,$n,$p,$operator);
        DB::table('xse_native_nodes')->where('node_id',$n->id)->update(['product_revision'=>(int)$b->product_revision+1]);
        return ['node_id'=>(int)$n->id,'revision'=>(int)$b->product_revision+1,'shadowtls'=>$view,'state'=>'draft'];
    }

    /**
     * Apply a source transport profile while creating a fresh managed draft.
     *
     * This intentionally does not call editDraft(): creation already starts at
     * revision 1, and copying must not manufacture a second revision merely to
     * install transport metadata.  apply() generates a new outer credential
     * from the target binding's derivation secret; no source credential is
     * accepted or copied.
     */
    public static function copyDraft(object $s,object $b,Server $n,array $p,int $operator): array {
        abort_unless(($p['enabled']??false)===true,422,'Copied transport must remain enabled');
        abort_unless($s->kind==='machine'&&NativeProductMachine::active($s),
            409,'Target Machine transport scope unavailable');
        abort_unless((int)$b->scope_id===(int)$s->id&&(int)$b->node_id===(int)$n->id&&$b->product_managed&&!$b->product_ingress&&
            !$b->enabled&&!$b->billing_enabled&&!$b->product_activated_at&&!$b->product_retired_at&&
            (int)$b->product_revision===1&&!NativeStrictEvidence::nodeLocked((int)$n->id)&&
            !DB::table('xse_native_billing_grants')->where('node_id',$n->id)->exists()&&
            !DB::table('xse_native_receipts')->where('node_id',$n->id)->exists()&&
            (int)$n->u===0&&(int)$n->d===0&&
            !$n->show&&!$n->enabled&&!$n->machine_id&&!$n->parent_id&&
            ($n->protocol_settings['backend']??'')==='native_preview'&&
            hash_equals($b->endpoint_hash,hash('sha256',strtolower($n->host).':'.(int)$n->server_port)),
            409,'Copied target draft changed');
        $view=self::apply($s,$b,$n,$p,$operator);
        abort_unless((int)$view['generation']===1,409,'Copied transport generation changed');
        return ['node_id'=>(int)$n->id,'revision'=>1,'shadowtls'=>$view,'state'=>'draft'];
    }
    public static function finish(object $s,object $op): array {
        [$b,$n]=NativeUsedPolicy::locked($s,(int)$op->source_node_id,(int)$op->source_revision);
        $before=json_decode($op->policy_before,true,512,JSON_THROW_ON_ERROR);
        $after=json_decode($op->policy_after,true,512,JSON_THROW_ON_ERROR);
        abort_unless(self::publicView((int)$n->id)===$before,409,'Transport changed since approval');
        $machine=DB::table('v2_server_machine')->where('id',NativeProductMachine::id($s))->first();
        abort_unless($machine&&$machine->is_active,409,'Native Machine disabled');
        abort_if((int)$b->policy_generation>=PHP_INT_MAX,409,'Grant generation exhausted');
        NativeUsedPolicy::candidate($b,$n,NativeUsedPolicy::current($n));
        $view=self::apply($s,$b,$n,$after,(int)$op->operator_id);
        // Fence old grants after the authenticated complete drain and
        // lifetime audit; rate, counters, receipts and PSK remain unchanged.
        $changes=['product_revision'=>(int)$b->product_revision+1,'policy_generation'=>(int)$b->policy_generation+1];
        // A network transport change invalidates the operator's previous publication
        // decision; fresh readiness alone must never publish a different wrapper.
        if($b->product_network)$changes['product_publish']=false;
        DB::table('xse_native_nodes')->where('node_id',$n->id)->update($changes);
        DB::table('xse_native_scopes')->where('id',$s->id)->update(['machine_admission_enabled'=>(bool)$op->resume_admission]);
        DB::table('xse_native_maintenance')->where('id',$op->id)->update(['state'=>'completed','finished_at'=>time()]);
        return ['id'=>(int)$op->id,'state'=>'completed','node_id'=>(int)$n->id,'revision'=>(int)$b->product_revision+1,
            'policy_generation'=>(int)$b->policy_generation+1,'shadowtls'=>$view];
    }
    public static function admissible(object $s,int $node,int $port,?array $lab,?array $network=null): bool {
        if(($lab!==null&&in_array($port,array_values($lab),true))||($network!==null&&$port===$network['handshake_port']))return false;
        $r=self::row($node);
        if(!$r||!$r->enabled)return true;
        if($r->target_port===null)return self::networkEnabled()&&$network!==null&&$lab===null&&(int)$r->scope_id===(int)$s->id&&
            (int)$r->handshake_port===$network['handshake_port']&&(string)$r->sni===$network['sni']&&
            self::networkPortsAvailable($s,$node,$port,$network['handshake_port'],$network['sni']);
        return self::enabled()&&$lab!==null&&(int)$r->scope_id===(int)$s->id&&
            (int)$r->handshake_port===$lab['handshake_port']&&(int)$r->target_port===$lab['target_port']&&
            self::portsAvailable($s,$node,$port,$lab['handshake_port'],$lab['target_port']);
    }
    public static function assertActivation(object $s,object $b,Server $n,bool $requireReport=true): void {
        $r=self::row((int)$n->id);
        if(!$r||!$r->enabled)return;
        $network=(bool)($b->product_network??false);
        $lab=$network?null:['handshake_port'=>(int)$r->handshake_port,'target_port'=>(int)$r->target_port];
        $policy=$network?self::configuredNetwork((int)$n->id):null;
        if($network&&$requireReport)abort_unless($policy!==null&&$policy===self::reportedBackend((int)$s->id),
            409,'Refresh the Machine inventory and match the TLS backend before activation');
        abort_unless(($network?($policy!==null&&NativeNetworkMode::validHost((string)$n->host)):($r->target_port!==null&&(string)$n->host==='127.0.0.1'))&&
            $b->product_managed&&!$b->product_ingress&&self::admissible($s,(int)$n->id,(int)$n->server_port,$lab,$policy),
            409,'Configured ShadowTLS transport unavailable');
    }
    public static function offer(object $s,object $b,Server $n,?array $lab,bool $billing,bool $strict,?array $network=null): ?array {
        abort_unless(self::admissible($s,(int)$n->id,(int)$n->server_port,$lab,$network),409,'Matching ShadowTLS capability or port approval required');
        $r=self::row((int)$n->id);
        if(!$r||!$r->enabled)return null;
        $isNetwork=$r->target_port===null;
        abort_unless($billing&&!$strict&&$b->product_managed&&!$b->product_ingress&&
            $isNetwork===(bool)($b->product_network??false)&&($isNetwork?NativeNetworkMode::validHost((string)$n->host):(string)$n->host==='127.0.0.1')&&
            $s->kind==='machine'&&NativeProductMachine::active($s),409,'Compatible ShadowTLS accounting required');
        try{$key=Crypt::decryptString($r->outer_key_enc);}catch(\Throwable $e){abort(409,'Transport credential unavailable');}
        abort_unless(preg_match('/^[a-f0-9]{64}$/D',$key),409,'Invalid transport credential');
        return ['password'=>$key,'handshake_port'=>(int)$r->handshake_port]+($isNetwork?['network'=>true,'sni'=>(string)$r->sni]:['target_port'=>(int)$r->target_port]);
    }
}
