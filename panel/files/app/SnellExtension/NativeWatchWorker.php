<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;
use Workerman\Timer;
use Workerman\Worker;

/**
 * Separate loopback-only WS worker. Legacy mode is notification-only;
 * explicitly negotiated runtime v2 accepts diagnostic status only. Never joins the
 * ordinary NodeRegistry, accepts a global server token or exposes a user
 * credential. An external TLS reverse proxy must route the exact path.
 */
final class NativeWatchWorker
{
    private array $clients=[];
    private array $timers=[];
    private array $pendingNative=[];
    private ?\Workerman\Redis\Client $redis=null;
    private const LIMIT=64;
    public function run(int $port): void {
        if(!NativeWatchState::enabled()||$port<1024||$port>65535)throw new \DomainException('Watch not enabled');
        Worker::$pidFile=storage_path('logs/xse-native-watch.pid');
        Worker::$logFile=storage_path('logs/xse-native-watch.log');
        $w=new Worker("websocket://127.0.0.1:$port");
        $w->name='xse-native-watch';$w->count=1;
        $w->onConnect=function(TcpConnection $c){
            if(count($this->timers)+count($this->clients)>=self::LIMIT){$c->close();return;}
            $id=spl_object_id($c);
            $c->maxPackageSize=8192;
            $this->timers[$id]=Timer::add(5,fn()=>$c->close(),[],false);
        };
        $w->onWebSocketConnect=function(TcpConnection $c,$req){
            $id=spl_object_id($c);
            if(!isset($this->timers[$id])){$c->close();return;}
            Timer::del($this->timers[$id]);unset($this->timers[$id]);
            try{
                if(!$req instanceof Request||$req->path()!=='/api/v2/server/snell/native/watch'||
                    !preg_match('/^node_id=([1-9][0-9]{0,17})(&runtime=2)?$/D',$req->queryString(),$m)||
                    !preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)$req->header('authorization',''),$auth))
                    throw new \DomainException('Invalid watch handshake');
                if(!NativeWatchSettings::enabled())throw new \DomainException('Watch disabled');
                $hash=hash('sha256',$auth[1]);$node=(int)$m[1];
                $state=NativeWatchState::inspect($hash,$node);
                $runtime=isset($m[2]);
                if($runtime&&!$state['runtime_allowed'])throw new \DomainException('Runtime watch unavailable');
                $c->maxPackageSize=1024;
                $this->clients[$id]=['conn'=>$c,'hash'=>$hash,'node'=>$node,'state'=>$state,'heartbeat'=>time(),'native_at'=>0.0,'runtime'=>$runtime];
                $this->send($c,'ready',$state);
            }catch(\Throwable $e){$c->close();}
        };
        $w->onWebSocketConnected=function(TcpConnection $c){
            $watch=$this->clients[spl_object_id($c)]??null;
            if($watch)NativeWatchPresence::record($watch['state'],$watch['heartbeat'],true);
        };
        $w->onMessage=function(TcpConnection $c,$data){
            $watch=$this->clients[spl_object_id($c)]??null;
            try{
                if(!$watch||!$watch['runtime']||!is_string($data)||strlen($data)>1024||
                    !NativeWatchSettings::enabled())throw new \DomainException('Unexpected watch frame');
                $frame=json_decode($data,true,16,JSON_THROW_ON_ERROR);
                if(!is_array($frame)||count($frame)!==2||($frame['event']??null)!=='node.status'||!array_key_exists('data',$frame))
                    throw new \DomainException('Unexpected watch event');
                NativeRuntimeTelemetry::watchReport($watch['hash'],$watch['node'],$watch['state'],$frame['data']);
            }catch(\Throwable $e){$c->close();}
        };
        $w->onBufferFull=fn(TcpConnection $c)=>$c->close();
        $w->onClose=function(TcpConnection $c){
            $id=spl_object_id($c);
            if(isset($this->timers[$id]))Timer::del($this->timers[$id]);
            $watch=$this->clients[$id]??null;
            unset($this->timers[$id],$this->clients[$id]);
            if(!$watch)return;
            // During reconnect the old socket can close after its replacement is ready.
            foreach($this->clients as $other)if($other['node']===$watch['node']&&
                $other['state']['scope_id']===$watch['state']['scope_id'])return;
            NativeWatchPresence::record($watch['state'],$watch['heartbeat'],false);
        };
        $w->onWorkerStart=function(){
            // Keep the worker alive while disabled so the admin can re-enable it.
            Timer::add(1,function(){
                if($this->clients&&!NativeWatchSettings::enabled()){
                    $this->pendingNative=[];
                    foreach($this->clients as $watch)$watch['conn']->close();
                }else{
                    $this->tick();
                }
                $nodes=[];
                foreach($this->clients as $watch)$nodes[$watch['node']]=true;
                NativeWatchSettings::heartbeat(count($nodes));
            });
            if(NativeWatchEvents::enabled()){
                try{$this->subscribeNativeEvents();}
                catch(\Throwable $e){/* polling remains authoritative */}
                Timer::add(0.2,fn()=>$this->tick(true));
            }
        };
        Worker::runAll();
    }
    private function send(TcpConnection $c,string $event,array $state): void {
        if($c->send(json_encode(['event'=>$event,'scope_id'=>$state['scope_id'],'node_id'=>$state['node_id']],JSON_THROW_ON_ERROR))===false)$c->close();
    }
    private function subscribeNativeEvents(): void {
        // Exact same transport and prefixed channel as native NodeWorker.
        $host=config('database.redis.default.host','127.0.0.1');
        $port=config('database.redis.default.port',6379);
        $uri=str_starts_with($host,'/')?"unix://{$host}":"redis://{$host}:{$port}";
        $this->redis=new \Workerman\Redis\Client($uri);
        $password=config('database.redis.default.password');
        if($password)$this->redis->auth($password);
        $channel=config('database.redis.options.prefix','').'node:push';
        $this->redis->subscribe([$channel],function($chan,$message){
            if(!is_string($message)||strlen($message)>1048576)return;
            $m=json_decode($message,true);
            if(!is_array($m)||!is_int($m['node_id']??null)||$m['node_id']<1||
                !is_string($m['event']??null)||!NativeWatchEvents::accepts($m['event']))return;
            // Ignore all native payloads (including UUIDs and credentials).
            // Only existing scoped watchers can enqueue one bounded wake.
            foreach($this->clients as $watch)if($watch['node']===$m['node_id']){
                $this->pendingNative[$m['node_id']]=true;break;
            }
        });
    }
    private function tick(bool $nativeOnly=false): void {
        if($nativeOnly&&!$this->pendingNative)return;
        if($nativeOnly&&!NativeWatchSettings::enabled()){$this->pendingNative=[];return;}
        $now=microtime(true);$deferred=[];
        $pending=$this->pendingNative;
        if($nativeOnly)$this->pendingNative=[];
        foreach($this->clients as $id=>$watch){
            $c=$watch['conn'];
            if($nativeOnly&&!isset($pending[$watch['node']]))continue;
            if($nativeOnly&&$now-$watch['native_at']<1){$deferred[$watch['node']]=true;continue;}
            try{
                $state=NativeWatchState::inspect($watch['hash'],$watch['node']);
                if($state['scope_id']!==$watch['state']['scope_id']||($watch['runtime']&&
                    (!$state['runtime_allowed']||$state['runtime_generation']!==$watch['state']['runtime_generation']||
                     $state['runtime_revision']!==$watch['state']['runtime_revision'])))throw new \DomainException('Scope changed');
                $changed=!hash_equals($watch['state']['fingerprint'],$state['fingerprint']);
                if($nativeOnly||$changed||time()-$watch['heartbeat']>=5){
                    $this->send($c,$nativeOnly?'native.changed':($changed?'changed':'heartbeat'),$state);
                    if(isset($this->clients[$id])){
                        $this->clients[$id]['state']=$state;
                        $this->clients[$id]['heartbeat']=time();
                        NativeWatchPresence::record($state,$this->clients[$id]['heartbeat'],true);
                        if($nativeOnly)$this->clients[$id]['native_at']=$now;
                    }
                }
            }catch(\Throwable $e){$c->close();}
        }
        if($nativeOnly)$this->pendingNative+=$deferred;
    }
}
