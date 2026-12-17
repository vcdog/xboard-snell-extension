<?php
declare(strict_types=1);

namespace Illuminate\Support\Facades {
    final class DB {
        public static array $values=['server_ws_enable'=>'1','server_ws_url'=>'wss://native.invalid/ws/'];
        public static bool $broken=false;
        public static function table(string $table): self { if ($table!=='v2_settings'||self::$broken) throw new \RuntimeException(); return new self; }
        public function where(string $field,string $key): self { if ($field!=='name'||$key!=='xse_snell_subscription_labels') throw new \RuntimeException(); return $this; }
        public function value(string $field) { return self::$values['xse_snell_subscription_labels']??null; }
    }
    final class Auth {
        public static bool $admin=true;
        public static function guard($name): self {return new self;}
        public function user(): object {return (object)['is_admin'=>self::$admin];}
    }
}
namespace Illuminate\Http {
    final class Request {
        public function __construct(private ?array $data) {}
        public function isMethod($method): bool {return $this->data!==null;}
        public function input($key) {return $this->data[$key]??null;}
        public function all(): array {return $this->data??[];}
    }
}
namespace App\SnellExtension {
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\{Auth,DB};
    final class NativeProductController {public static function gate(): void {}}
    function abort_unless($ok,$status) {if(!$ok)throw new \RuntimeException('rejected',$status);}
    function abort_if($ok,$status) {abort_unless(!$ok,$status);}
    function admin_setting(array $v) {DB::$values=array_replace(DB::$values,$v);}
    function response() {return new class { private array $data; public function json($d) {$this->data=$d;return $this;} public function header($name,$value) {return $this->data;}};}
    require __DIR__.'/../files/app/SnellExtension/NativeSubscriptionLabels.php';
    function check($ok) {if(!$ok)throw new \RuntimeException('subscription labels check failed');}
    function request(?array $body=null,int $expected=200) {
        try {$result=(new NativeSubscriptionLabels())->settings(new Request($body));}
        catch(\RuntimeException $e){check($e->getCode()===$expected);return null;}
        check($expected===200);return $result;
    }
    $native=DB::$values;
    $snell=['id'=>27,'type'=>'snell','name'=>'Snell 27 - 奥地利①','protocol_settings'=>['backend'=>'native_network','version'=>6,'shadow_tls'=>true]];
    $other=['type'=>'vless','name'=>'unrelated'];
    $rows=[$snell,$other];
    // Missing setting defaults on; explicit off remains honored.
    check(request()['enabled']===true && NativeSubscriptionLabels::mark($rows)[0]['protocol_settings']['subscription_labels']===true);
    Auth::$admin=false; request(null,403); request(['enabled'=>true],403); Auth::$admin=true;
    request(['enabled'=>'1'],422); request(['enabled'=>true,'extra'=>1],422); check(DB::$values===$native);
    check(request(['enabled'=>true])['enabled']===true && request()['enabled']===true);
    check(DB::$values===$native+['xse_snell_subscription_labels'=>'1']);
    [$entry,$untouched]=NativeSubscriptionLabels::mark($rows);
    check($untouched===$other && NativeSubscriptionLabels::name($other,'plain')===null);
    check(NativeSubscriptionLabels::name($snell,'plain')===null);
    check(NativeSubscriptionLabels::name($entry,$entry['name'])==='奥地利①⁶ˢ');
    foreach([[4,'','⁴'],[4,'http','⁴ᴴ'],[5,'http','⁵ᴴ'],[5,'stls','⁵ˢ'],[6,'','⁶'],[6,'stls','⁶ˢ']] as [$version,$type,$label]){
        $p=&$entry['protocol_settings']; $p['version']=$version; $p['obfs']=$type==='http'?'http':''; $p['shadow_tls']=$type==='stls';
        $name=NativeSubscriptionLabels::name($entry,'🇦🇹 奥地利⑫');
        check($name==='奥地利⑫'.$label && NativeSubscriptionLabels::name($entry,$name)===$name);
        check(NativeSubscriptionLabels::name($entry,'奥地利⑫ ᵛ⁵·ʰᵗᵗᵖ')===$name);
        check(NativeSubscriptionLabels::name($entry,'奥地利⑫ ᵛ⁶·ˢᵗˡˢ³⁵ˢ')===$name);
    }
    check(request(['enabled'=>false])['enabled']===false && NativeSubscriptionLabels::mark($rows)===$rows);
    check(DB::$values===$native+['xse_snell_subscription_labels'=>'0']&&!request()['enabled']);
    DB::$broken=true; request(null,503); check(NativeSubscriptionLabels::mark($rows)===$rows);
    echo "PASS subscription label isolation, validation, flags, compact labels, idempotence and fallback\n";
}
