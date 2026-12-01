<?php
namespace App\SnellExtension;

use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

final class Panel
{
    public const LEASE=180;
    public static function validNode(Server $node): bool
    {
        return $node->type==='snell' && ($node->protocol_settings['backend']??'legacy')==='legacy' && $node->enabled && $node->machine_id===null && !$node->parent_id
            && (!$node->transfer_enable || (int)$node->u+(int)$node->d<(int)$node->transfer_enable);
    }
    public static function eligibleUser($user): bool
    {
        // This beta does not enforce speed/device limits; never bypass an assigned limit.
        return (int)($user->speed_limit ?? 0) <= 0 && (int)($user->device_limit ?? 0) <= 0;
    }
    public static function credential(Server $node, User $user): ?array
    {
        // Explicit opt-in for verified clients. Do not change existing subscriptions by default.
        if (request()->query('snell')!=='1' || !self::validNode($node) || !self::eligibleUser($user)) return null;
        if ($user->banned || ($user->expired_at!==null && (int)$user->expired_at<=time()) || (int)$user->u+(int)$user->d>=(int)$user->transfer_enable) return null;
        $p=$node->protocol_settings;
        $agent=DB::table('xse_agents')->where('id',(int)($p['agent_id']??0))->first();
        if (!$agent || !$agent->enabled || (int)$agent->last_seen < time()-self::LEASE) return null;
        $row=DB::table('xse_instances')->where('node_id',$node->id)->where('user_id',$user->id)->where('agent_id',$agent->id)->where('desired',true)->where('ready',true)->first();
        if (!$row || (int)$row->last_report < time()-self::LEASE || !hash_equals($row->config_hash,self::hashConfig($node))) return null;
        $result=$node->toArray(); $result['port']=(int)$row->port;
        try {
            $result['password']=Crypt::decryptString($row->psk_enc);
            $result['protocol_settings']['shadow_password']=Crypt::decryptString($row->shadow_enc);
        } catch (\Throwable $e) { return null; }
        $result['rate']=$node->getCurrentRate();
        return $result;
    }
    public static function hashConfig(Server $n): string
    {
        $p=$n->protocol_settings;
        return hash('sha256',json_encode([(int)$p['version'],(string)$p['mode'],(bool)$p['shadow_tls'],(string)$p['shadow_host']]));
    }
    public static function assignment(Server $node, object $r): array
    {
        $p=$node->protocol_settings;
        return ['id'=>(int)$r->id,'node_id'=>(int)$r->node_id,'user_id'=>(int)$r->user_id,'port'=>(int)$r->port,'backend_port'=>(int)$r->backend_port,
            'psk'=>Crypt::decryptString($r->psk_enc),'version'=>(int)$p['version'],'mode'=>(string)$p['mode'],
            'shadow_tls'=>(bool)$p['shadow_tls'],'shadow_password'=>Crypt::decryptString($r->shadow_enc),'shadow_host'=>(string)$p['shadow_host'],'revision'=>(int)$r->revision];
    }
    public static function delta(int $prev, int $total): int
    {
        if ($total<$prev || $total-$prev>1099511627776) throw new \DomainException('Counter regression or implausible delta; reconcile manually.');
        return $total-$prev;
    }
    /** The caller holds the agent row lock. No automatic port reuse in v1.0. */
    public static function desired(object $agent): array
    {
        $rows=DB::table('xse_instances')->where('agent_id',$agent->id)->get();
        $byKey=[]; $usedP=[]; $usedB=[];
        foreach($rows as $r){$byKey[$r->node_id.':'.$r->user_id]=$r; $usedP[(int)$r->port]=true; $usedB[(int)$r->backend_port]=true;}
        $out=[]; $desiredIds=[];
        if ($agent->enabled) foreach (Server::where('type','snell')->orderBy('id')->get() as $node) {
            $p=$node->protocol_settings;
            if ((int)($p['agent_id']??0)!==(int)$agent->id || !self::validNode($node)) continue;
            $hash=self::hashConfig($node);
            foreach (ServerService::getAvailableUsers($node) as $user) {
                if (!self::eligibleUser($user)) continue;
                $key=$node->id.':'.$user->id; $r=$byKey[$key]??null;
                if (!$r) {
                    $port=self::unused($agent->public_start,$agent->public_end,$usedP);
                    $back=self::unused($agent->backend_start,$agent->backend_end,$usedB);
                    if (!$port || !$back) continue; // No credential published for users without an assignment.
                    $id=DB::table('xse_instances')->insertGetId(['agent_id'=>$agent->id,'node_id'=>$node->id,'user_id'=>$user->id,'port'=>$port,'backend_port'=>$back,
                        'psk_enc'=>Crypt::encryptString(bin2hex(random_bytes(16))),'shadow_enc'=>Crypt::encryptString(bin2hex(random_bytes(16))),'config_hash'=>$hash,'desired'=>true]);
                    $r=DB::table('xse_instances')->where('id',$id)->first(); $usedP[$port]=true;$usedB[$back]=true;
                } elseif (!hash_equals($r->config_hash,$hash)) {
                    DB::table('xse_instances')->where('id',$r->id)->update(['config_hash'=>$hash,'revision'=>(int)$r->revision+1,'ready'=>false,'fault'=>'pending_revision']);
                    $r=DB::table('xse_instances')->where('id',$r->id)->first();
                }
                // A disabled assignment cannot retain a stale ready flag when reactivated.
                if (!$r->desired) DB::table('xse_instances')->where('id',$r->id)->update(['desired'=>true,'ready'=>false,'fault'=>'pending']);
                $desiredIds[]=$r->id; $out[]=self::assignment($node,$r);
            }
        }
        $q=DB::table('xse_instances')->where('agent_id',$agent->id);
        if ($desiredIds) $q->whereNotIn('id',$desiredIds);
        $q->update(['desired'=>false,'ready'=>false]);
        return $out;
    }
    public static function unused(int $start,int $end,array $used): ?int
    { for($p=$start;$p<=$end;$p++) if (!isset($used[$p])) return $p; return null; }
}
