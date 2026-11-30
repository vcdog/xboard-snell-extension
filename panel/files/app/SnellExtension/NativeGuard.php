<?php
namespace App\SnellExtension;

use App\Models\Server;
use Closure;
use Illuminate\Http\Request;

/** Native React does not yet have a Snell form. Prevent accidental native edits. */
final class NativeGuard
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethod('POST')) {
            abort_if($request->input('type')==='snell',422,'Use the Snell Extension admin page');
            $ids=[$request->input('id')];
            if (is_array($request->input('ids'))) $ids=array_merge($ids,$request->input('ids'));
            foreach ($request->all() as $v) if (is_array($v) && isset($v['id'])) $ids[]=$v['id'];
            $ids=array_values(array_filter($ids,fn($x)=>is_int($x)||(is_string($x)&&ctype_digit($x))));
            abort_if($ids && Server::where('type','snell')->whereIn('id',$ids)->exists(),422,'Use the Snell Extension admin page');
        }
        return $next($request);
    }
}
