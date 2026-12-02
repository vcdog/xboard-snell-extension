<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\Plugin\HookManager;

/**
 * Use Xboard's own effective rate source. The preview transaction must
 * not silently bypass an active traffic-transforming plugin, or guess
 * the rate of delayed traffic across a time-rate boundary.
 */
final class NativeCompatibleRate
{
    public static function fixedUnits(Server $node): int {
        if($node->rate_time_enable)
            throw new \DomainException('Time-rate settlement requires reviewed adapter');
        $filters=HookManager::getFilters();
        foreach(['traffic.process.before','traffic.before_process'] as $hook)
            if(!empty($filters[$hook]))
                throw new \DomainException('Traffic filter requires idempotent compatibility adapter');
        $units=NativeBilling::rateUnits((string)$node->rate);
        $effective=$node->getCurrentRate();
        if(!is_finite($effective)||abs($effective*100-$units)>0.000001)
            throw new \DomainException('Native effective rate mismatch');
        return $units;
    }
}
