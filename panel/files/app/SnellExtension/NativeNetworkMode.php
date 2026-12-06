<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;

/** Explicit normal-network candidate, separate from all legacy lab modes. */
final class NativeNetworkMode
{
    public static function enabled(): bool {
        return config('app.debug')===false&&
            filter_var(config('snell-extension.native_network',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_machine_integration',false),FILTER_VALIDATE_BOOLEAN)&&
            !NativeBillingMode::assertConfiguration();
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
