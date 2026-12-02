<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;
use Workerman\Timer;
use Workerman\Worker;

/**
 * Separate loopback-only, notification-only WS worker. Never joins the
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
                    !preg_match('/^node_id=([1-9][0-9]{0,17})$/D',$req->queryString(),$m)||
                    !preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)$req->header('authorization',''),$auth))
                    throw new \DomainException('Invalid watch handshake');
                $hash=hash('sha256',$auth[1]);$node=(int)$m[1];
                $state=NativeWatchState::inspect($hash,$node);
                $c->maxPackageSize=1024;
                $this->clients[$id]=['conn'=>$c,'hash'=>$hash,'node'=>$node,'state'=>$state,'heartbeat'=>time(),'native_at'=>0.0];
                $this->send($c,'ready',$state);
            }catch(\Throwable $e){$c->close();}
        };
        $w->onMessage=fn(TcpConnection $c,$data)=>$c->close(); // no client commands
        $w->onBufferFull=fn(TcpConnection $c)=>$c->close();
        $w->onClose=function(TcpConnection $c){
            $id=spl_object_id($c);
            if(isset($this->timers[$id]))Timer::del($this->timers[$id]);
            unset($this->timers[$id],$this->clients[$id]);
        };
        $w->onWorkerStart=function(){
            Timer::add(1,fn()=>$this->tick());
            if(NativeWatchEvents::enabled()){
                try{$this->subscribeNativeEvents();}
                catch(\Throwable $e){/* polling remains authoritative */}
                Timer::add(0.2,fn()=>$this->tick(true));
            }
        };
        Worker::runAll();
    }
    private function send(TcpConnection $c,string $event,array $state): void {
        $c->send(json_encode(['event'=>$event,'scope_id'=>$state['scope_id'],'node_id'=>$state['node_id']],JSON_THROW_ON_ERROR));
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
        $now=microtime(true);$deferred=[];
        $pending=$this->pendingNative;
        if($nativeOnly)$this->pendingNative=[];
        foreach($this->clients as $id=>$watch){
            $c=$watch['conn'];
            if($nativeOnly&&!isset($pending[$watch['node']]))continue;
            if($nativeOnly&&$now-$watch['native_at']<1){$deferred[$watch['node']]=true;continue;}
            try{
                $state=NativeWatchState::inspect($watch['hash'],$watch['node']);
                if($state['scope_id']!==$watch['state']['scope_id'])throw new \DomainException('Scope changed');
                $changed=!hash_equals($watch['state']['fingerprint'],$state['fingerprint']);
                if($nativeOnly||$changed||time()-$watch['heartbeat']>=5){
                    $this->send($c,$nativeOnly?'native.changed':($changed?'changed':'heartbeat'),$state);
                    if(isset($this->clients[$id])){
                        $this->clients[$id]['state']=$state;
                        $this->clients[$id]['heartbeat']=time();
                        if($nativeOnly)$this->clients[$id]['native_at']=$now;
                    }
                }
            }catch(\Throwable $e){$c->close();}
        }
        if($nativeOnly)$this->pendingNative+=$deferred;
    }
}
