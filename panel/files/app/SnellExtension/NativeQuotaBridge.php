<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/** Durable SQL-to-native-Redis handoff; Redis SADD is idempotent. */
final class NativeQuotaBridge
{
    public static function publishNative(array $ids): void {
        if(count($ids)<1||count($ids)>500)throw new \InvalidArgumentException('Invalid native quota batch');
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('Invalid quota user');
        $result=Redis::sadd('traffic:pending_check',...array_map('strval',$ids));
        if(!is_int($result)||$result<0)throw new \RuntimeException('Redis quota publish failed');
    }

    public static function flush(callable $publish,int $limit=200): int {
        if($limit<1||$limit>500)throw new \InvalidArgumentException('Invalid quota batch');
        return DB::transaction(function()use($publish,$limit){
            NativeLedger::requireTransactional(['xse_native_quota_pending']);
            $rows=DB::table('xse_native_quota_pending')->orderBy('user_id')->limit($limit)->lockForUpdate()->get();
            if($rows->isEmpty())return 0;
            $ids=$rows->pluck('user_id')->map(fn($id)=>(int)$id)->all();
            // Throw on transport failure; retain the SQL markers.
            // A crash after SADD only repeats an idempotent handoff.
            $publish($ids);
            DB::table('xse_native_quota_pending')->whereIn('user_id',$ids)->delete();
            return count($ids);
        },1);
    }
}
