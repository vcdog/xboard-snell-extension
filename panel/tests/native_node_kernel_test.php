<?php
declare(strict_types=1);

namespace App\Models {
    final class Server {
        public int $id=11, $machine_id=7;
        public string $type='vless';
        public bool $enabled=true;
        public array $protocol_settings=['tls'=>2];
    }
}
namespace Illuminate\Support\Facades {
    final class Cache {
        public static array $rows=[];
        public static function put(string $key, array $data, int $ttl): void {
            if ($ttl !== 180) throw new \RuntimeException('expiry');
            self::$rows[$key]=$data;
        }
    }
}
namespace App\SnellExtension {
    use App\Models\Server;
    use Illuminate\Support\Facades\Cache;
    function admin_setting(string $key, int $default): int {return $default;}
    function abort_unless($ok, int $code): void {if (!$ok) throw new \RuntimeException('invalid policy', $code);}
    require_once __DIR__.'/../files/app/SnellExtension/NativeNodeKernel.php';
    function checkKernel(bool $ok, string $label): void {if (!$ok) throw new \RuntimeException($label);}
    $describe=new \ReflectionMethod(NativeNodeKernel::class,'describe');
    $node=new Server();
    $view=fn($policy=[], $active=true) => $describe->invoke(null,$node,$policy,Cache::$rows['xse:native-kernels:v1:7']??null,$active);
    $initial=$view();
    checkKernel($initial['mode']==='auto' && $initial['state']==='unknown' && $initial['kernel']===null,'no inferred kernel');
    $report=['node_id'=>11,'revision'=>$initial['revision'],'mode'=>'auto','state'=>'running','kernel'=>'xray'];
    NativeNodeKernel::observe(8,[$report]);
    checkKernel($view()['state']==='unknown','another machine cannot report for this node');
    NativeNodeKernel::observe(7,[$report]);
    checkKernel($view()['kernel']==='xray' && $view()['state']==='running','observed kernel');
    checkKernel($view([],false)['kernel']===null,'disabled machine');
    $forced=['xse_node_kernel_11'=>'singbox:abc'];
    checkKernel($view($forced)['state']==='pending' && $view($forced)['kernel']===null,'ignore stale status');
    $node->protocol_settings['encryption']=['enabled'=>true];
    checkKernel($view()['allowed']===['auto','xray'] && $view()['state']==='pending','VLESS Encryption');
    unset($node->protocol_settings['encryption']);
    $node->protocol_settings['network']='splithttp';
    checkKernel($view()['allowed']===['auto','xray'],'SplitHTTP');
    $node->protocol_settings=[]; $node->type='tuic';
    checkKernel($view()['allowed']===['auto','singbox'],'TUIC');
    $node->type='hysteria'; $node->protocol_settings=['version'=>2];
    checkKernel(in_array('xray',$view()['allowed'],true),'HY2 explicit override');
    $node->type='vless'; $node->protocol_settings=['tls'=>2];
    foreach ([['kernel'=>'invalid'],['node_id'=>-1],['state'=>'failed'],['mode'=>'singbox'],['revision'=>[]]] as $bad) {
        NativeNodeKernel::observe(7,[$bad+$report]);
        checkKernel($view()['state']==='unknown','reject invalid runtime');
    }
    NativeNodeKernel::observe(7,[['state'=>'failed','kernel'=>'']+$report]);
    checkKernel($view()['state']==='failed' && $view()['kernel']===null,'failed has no kernel');
    NativeNodeKernel::observe(7,null);
    checkKernel($view()['state']==='unknown','old client clears previous snapshot');
    echo "PASS kernel policy, expiry, machine isolation, revisions and safe telemetry\n";
}
