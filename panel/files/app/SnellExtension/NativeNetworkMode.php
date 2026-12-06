<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Explicit normal-network candidate, separate from all legacy lab modes. */
final class NativeNetworkMode
{
    public static function enabled(): bool {
        return config('app.debug')===false&&
            filter_var(config('snell-extension.native_network',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN)&&
            !NativeBillingMode::assertConfiguration();
    }
    public static function groupUsers(): bool {
        try {
            return self::enabled()&&filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)&&
                filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)&&
                filter_var(config('snell-extension.native_billing_isolation',false),FILTER_VALIDATE_BOOLEAN)&&
                filter_var(config('snell-extension.native_network_group_auth',false),FILTER_VALIDATE_BOOLEAN);
        }catch(\DomainException $e){return false;}
    }
    public static function allowListed(int $uid): bool {
        return $uid>0&&in_array((string)$uid,array_map('trim',explode(',',(string)config('snell-extension.native_billing_users',''))),true);
    }
    public static function admitUser(object $binding,int $uid): bool {
        return $uid>0&&((!empty($binding->product_network)&&self::groupUsers())||self::allowListed($uid));
    }
    // Settlement still accepts already issued scoped immutable grants when
    // the publication/group-auth flag is disabled; it never issues new grants.
    public static function historicalBinding(object $binding,int $uid): bool {
        return $uid>0&&(!empty($binding->product_network)||self::allowListed($uid));
    }
    public static function resetNeedsLock(int $uid): bool {
        if(self::allowListed($uid)||self::groupUsers())return true;
        return Schema::hasColumn('xse_native_nodes','product_network')&&
            DB::table('xse_native_billing_grants as g')->join('xse_native_nodes as b','b.node_id','=','g.node_id')
                ->where('g.user_id',$uid)->where('b.product_network',true)->exists();
    }
    public static function validHost(string $host): bool {
        $host=strtolower($host);
        if(filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)){
            $a=explode('.',$host);
            return (int)$a[0]>0&&(int)$a[0]!==127&&(int)$a[0]<224&&
                !((int)$a[0]===169&&(int)$a[1]===254);
        }
        if(!str_contains($host,'.')||str_ends_with($host,'.localhost')||preg_match('/^[0-9.]+$/D',$host))return false;
        return filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false;
    }
    public static function requested(Request $r,object $s,?array $lab): bool {
        if(!$r->has('network_contract'))return false;
        abort_unless($r->input('network_contract')===1,422,'Invalid network contract');
        abort_unless(self::enabled()&&$s->kind==='machine'&&NativeProductMachine::id($s)!==null&&$lab===null,409,'Network mode unavailable');
        return true;
    }
    public static function assertSnapshot(object $s,object $b,Server $n,bool $requested): void {
        $configured=(bool)($b->product_network??false);
        abort_unless($configured===$requested,409,'Network mode contract mismatch');
        if(!$configured)return;
        abort_unless(self::enabled()&&NativeProductMachine::active($s)&&$b->product_managed&&
            !$b->product_ingress&&self::validHost((string)$n->host)&&
            !NativeShadowTLS::publicView((int)$n->id)['enabled'],409,'Network node unavailable');
    }
}
