<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/** Durable SQL-to-native-Redis handoff; Redis SADD is idempotent. */
final class NativeQuotaBridge
{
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
