<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\User;
use App\Models\TrafficResetLog;
use App\Services\TrafficResetService;
use Illuminate\Support\Facades\DB;

/**
 * Compatible mode uses the original native reset service, transaction,
 * log and order lifecycle. Lock/refetch only selected preview accounts,
 * preserving the caller's pending plan fields and original model object.
 */
final class NativeCompatibleReset
{
    public static function appliesTo(int $uid): bool {
        return config('snell-extension.billing_mode',NativeBillingMode::COMPATIBLE)===NativeBillingMode::COMPATIBLE&&
            filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)&&
            filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)&&
            in_array((string)$uid,array_map('trim',explode(',',(string)config('snell-extension.native_billing_users',''))),true);
    }
    public static function refreshLocked(User $user): void {
        if(DB::connection()->transactionLevel()<1)throw new \LogicException('Native reset requires transaction');
        $fresh=User::where('id',$user->id)->lockForUpdate()->firstOrFail();
        $dirty=$user->getDirty();
        // Never replace actual current usage/reset markers with stale input.
        foreach(['id','u','d','t','reset_count','last_reset_at','next_reset_at'] as $key)unset($dirty[$key]);
        // OrderService may have set transfer_enable but not saved it yet.
        // Update the same model, preserving pending non-counter fields.
        $user->setRawAttributes($fresh->getAttributes(),true);
        $user->setRawAttributes(array_replace($fresh->getAttributes(),$dirty),false);
        $user->setRelations([]);
    }
    public static function orderReset(User $user): bool {
        $ok=app(TrafficResetService::class)->performReset($user,TrafficResetLog::SOURCE_ORDER);
        if(!$ok&&self::appliesTo((int)$user->id))
            throw new \RuntimeException('Native compatible order reset failed; order must not complete');
        return $ok;
    }
}
