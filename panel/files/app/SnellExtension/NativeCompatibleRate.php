<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use App\Services\Plugin\HookManager;

/**
 * Native report-processing rate, not per-packet timestamps. The policy
 * identity binds the schedule/configuration, NOT the current minute.
 * Pure reviewed native filters run in their native order on a validated
 * report. Arbitrary external side effects cannot be made transactional.
 */
final class NativeCompatibleRate
{
    private const HOOKS=['traffic.process.before','traffic.before_process'];

    private static function units(mixed $rate): int {
        if(!is_int($rate)&&!is_float($rate)&&!is_string($rate))throw new \DomainException('Invalid native rate');
        if(is_float($rate)&&!is_finite($rate))throw new \DomainException('Invalid native rate');
        return NativeBilling::rateUnits((string)$rate);
    }

    public static function policy(Server $node): array {
        $base=self::units($node->rate);
        $ranges=[];
        $timed=(bool)$node->rate_time_enable;
        if($timed){
            if(!filter_var(config('snell-extension.native_time_rate',false),FILTER_VALIDATE_BOOLEAN))
                throw new \DomainException('Time-rate preview disabled');
            $input=$node->rate_time_ranges??[];
            if(!is_array($input)||!array_is_list($input)||count($input)>48)throw new \DomainException('Invalid rate schedule');
            foreach($input as $r){
                if(!is_array($r)||!is_string($r['start']??null)||!is_string($r['end']??null)||
                    !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$r['start'])||
                    !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$r['end'])||$r['start']>$r['end'])
                    throw new \DomainException('Invalid native time range; split overnight intervals');
                $ranges[]=[$r['start'],$r['end'],self::units($r['rate']??null)];
            }
        }
        $filters=HookManager::getFilters();$signature=[];
        foreach(self::HOOKS as $name){
            if(empty($filters[$name]))continue;
            $priorities=$filters[$name];ksort($priorities);
            $signature[$name]=array_map('count',$priorities);
        }
        $revision='';
        if($signature){
            $revision=(string)config('snell-extension.native_filter_revision','');
            if(!filter_var(config('snell-extension.native_traffic_filters',false),FILTER_VALIDATE_BOOLEAN)||
                !preg_match('/^[a-f0-9]{64}$/D',$revision))
                throw new \DomainException('Active traffic filters require reviewed pure-filter revision');
        }elseif(filter_var(config('snell-extension.native_traffic_filters',false),FILTER_VALIDATE_BOOLEAN)){
            // Do not silently charge unfiltered traffic if the approved
            // plugin failed to load in this application process.
            throw new \DomainException('Approved traffic filters are not loaded');
        }
        $effective=self::units($node->getCurrentRate());
        if(!$timed&&$effective!==$base)throw new \DomainException('Native effective rate mismatch');
        if($timed&&!in_array($effective,array_merge([$base],array_column($ranges,2)),true))
            throw new \DomainException('Native effective rate outside schedule');
        $hash=($timed||$signature)?hash('sha256',json_encode(['report-time-v1',$base,$timed,$ranges,
            date_default_timezone_get(),(string)config('app.timezone','UTC'),$signature,$revision],JSON_THROW_ON_ERROR)):null;
        return ['base_units'=>$base,'rate_units'=>$effective,'policy_hash'=>$hash,'filters'=>(bool)$signature];
    }

    /** The native UserService supplies exactly [server, protocol, data]. */
    public static function transform(Server $node,array $policy,array $rows): array {
        $data=[];
        foreach($rows as $r)$data[$r['user_id']]=[$r['upload'],$r['download']];
        if(!$policy['filters']||!$data)return [$policy['rate_units'],$data];
        $server=clone $node;
        $server->rate=$policy['rate_units']/100;
        $original=$server->toArray();
        $tuple=[$original,'snell',$data];
        foreach(self::HOOKS as $name){
            $tuple=HookManager::filter($name,$tuple);
            if(!is_array($tuple)||!array_is_list($tuple)||count($tuple)!==3||!is_array($tuple[0])||
                $tuple[1]!=='snell'||!is_array($tuple[2]))throw new \DomainException('Unsupported native traffic filter tuple');
            $candidate=$tuple[0];$baseline=$original;
            if(!array_key_exists('rate',$candidate))throw new \DomainException('Missing filtered rate');
            self::units($candidate['rate']);
            unset($candidate['rate'],$baseline['rate']);
            if($candidate!==$baseline)throw new \DomainException('Traffic filter changed immutable server identity or metadata');
            foreach($tuple[2] as $uid=>$v){
                if(!is_int($uid)||!array_key_exists($uid,$data)||!is_array($v)||!array_is_list($v)||count($v)!==2||
                    !is_int($v[0])||!is_int($v[1])||$v[0]<0||$v[1]<0||
                    $v[0]>NativeReceipt::MAX_DELTA||$v[1]>NativeReceipt::MAX_DELTA)
                    throw new \DomainException('Traffic filter changed user identity or produced invalid bytes');
            }
        }
        // A filter may suppress rows; never synthesize or redirect a UID.
        $transformed=[];
        foreach($data as $uid=>$v)$transformed[$uid]=$tuple[2][$uid]??[0,0];
        return [self::units($tuple[0]['rate']),$transformed];
    }
}
