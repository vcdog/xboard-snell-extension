<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * Read-only boundary to strict history. Compatible operations do not call
 * quota allocation, barrier orchestration or trigger registration classes.
 * Caller holds the native user/node row lock. Evidence tables stay mandatory;
 * absence/corruption is not permission to downgrade an existing grant.
 */
final class NativeStrictEvidence
{
    private static function transaction(): void {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Strict evidence check requires transaction');
    }
    public static function nodeLocked(int $node): bool {
        self::transaction();
        return DB::table('xse_native_period_fences')->where('kind','node')->where('entity_id',$node)->lockForUpdate()->first()!==null||
            DB::table('xse_native_billing_grants')->where('node_id',$node)->whereNotNull('node_generation')->first(['grant_id'])!==null;
    }
    public static function userLocked(int $uid): bool {
        self::transaction();
        return DB::table('xse_native_period_fences')->where('kind','user')->where('entity_id',$uid)->lockForUpdate()->first()!==null||
            DB::table('xse_native_reset_barriers')->where('user_id',$uid)->first(['request_id'])!==null||
            DB::table('xse_native_quota_reservations')->where('user_id',$uid)->first(['grant_id'])!==null||
            DB::table('xse_native_billing_grants')->where('user_id',$uid)->whereNotNull('user_generation')->first(['grant_id'])!==null;
    }
}
