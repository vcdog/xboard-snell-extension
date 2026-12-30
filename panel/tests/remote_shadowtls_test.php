<?php
declare(strict_types=1);
namespace Illuminate\Support\Facades {
    final class Cache {
        public static array $values=[];
        public static function put($key,$value,$ttl) {
            if($ttl!==180)throw new \LogicException('Unbounded Machine capability');
            self::$values[$key]=$value;
        }
        public static function get($key){return self::$values[$key]??null;}
        public static function forget($key){unset(self::$values[$key]);}
    }
}
namespace Illuminate\Http {
    final class Request {
        public function __construct(private array $input){}
        public function has($key){return isset($this->input[$key]);}
        public function hasAny($keys){return (bool)array_intersect($keys,array_keys($this->input));}
        public function validate($rules){return $this->input;}
    }
}
namespace App\SnellExtension {
    final class NativeNetworkMode {public static function enabled(){return true;}}
    final class NativeProductMachine {public static function id($s){return 15;}}
}
namespace {
    use App\SnellExtension\NativeShadowTLS as TLS;
    use Illuminate\Http\Request;
    function config($key,$default=null){return !in_array($key,['app.debug','snell-extension.native_shadowtls_lab'],true);}
    function abort_unless($ok,$code,$why=''){if(!$ok)throw new RuntimeException($why,$code);}
    function abort_if($bad,$code,$why=''){abort_unless(!$bad,$code,$why);}
    function check($ok){if(!$ok)throw new LogicException('Unexpected transport policy');}
    function rejects($callback){
        try{$callback();}catch(RuntimeException $e){check($e->getCode()===422);return;}
        throw new LogicException('Unexpectedly accepted an invalid backend');
    }
    require __DIR__.'/../files/app/SnellExtension/NativeShadowTLS.php';
    $s=(object)['kind'=>'machine','id'=>4];
    $policy=['handshake_port'=>443,'sni'=>'tls.example.com'];
    $request=fn($p)=>TLS::networkPolicy(new Request(['network_shadowtls'=>$p]),$s,true);
    $proposal=fn($p)=>TLS::proposal(new Request($p+['network_transport'=>true,'shadowtls_enabled'=>true]));
    check($request($policy)===$policy&&$proposal($policy)['handshake_port']===443);
    check($proposal(['handshake_port'=>8443]+$policy)['handshake_port']===8443);
    foreach([['handshake_port'=>444],['handshake_port'=>1023],['sni'=>'127.0.0.1'],['sni'=>'bad host']] as $bad){
        rejects(fn()=>$request($bad+$policy));
        rejects(fn()=>$proposal($bad+$policy));
    }
    rejects(fn()=>$proposal(['network_transport'=>false,'target_port'=>8443]+$policy));
    rejects(fn()=>$proposal(['target_port'=>8443]+$policy));
    TLS::rememberBackend(4,$policy);
    check(TLS::remoteSNI(4)===$policy['sni']&&TLS::remoteSNI(5)===null);
    check(TLS::inheritedRemote(4,$policy['sni'])['handshake_port']===443);
    $conflict=function($id,$sni){
        try{TLS::inheritedRemote($id,$sni);}catch(RuntimeException $e){check($e->getCode()===409);return;}
        throw new LogicException('Stale or mismatched Machine accepted');
    };
    $conflict(5,$policy['sni']);
    $conflict(4,'other.example.com');
    TLS::rememberBackend(4,null);
    $conflict(4,$policy['sni']);
    check(TLS::remoteSNI(4)===null);
    $local=['handshake_port'=>8443,'sni'=>'local.example.com'];
    TLS::rememberBackend(4,$local);
    check(TLS::reportedBackend(4)===$local&&TLS::remoteSNI(4)===null);
    $conflict(4,$local['sni']);
    TLS::rememberBackend(4,null);
    check(TLS::reportedBackend(4)===null);
    echo "PASS authenticated Machine remote policy, local compatibility and scope isolation\n";
}
