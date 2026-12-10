<?php
declare(strict_types=1);
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Draft-only native fields. A limit gates admission, never settlement. */
final class NativeProductPolicy
{
    public static function validate(Request $r): array
    {
        $v=$r->validate([
            'code'=>'sometimes|nullable|string|max:64|regex:/^[A-Za-z0-9_.-]+$/D',
            'tags'=>'sometimes|array|max:20','tags.*'=>'required|string|max:32|distinct',
            'rate_time_enable'=>'sometimes|boolean','rate_time_ranges'=>'sometimes|array|max:48',
            'rate_time_ranges.*'=>'required|array:start,end,rate',
            'rate_time_ranges.*.start'=>'required|date_format:H:i',
            'rate_time_ranges.*.end'=>'required|date_format:H:i',
            'rate_time_ranges.*.rate'=>'required|numeric|min:0.01|max:100',
            'transfer_enable'=>'sometimes|nullable|integer|min:0|max:9223372036854775807',
        ]);
        foreach($v['tags']??[] as $tag)abort_if(trim($tag)!==$tag||preg_match('/[\x00-\x1f\x7f]/u',$tag),422,'Invalid tag');
        if(array_key_exists('rate_time_enable',$v)||array_key_exists('rate_time_ranges',$v)){
            abort_unless(array_key_exists('rate_time_enable',$v)&&array_key_exists('rate_time_ranges',$v),422,'Supply entire time rate policy');
            $enabled=(bool)$v['rate_time_enable'];$ranges=$v['rate_time_ranges'];
            abort_if($enabled&&(!filter_var(config('snell-extension.native_time_rate',false),FILTER_VALIDATE_BOOLEAN)||!$ranges),422,'Time rate unavailable or empty');
            abort_if(!$enabled&&$ranges,422,'Disabled time rate requires empty ranges');
            usort($ranges,fn($a,$b)=>strcmp($a['start'],$b['start']));
            $last=null;
            foreach($ranges as &$range){
                abort_if($range['start']>$range['end']||($last!==null&&$range['start']<=$last),422,'Split overnight ranges and avoid overlapping inclusive minutes');
                try{$units=NativeBilling::rateUnits((string)$range['rate']);}catch(\DomainException $e){abort(422,'Invalid scheduled rate precision');}
                $range['rate']=sprintf('%d.%02d',intdiv($units,100),$units%100);$last=$range['end'];
            }
            unset($range);$v['rate_time_enable']=$enabled;$v['rate_time_ranges']=$ranges;
        }
        return $v;
    }

    public static function apply(Server $node,array $v): void
    {
        if(array_key_exists('code',$v)&&$v['code']!==null){
            $q=Server::where('type','snell')->where('code',$v['code']);
            if($node->exists)$q->where('id','!=',$node->id);
            abort_if($q->exists(),409,'Snell custom identifier already reserved');
        }
        foreach(['code','tags','rate_time_enable','rate_time_ranges','transfer_enable'] as $field)
            if(array_key_exists($field,$v))$node->{$field}=$v[$field];
        try{NativeCompatibleRate::policy($node);}catch(\DomainException $e){abort(409,'Native rate policy unavailable');}
    }

    /** Overflow-safe period comparison; corrupt baselines stop admission. */
    public static function capped(object $node,?array $period=null): bool
    {
        $period=$period??NativeNodeTrafficPeriod::view($node);
        if(!$period['traffic_period_valid'])return true;
        $limit=(int)($node->transfer_enable??0);$u=(int)$period['traffic_period_upload'];$d=(int)$period['traffic_period_download'];
        return $limit<0||$u<0||$d<0||($limit>0&&($u>=$limit||$d>=$limit-$u));
    }
}
