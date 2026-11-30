<?php
namespace App\SnellExtension;

use App\Jobs\TrafficFetchJob;
use App\Jobs\StatUserJob;
use App\Jobs\StatServerJob;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Utils\CacheKey;

final class AgentController
{
    public function register(Request $r)
    {
        $v=$r->validate(['agent_id'=>'required|integer|min:1','enrollment_token'=>'required|regex:/^[a-f0-9]{64}$/D','token'=>'required|regex:/^[a-f0-9]{64}$/D',
            'public_start'=>'required|integer','public_end'=>'required|integer','backend_start'=>'required|integer','backend_end'=>'required|integer']);
        return DB::transaction(function()use($v){
            $a=DB::table('xse_agents')->where('id',$v['agent_id'])->lockForUpdate()->first();
            abort_unless($a && $a->enabled,403);
            foreach(['public_start','public_end','backend_start','backend_end'] as $k) abort_unless((int)$a->$k===(int)$v[$k],409,'Port pool mismatch');
            $h=hash('sha256',$v['token']);
            // Idempotent retry if the initial success response was lost.
            if ($a->token_hash && hash_equals($a->token_hash,$h)) return response()->json(['ok'=>true]);
            abort_unless(!$a->token_hash && $a->enroll_hash && (int)$a->enroll_expires>=time() && hash_equals($a->enroll_hash,hash('sha256',$v['enrollment_token'])),401);
            DB::table('xse_agents')->where('id',$a->id)->update(['token_hash'=>$h,'enroll_hash'=>null,'enroll_expires'=>null]);
            return response()->json(['ok'=>true]);
        });
    }
    public function sync(Request $r)
    {
        $v=$r->validate(['agent_id'=>'required|integer|min:1','agent_version'=>'required|string|max:64','versions'=>'present|array|max:3','versions.*'=>'integer|in:4,5,6',
            'reports'=>'present|array|max:1000','reports.*.id'=>'required|integer|min:1|distinct','reports.*.revision'=>'required|integer|min:1',
            'reports.*.ready'=>'required|boolean','reports.*.up'=>'required|integer|min:0|max:4611686018427387904','reports.*.down'=>'required|integer|min:0|max:4611686018427387904','reports.*.fault'=>'nullable|string|max:64']);
        $token=(string)$r->bearerToken(); abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),401);
        try {
            $out=DB::transaction(function()use($v,$token){
                $a=DB::table('xse_agents')->where('id',$v['agent_id'])->lockForUpdate()->first();
                abort_unless($a && $a->token_hash && hash_equals($a->token_hash,hash('sha256',$token)),401);
                $now=time();
                foreach($v['reports'] as $report) $this->acceptReport($a,$report,$now);
                // Reports are processed first so quota exhaustion is visible in the next snapshot.
                DB::table('xse_agents')->where('id',$a->id)->update(['last_seen'=>$now,'versions'=>json_encode($v['versions']),'agent_version'=>$v['agent_version']]);
                return ['lease_seconds'=>Panel::LEASE,'assignments'=>Panel::desired($a)];
            },3);
        } catch (\DomainException $e) {return response()->json(['message'=>'Counter regression or invalid delta. Manual reconciliation required.'],409);}
        return response()->json($out)->header('Cache-Control','no-store');
    }
    private function acceptReport(object $agent,array $report,int $now): void
    {
        $row=DB::table('xse_instances')->where('agent_id',$agent->id)->where('id',$report['id'])->lockForUpdate()->first();
        abort_unless($row,403,'Assignment is not owned by this agent');
        $u=Panel::delta((int)$row->observed_u,(int)$report['up']); $d=Panel::delta((int)$row->observed_d,(int)$report['down']);
        $update=['observed_u'=>$report['up'],'observed_d'=>$report['down'],'last_report'=>$now,'fault'=>(string)($report['fault']??''),
            'ready'=>(bool)$agent->enabled && (bool)$row->desired && (int)$row->revision===(int)$report['revision'] && (bool)$report['ready'] && empty($report['fault'])];
        $node=Server::where('type','snell')->find($row->node_id);
        // Deliberate opt-in: packet-layer accounting differs from Xboard payload counters.
        // Synchronous original jobs are executed inside the same DB transaction as the checkpoint.
        // Redis pending_check is a separate non-transactional notification; test with your exact DB/queue setup.
        if ($agent->billing && filter_var(config('snell-extension.allow_billing',false),FILTER_VALIDATE_BOOLEAN) && ($u||$d) && $node && (int)($node->protocol_settings['agent_id']??0)===(int)$agent->id && User::where('id',$row->user_id)->exists()) {
            $server=$node->toArray(); $server['rate']=$node->getCurrentRate();
            $data=[(int)$row->user_id=>[$u,$d]];
            (new TrafficFetchJob($server,$data,'snell',strtotime(date('Y-m-d'))))->handle();
            (new StatUserJob($server,$data,'snell','d'))->handle();
            (new StatServerJob($server,$data,'snell','d'))->handle();
            $update['charged_u']=(int)$row->charged_u+$u; $update['charged_d']=(int)$row->charged_d+$d;
        }
        DB::table('xse_instances')->where('id',$row->id)->update($update);
        if ($node && $update['ready']) {
            // Native node health is a coarse view; instance status remains authoritative.
            Cache::put(CacheKey::get('SERVER_SNELL_LAST_CHECK_AT',$node->id),$now,300);
            Cache::put(CacheKey::get('SERVER_SNELL_LAST_PUSH_AT',$node->id),$now,300);
        }
    }
}
