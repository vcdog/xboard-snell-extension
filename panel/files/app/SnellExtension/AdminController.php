<?php
namespace App\SnellExtension;

use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AdminController
{
    public function index()
    {
        $agents=DB::table('xse_agents')->select('id','name','enabled','billing','public_start','public_end','backend_start','backend_end','last_seen','versions','agent_version')->orderBy('id')->get();
        $nodes=Server::where('type','snell')->orderBy('id')->get();
        $instances=DB::table('xse_instances')->select('id','agent_id','node_id','user_id','port','backend_port','revision','desired','ready','last_report','fault','observed_u','observed_d','charged_u','charged_d')->orderBy('id')->get();
        return response()->json(compact('agents','nodes','instances'))->header('Cache-Control','no-store');
    }
    public function createAgent(Request $r)
    {
        $v=$r->validate(['name'=>'required|string|max:100','public_start'=>'required|integer|between:1024,65535','public_end'=>'required|integer|between:1024,65535','backend_start'=>'required|integer|between:1024,65535','backend_end'=>'required|integer|between:1024,65535']);
        $ps=(int)$v['public_start'];$pe=(int)$v['public_end'];$bs=(int)$v['backend_start'];$be=(int)$v['backend_end'];
        abort_if($ps>$pe||$bs>$be||$pe-$ps>=1000||$be-$bs>=1000||($ps<=$be&&$bs<=$pe),422,'Invalid or overlapping pools');
        $token=bin2hex(random_bytes(32)); $id=DB::table('xse_agents')->insertGetId($v+['enroll_hash'=>hash('sha256',$token),'enroll_expires'=>time()+600]);
        return response()->json(['id'=>$id,'enrollment_token'=>$token,'expires_in'=>600])->header('Cache-Control','no-store');
    }
    public function renewEnrollment(Request $r)
    {
        $v=$r->validate(['id'=>'required|integer|min:1']);
        return DB::transaction(function()use($v){$a=DB::table('xse_agents')->where('id',$v['id'])->lockForUpdate()->first();abort_unless($a&&!$a->token_hash,409,'Agent is already enrolled');$t=bin2hex(random_bytes(32));DB::table('xse_agents')->where('id',$a->id)->update(['enroll_hash'=>hash('sha256',$t),'enroll_expires'=>time()+600]);return response()->json(['id'=>$a->id,'enrollment_token'=>$t,'expires_in'=>600])->header('Cache-Control','no-store');});
    }
    public function updateAgent(Request $r)
    {
        $v=$r->validate(['id'=>'required|integer|min:1','enabled'=>'required|boolean','billing'=>'required|boolean']);
        abort_if($v['billing']&&!filter_var(config('snell-extension.allow_billing',false),FILTER_VALIDATE_BOOLEAN),422,'Billing locked; validate in staging before enabling');
        DB::transaction(function()use($v){$a=DB::table('xse_agents')->where('id',$v['id'])->lockForUpdate()->first();abort_unless($a,404);DB::table('xse_agents')->where('id',$a->id)->update(['enabled'=>(bool)$v['enabled'],'billing'=>(bool)$v['billing']]);if(!$v['enabled'])DB::table('xse_instances')->where('agent_id',$a->id)->update(['ready'=>false,'desired'=>false]);});
        return response()->json(['ok'=>true]);
    }
    public function saveNode(Request $r)
    {
        $v=$r->validate(['id'=>'nullable|integer|min:1','name'=>'required|string|max:100','host'=>'required|regex:/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D','agent_id'=>'required|integer|min:1',
            'version'=>'required|integer|in:4,5,6','mode'=>'required|in:default,unshaped','shadow_tls'=>'required|boolean','shadow_host'=>'nullable|regex:/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$/D',
            'group_ids'=>'required|array|min:1|max:50','group_ids.*'=>'required|integer|min:1|distinct|exists:v2_server_group,id','rate'=>'required|numeric|min:0.01|max:100',
            'enabled'=>'required|boolean','show'=>'required|boolean','surge'=>'required|boolean','mihomo'=>'required|boolean']);
        abort_if(preg_match('/[\x00-\x1f,=\[\]]/u',$v['name']),422,'Invalid node name');
        abort_if((int)$v['version']!==6&&$v['mode']!=='default',422,'Mode is v6-only');
        abort_if($v['shadow_tls']&&(empty($v['shadow_host'])||!str_contains($v['shadow_host'],'.')||filter_var($v['shadow_host'],FILTER_VALIDATE_IP)),422,'ShadowTLS needs a DNS hostname');
        $id=DB::transaction(function()use($v){
            $a=DB::table('xse_agents')->where('id',$v['agent_id'])->lockForUpdate()->first();abort_unless($a,404,'Agent not found');
            $n=empty($v['id'])?new Server():Server::where('type','snell')->where('id',$v['id'])->lockForUpdate()->first();abort_unless($n,404);
            if ($n->exists) abort_unless(($n->protocol_settings['backend']??'legacy')==='legacy',409,'Use native preview management');
            if ($n->exists) abort_unless((int)($n->protocol_settings['agent_id']??0)===(int)$a->id,409,'Moving an existing node is not supported');
            $n->type='snell';$n->name=$v['name'];$n->host=$v['host'];$n->port=(string)$a->public_start;$n->server_port=(int)$a->public_start;
            $n->machine_id=null;$n->parent_id=null;$n->group_ids=array_map('strval',$v['group_ids']);$n->rate=$v['rate'];$n->show=(bool)$v['show'];$n->enabled=(bool)$v['enabled'];
            $n->protocol_settings=['agent_id'=>(int)$a->id,'version'=>(int)$v['version'],'mode'=>$v['mode'],'shadow_tls'=>(bool)$v['shadow_tls'],'shadow_host'=>$v['shadow_host']??'','surge'=>(bool)$v['surge'],'mihomo'=>(bool)$v['mihomo']];
            // Do not notify the native xboard-node; this is a separate backend.
            $n->saveQuietly();
            if (!$n->enabled) DB::table('xse_instances')->where('node_id',$n->id)->update(['ready'=>false,'desired'=>false]);
            return $n->id;
        });
        return response()->json(['id'=>$id]);
    }
}
