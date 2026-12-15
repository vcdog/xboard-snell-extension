<?php
declare(strict_types=1);
namespace Illuminate\Support\Facades {
    final class Cache {
        public static array $values=[];
        public static bool $fail=false;
        public static function put(string $key,array $value,int $ttl): void {
            if(self::$fail)throw new \RuntimeException();
            self::$values[$key]=$value;
        }
        public static function many(array $keys): array {
            if(self::$fail)throw new \RuntimeException();
            return array_intersect_key(self::$values,array_flip($keys));
        }
    }
}
namespace App\SnellExtension {
    use Illuminate\Support\Facades\Cache;
    final class NativeWatchSettings { public static function enabled(): bool {return true;} }
    final class NativeRuntimeTelemetry { public static function interval(): int {return 60;} }
    require __DIR__.'/../files/app/SnellExtension/NativeWatchPresence.php';
    $s=(object)['id'=>4,'runtime_generation'=>3,'last_seen'=>time()-23];
    $state=['scope_id'=>4,'node_id'=>58,'runtime_generation'=>3,'runtime_revision'=>2];
    $nodes=[['id'=>58,'revision'=>2,'activated'=>true],['id'=>59,'revision'=>1,'activated'=>false]];
    $check=function(?int $count)use($s,$nodes){
        $d=NativeWatchPresence::summary($s,true,$nodes);
        if($d['eligible_nodes']!==1||$d['connected_nodes']!==$count||$d['https_last_seen_at']!==$s->last_seen)
            throw new \RuntimeException('Incorrect watch presence');
    };
    $check(0);
    NativeWatchPresence::record($state,time()-16,true);$check(0);
    NativeWatchPresence::record($state,time()+60,true);$check(0);
    NativeWatchPresence::record($state,time(),true);$check(1);
    foreach(['id','runtime_generation'] as $field){$s->$field++;$check(0);$s->$field--;}
    if(NativeWatchPresence::summary($s,false,$nodes)['eligible_nodes']!==0)throw new \RuntimeException();
    NativeWatchPresence::record($state,time(),false);$check(0);
    Cache::$fail=true;NativeWatchPresence::record($state,time(),true);$check(null);
    echo "PASS watch presence fences, expiry and unavailable cache\n";
}
