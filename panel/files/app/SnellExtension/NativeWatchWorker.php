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
                $this->clients[$id]=['conn'=>$c,'hash'=>$hash,'node'=>$node,'state'=>$state,'heartbeat'=>time()];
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
        $w->onWorkerStart=function(){Timer::add(1,fn()=>$this->tick());};
        Worker::runAll();
    }
    private function send(TcpConnection $c,string $event,array $state): void {
        $c->send(json_encode(['event'=>$event,'scope_id'=>$state['scope_id'],'node_id'=>$state['node_id']],JSON_THROW_ON_ERROR));
    }
    private function tick(): void {
        foreach($this->clients as $id=>$watch){
            $c=$watch['conn'];
            try{
                $state=NativeWatchState::inspect($watch['hash'],$watch['node']);
                if($state['scope_id']!==$watch['state']['scope_id'])throw new \DomainException('Scope changed');
                $changed=!hash_equals($watch['state']['fingerprint'],$state['fingerprint']);
                if($changed||time()-$watch['heartbeat']>=5){
                    $this->send($c,$changed?'changed':'heartbeat',$state);
                    if(isset($this->clients[$id])){
                        $this->clients[$id]['state']=$state;
                        $this->clients[$id]['heartbeat']=time();
                    }
                }
            }catch(\Throwable $e){$c->close();}
        }
    }
}
