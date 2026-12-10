<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/** Admission windows over monotonic settled counters. Never alters billing. */
final class NativeNodeTrafficPeriod
{
    public static function sequence(object $node): int
    {
        $raw=method_exists($node,'getRawOriginal')?$node->getRawOriginal('protocol_settings'):($node->protocol_settings??[]);
        $settings=is_string($raw)?json_decode($raw,true):$raw;
        if(!is_array($settings))return -1;
        $value=$settings['xse_traffic_reset_sequence']??0;
        return is_int($value)&&$value>=0?$value:-1;
    }

    public static function preserve(array $old,array $next): array
    {
        if(array_key_exists('xse_traffic_reset_sequence',$old))$next['xse_traffic_reset_sequence']=$old['xse_traffic_reset_sequence'];
        return $next;
    }

    /** Batch the audit lookup for catalog and Machine projections. */
    public static function forRows(iterable $rows): array
    {
        $items=[];$ids=[];$seqs=[];
        foreach($rows as $row){$id=(int)($row->node_id??$row->id??0);$items[$id]=$row;if(self::sequence($row)>0){$ids[]=$id;$seqs[]=self::sequence($row);}}
        $events=[];
        if($ids)foreach(DB::table('xse_native_usage_resets as ur')->join('xse_native_nodes as b',function($join){$join->on('b.node_id','=','ur.node_id')->on('b.scope_id','=','ur.scope_id');})
            ->whereIn('ur.node_id',$ids)->whereIn('ur.sequence',array_unique($seqs))->get(['ur.*']) as $event)
            $events[(int)$event->node_id.':'.(int)$event->sequence]=$event;
        $out=[];
        foreach($items as $id=>$row){$seq=self::sequence($row);$out[$id]=self::calculate($row,$events[$id.':'.$seq]??null);}
        return $out;
    }

    public static function view(object $node): array
    {
        $seq=self::sequence($node);$event=null;
        if($seq>0)$event=DB::table('xse_native_usage_resets as ur')->join('xse_native_nodes as b',function($join){$join->on('b.node_id','=','ur.node_id')->on('b.scope_id','=','ur.scope_id');})
            ->where('ur.node_id',(int)($node->node_id??$node->id))->where('ur.sequence',$seq)->first(['ur.*']);
        return self::calculate($node,$event);
    }

    private static function counter($value)
    {
        return filter_var((string)$value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    }

    private static function calculate(object $node,?object $event): array
    {
        $seq=self::sequence($node);$u=self::counter($node->u??-1);$d=self::counter($node->d??-1);
        $bu=$seq===0?0:self::counter($event->baseline_upload??-1);
        $bd=$seq===0?0:self::counter($event->baseline_download??-1);
        $valid=$seq>=0&&$u!==false&&$d!==false&&$bu!==false&&$bd!==false&&$u>=$bu&&$d>=$bd&&
            ($seq===0||($event&&(int)$event->node_id===(int)($node->node_id??$node->id)&&
                (!isset($node->scope_id)||(int)$event->scope_id===(int)$node->scope_id)));
        return ['traffic_period_valid'=>$valid,'traffic_period_sequence'=>$seq,
            'traffic_period_upload'=>$valid?(string)($u-$bu):null,'traffic_period_download'=>$valid?(string)($d-$bd):null,
            'traffic_period_baseline_upload'=>$valid?(string)$bu:null,'traffic_period_baseline_download'=>$valid?(string)$bd:null];
    }
}
