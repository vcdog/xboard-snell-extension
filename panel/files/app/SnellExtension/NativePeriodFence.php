<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * Explicit UAT-only SQL mutation fence. Generation increments in the same
 * transaction as a relevant native user/node mutation, even A->B->A between
 * snapshots. Trigger UPDATE touches only registered synthetic preview rows.
 */
final class NativePeriodFence
{
    public static function enabled(): bool {
        return filter_var(config('snell-extension.native_period_fence',false),FILTER_VALIDATE_BOOLEAN);
    }
    private static function definitions(): array {
        return [
            'xse_user_period_update'=>['v2_user','UPDATE','user'],
            'xse_user_period_delete'=>['v2_user','DELETE','user'],
            'xse_node_rate_update'=>['v2_server','UPDATE','node'],
            'xse_node_rate_delete'=>['v2_server','DELETE','node'],
        ];
    }
    private static function observed(): array {
        $names=array_keys(self::definitions());
        $driver=DB::connection()->getDriverName();
        if($driver==='mysql'){
            $marks=implode(',',array_fill(0,count($names),'?'));
            $rows=DB::select("SELECT TRIGGER_NAME AS name, EVENT_OBJECT_TABLE AS tbl, EVENT_MANIPULATION AS event_type, ACTION_TIMING AS timing FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN ($marks)",$names);
        }elseif($driver==='sqlite'){
            $marks=implode(',',array_fill(0,count($names),'?'));
            $rows=DB::select("SELECT name, tbl_name AS tbl, sql FROM sqlite_master WHERE type='trigger' AND name IN ($marks)",$names);
        }else throw new \DomainException('Unsupported period fence database');
        return $rows;
    }
    public static function installedCount(): int {return count(self::observed());}
    public static function assertInstalled(): void {
        $defs=self::definitions();
        $rows=self::observed();
        if(count($rows)!==count($defs))throw new \DomainException('Period fence triggers missing; explicit install required');
        foreach($rows as $r){
            [$table,$event]=$defs[$r->name]??[null,null];
            if($r->tbl!==$table)throw new \DomainException('Wrong period fence trigger table');
            if(isset($r->sql)){
                if(!preg_match('/\bAFTER\s+'.preg_quote($event,'/').'\s+ON\s+'.preg_quote($table,'/').'\b/i',$r->sql))
                    throw new \DomainException('Wrong SQLite period fence event');
            }elseif($r->event_type!==$event||$r->timing!=='AFTER')throw new \DomainException('Wrong period fence event');
        }
        NativeLedger::requireTransactional(['v2_user','v2_server','xse_native_period_fences']);
    }
    public static function install(): void {
        NativeBillingMode::requireStrict();
        if(!self::enabled()||!filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN))
            throw new \DomainException('Period fence install is preview-only');
        if(DB::connection()->transactionLevel()!==0)throw new \DomainException('Fence trigger installation requires independent DDL session');
        NativeLedger::requireTransactional(['v2_user','v2_server','xse_native_period_fences']);
        $existing=self::installedCount();
        if($existing===4){self::assertInstalled();return;}
        if($existing!==0)throw new \DomainException('Partial fence trigger installation; inspect manually');
        $mysql=DB::connection()->getDriverName()==='mysql';
        $changed=static function(string $field,bool $binary=false)use($mysql):string{
            if($mysql){
                $a=($binary?'BINARY ':'').'NEW.'.$field;$b=($binary?'BINARY ':'').'OLD.'.$field;
                return "NOT ($a <=> $b)";
            }
            return "NEW.$field IS NOT OLD.$field";
        };
        $user=implode(' OR ',[$changed('id'),$changed('uuid',true),$changed('plan_id'),$changed('group_id'),
            $changed('transfer_enable'),$changed('reset_count'),$changed('last_reset_at'),
            '(NEW.expired_at IS NULL) <> (OLD.expired_at IS NULL)',
            'COALESCE(NEW.u,0)<COALESCE(OLD.u,0)','COALESCE(NEW.d,0)<COALESCE(OLD.d,0)']);
        $node=implode(' OR ',[$changed('id'),$changed('type',true),$changed('rate'),$changed('rate_time_enable')]);
        $created=[];
        try {
            foreach(self::definitions() as $name=>[$table,$event,$kind]){
                $where=$event==='UPDATE'
                    ?"entity_id IN (OLD.id,NEW.id) AND (".($kind==='user'?$user:$node).")"
                    :"entity_id=OLD.id";
                $statement="UPDATE xse_native_period_fences SET generation=generation+1 WHERE kind='$kind' AND $where";
                $sql="CREATE TRIGGER $name AFTER $event ON $table FOR EACH ROW ".($mysql?$statement:"BEGIN $statement; END");
                DB::unprepared($sql);$created[]=$name;
            }
            self::assertInstalled();
        }catch(\Throwable $e){
            foreach(array_reverse($created) as $name)DB::unprepared("DROP TRIGGER IF EXISTS $name");
            throw $e;
        }
    }
    /** Caller holds the native entity row lock in the same transaction. */
    public static function generationLocked(string $kind,int $id,bool $register): ?int {
        if(!in_array($kind,['user','node'],true)||$id<1)throw new \InvalidArgumentException('Invalid fenced identity');
        $q=DB::table('xse_native_period_fences')->where('kind',$kind)->where('entity_id',$id);
        $r=$q->lockForUpdate()->first();
        if(!$r){
            if(!$register)return null;
            DB::table('xse_native_period_fences')->insert(['kind'=>$kind,'entity_id'=>$id,'generation'=>1]);
            return 1;
        }
        $value=(int)$r->generation;
        if($value<1||$value>=PHP_INT_MAX)throw new \DomainException('Invalid period generation');
        return $value;
    }
}
