<?php
declare(strict_types=1);
namespace App\SnellExtension;
use Illuminate\Support\Facades\DB;

/** Panel-wide preview profile, never an implicit online downgrade. */
final class NativeBillingMode
{
    public const COMPATIBLE='native_compatible';
    public const STRICT='strict';
    public static function mode(): string {
        $mode=config('snell-extension.billing_mode',self::COMPATIBLE);
        if(!in_array($mode,[self::COMPATIBLE,self::STRICT],true))
            throw new \DomainException('Unknown Snell billing mode');
        return $mode;
    }
    public static function assertConfiguration(): bool {
        $strict=self::mode()===self::STRICT;
        if(!$strict){
            foreach(['native_period_fence','native_reset_barrier','native_quota_reservation'] as $flag)
                if(filter_var(config('snell-extension.'.$flag,false),FILTER_VALIDATE_BOOLEAN))
                    throw new \DomainException('Strict billing flag requires strict mode');
        }else{
            foreach(['native_time_rate','native_traffic_filters','native_devices'] as $flag)
                if(filter_var(config('snell-extension.'.$flag,false),FILTER_VALIDATE_BOOLEAN))
                    throw new \DomainException('Native-compatible feature requires compatible mode');
        }
        return $strict;
    }
    public static function requireStrict(): void {
        if(!self::assertConfiguration())throw new \DomainException('Strict billing mode required');
    }
    public static function requireLedger(bool $strict): void {
        // Keep evidence guards mandatory: missing tables are not proof of no old grants.
        $tables=['v2_user','v2_server','v2_stat_user','v2_stat_server',
            'xse_native_scopes','xse_native_nodes','xse_native_receipts','xse_native_receipt_archive',
            'xse_native_billing_grants','xse_native_quota_pending','xse_native_reconciliation',
            'xse_native_period_fences','xse_native_reset_barriers','xse_native_quota_reservations'];
        if($strict)$tables=array_merge($tables,['xse_native_reset_targets','xse_native_quota_handoffs']);
        NativeLedger::requireTransactional($tables);
    }
    /** Caller owns native user row lock. Never discard prior strict evidence. */
    public static function compatibleUserLocked(int $uid): bool {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Billing mode guard requires transaction');
        return !NativeStrictEvidence::userLocked($uid);
    }
    public static function compatibleObservationLocked(array $users): array {
        if(self::assertConfiguration()||DB::connection()->transactionLevel()<1)
            throw new \LogicException('Compatible observation requires scoped transaction');
        $out=[];
        foreach($users as $entry){
            $uid=(int)$entry['id'];
            if(DB::table('v2_user')->where('id',$uid)->lockForUpdate()->first()&&self::compatibleUserLocked($uid))$out[]=$entry;
        }
        return $out;
    }
}
