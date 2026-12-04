<?php
namespace App\SnellExtension;

use App\Models\Server;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Keep native APIs away from managed Snell identities and reserved listeners. */
final class NativeGuard
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethod('POST')) return $next($request);
        abort_if($request->input('type')==='snell',422,'Use the Snell Extension admin page');
        $ids=[$request->input('id')];
        if (is_array($request->input('ids'))) $ids=array_merge($ids,$request->input('ids'));
        foreach ($request->all() as $v) if (is_array($v) && isset($v['id'])) $ids[]=$v['id'];
        $ids=array_values(array_unique(array_map('intval',array_filter($ids,fn($x)=>is_int($x)||(is_string($x)&&ctype_digit($x))))));
        abort_if($ids && Server::where('type','snell')->whereIn('id',$ids)->exists(),422,'Use the Snell Extension admin page');

        // Exact endpoints: native validation still owns the ordinary request
        // contract. Visibility-only updates and counters do not change listeners.
        $action=basename($request->path());
        $body=$request->all();
        if(!in_array($action,['save','update','batchUpdate','copy'],true)||
            (in_array($action,['update','batchUpdate'],true)&&
                !array_key_exists('machine_id',$body)&&empty($body['enabled'])))return $next($request);
        if(count($ids)>1000)abort(422,'Too many node identities');
        $hasTarget=$action!=='copy'&&array_key_exists('machine_id',$body);
        $target=null;
        if($hasTarget&&$body['machine_id']!==null&&$body['machine_id']!==''){
            $target=filter_var($body['machine_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            abort_if($target===false,422,'Invalid Machine identity');
            $target=$target?:null;
        }
        // Determine the Machine locks before taking any node-row locks. Re-read
        // the node associations after locks, and reject any intervening edit.
        $before=Server::whereIn('id',$ids)->get(['id','type','machine_id'])->keyBy('id');
        $mids=$before->pluck('machine_id')->filter()->map(fn($x)=>(int)$x)->all();
        if($target!==null)$mids[]=$target;
        $mids=array_values(array_unique($mids));sort($mids,SORT_NUMERIC);
        return DB::transaction(function()use($request,$next,$ids,$before,$mids,$hasTarget,$target,$action,$body){
            $scopes=[];
            foreach($mids as $mid){
                $machine=DB::table('v2_server_machine')->where('id',$mid)->lockForUpdate()->first(['id']);
                if($mid===$target)abort_unless($machine,409,'Target Machine no longer exists');
                $scope=DB::table('xse_native_scopes')->where('native_machine_id',$mid)->lockForUpdate()->first(['id']);
                if($scope)$scopes[$mid]=(int)$scope->id;
            }
            $rows=Server::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get(['id','type','machine_id','server_port']);
            abort_unless($rows->count()===$before->count(),409,'Node catalog changed');
            foreach($rows as $row){
                $prior=$before->get($row->id);
                abort_unless($prior&&$row->type!=='snell'&&(int)$row->machine_id===(int)$prior->machine_id,409,'Node identity or association changed');
                $mid=$hasTarget?$target:($row->machine_id?(int)$row->machine_id:null);
                if($mid!==null&&isset($scopes[$mid])){
                    // Upstream replicate retains the Machine and listener.
                    // Do not let a fallback copy create a duplicate listener.
                    abort_if($action==='copy',409,'Copy Machine-bound native node via an explicit new endpoint');
                    self::assertListener($scopes[$mid],$action==='save'?($body['server_port']??null):$row->server_port);
                }
            }
            if($action==='save'&&!$rows->count()&&$target!==null&&isset($scopes[$target]))
                self::assertListener($scopes[$target],$body['server_port']??null);
            return $next($request);
        },3);
    }

    private static function assertListener(int $scope,$value): void
    {
        $port=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        abort_unless($port!==false,422,'Invalid local listener port');
        abort_if(DB::table('xse_native_nodes as b')->join('v2_server as n','n.id','=','b.node_id')
            ->where('b.scope_id',$scope)->where('n.server_port',$port)->exists(),409,'Snell listener port reserved');
    }
}
