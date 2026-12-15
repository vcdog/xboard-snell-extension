<?php
declare(strict_types=1);

namespace Illuminate\Support\Facades {
    final class DB {
        public static array $values=['server_ws_enable'=>'1','server_ws_url'=>'wss://native.invalid/ws/'];
        public static bool $broken=false;
        public static function table(string $table): self {
            if ($table!=='v2_settings'||self::$broken) throw new \RuntimeException();
            return new self;
        }
        public function where(string $field,string $key): self {
            if ($field!=='name'||$key!=='xse_snell_watch_enabled') throw new \RuntimeException();
            return $this;
        }
        public function value(string $field) { return self::$values['xse_snell_watch_enabled']??null; }
    }
    final class Cache {
        public static ?array $sample=null;
        public static function put($key,$sample,$ttl): void {self::$sample=$sample;}
        public static function get($key) {return self::$sample;}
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
        public function all(): array {return $this->data;}
    }
}
namespace App\SnellExtension {
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\{Auth,Cache,DB};
    final class NativeWatchState {
        public static bool $available=true;
        public static function enabled(): bool {return self::$available;}
    }
    final class NativeProductController {public static function gate(): void {}}
    function abort_unless($ok,$status) {if(!$ok)throw new \RuntimeException('rejected',$status);}
    function abort_if($ok,$status) {abort_unless(!$ok,$status);}
    function admin_setting(array $v) {DB::$values=array_replace(DB::$values,$v);}
    function response() {return new class {
        private array $data;
        public function json($d) {$this->data=$d;return $this;}
        public function header($name,$value) {return $this->data;}
    };}
    require __DIR__.'/../files/app/SnellExtension/NativeWatchSettings.php';
    function check($ok) {if(!$ok)throw new \RuntimeException('Watch settings check failed');}
    function request(?array $body=null,int $expected=200) {
        try {$result=(new NativeWatchSettings())->settings(new Request($body));}
        catch(\RuntimeException $e){check($e->getCode()===$expected);return null;}
        check($expected===200);return $result;
    }
    $native=DB::$values;
    check(request()['enabled']&&!NativeWatchSettings::advertise());
    request(['enabled'=>true],409);
    NativeWatchSettings::heartbeat(2);
    check(request()['connected_nodes']===2&&NativeWatchSettings::advertise());
    Auth::$admin=false;request(['enabled'=>false],403);Auth::$admin=true;
    request(['enabled'=>'0'],422);request(['enabled'=>false,'server_ws_enable'=>false],422);
    check(NativeWatchSettings::advertise());
    request(['enabled'=>false]);check(!request()['enabled']&&!NativeWatchSettings::advertise());
    request(['enabled'=>true]);check(NativeWatchSettings::advertise());
    check(DB::$values===$native+['xse_snell_watch_enabled'=>'1']);
    Cache::$sample['at']-=16;check(!NativeWatchSettings::advertise());
    DB::$broken=true;check(!NativeWatchSettings::enabled());request(null,503);
    DB::$broken=false;NativeWatchState::$available=false;
    request(['enabled'=>true],409);check(!request()['available']&&!NativeWatchSettings::enabled());
    echo "PASS Watch admin isolation, persistence, worker expiry and fallback\n";
}
