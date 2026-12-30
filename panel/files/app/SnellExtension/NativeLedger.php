<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

final class NativeLedger
{
    public static function requireTransactional(array $tables): void {
        $driver=DB::connection()->getDriverName();
        if($driver==='sqlite')return;
        if($driver!=='mysql')throw new \DomainException('Unsupported ledger database');
        $params=implode(',',array_fill(0,count($tables),'?'));
        $rows=DB::select("SELECT TABLE_NAME AS table_name, ENGINE AS engine_name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($params)",$tables);
        if(count($rows)!==count($tables))throw new \DomainException('Ledger tables missing');
        foreach($rows as $row)if(strcasecmp((string)$row->engine_name,'InnoDB')!==0)throw new \DomainException('Ledger requires InnoDB tables');
    }

    /** Raw report digest remains wire-compatible. Effects are a second
     * immutable evidence document, retained even when raw payload archives. */
    public static function effects(object $receipt): ?array {
        $body=$receipt->settlement_effects??null;$digest=$receipt->settlement_effects_digest??null;
        if($body===null&&$digest===null)return null;
        if(!is_string($body)||!is_string($digest)||!hash_equals($digest,hash('sha256',$body)))
            throw new \DomainException('Settlement effects digest mismatch');
        return json_decode($body,true,512,JSON_THROW_ON_ERROR);
    }

    public static function level(int $hot): string {
        $n=$hot*100;$max=NativeReceipt::MAX_RECEIPTS;
        return match(true){
            $n>=100*$max=>'full',$n>=90*$max=>'critical',$n>=85*$max=>'warning',
            $n>=70*$max=>'notice',default=>'normal',
        };
    }

    private static function automatic(): bool {
        return filter_var(config('snell-extension.native_capacity_archive',true),FILTER_VALIDATE_BOOLEAN);
    }

    // Called after authenticated Machine inventory commits, including when
    // all children are stopped. Never make admission depend on cache or maintenance.
    public static function heartbeat(int $scope,array $nodes,mixed $faults): void {
        try {
            $cache=\Illuminate\Support\Facades\Cache::class;
            $now=time();$values=[];
            if(is_array($faults)&&count($faults)<=1000)foreach($faults as $fault){
                $id=$fault['node_id']??null;$code=$fault['reason']??null;
                if(is_int($id)&&in_array($id,$nodes,true)&&in_array($code,
                    ['capacity_507','retry','retry_limit','unsafe_checkpoint','settlement_rejected','isolated'],true))
                    $values[$id]=['reason'=>$code,'observed_at'=>$now];
            }
            $cache::put("xse:machine-faults:$scope",$values,75);
            if(class_exists(NativeCapacity::class)&&NativeCapacity::enabled()){
                if(in_array('capacity_507',array_column($values,'reason'),true))NativeCapacity::signal($scope);
                return;
            }
            if(!self::automatic()||!$cache::add("xse:capacity-check:$scope",1,60))return;
            $hot=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('archived_at',0)->count();
            if(in_array(self::level($hot),['warning','critical','full'],true))
                self::archive($scope,$now-86400,200);
        }catch(\Throwable $e){
            error_log("Snell capacity maintenance failed scope=$scope");
        }
    }

    public static function fault(int $scope,int $node): ?array {
        try {
            return \Illuminate\Support\Facades\Cache::get("xse:machine-faults:$scope",[])[$node]??null;
        }catch(\Throwable $e){return null;}
    }

    public static function capacity(array $scopes): array {
        if(!$scopes)return [];
        $out=[];
        $stats=DB::table('xse_native_receipts')->whereIn('scope_id',$scopes)->groupBy('scope_id')
            ->selectRaw('scope_id, COUNT(*) AS total, SUM(CASE WHEN archived_at=0 THEN 1 ELSE 0 END) AS hot,
                SUM(CASE WHEN archived_at=0 AND received_at<=? THEN 1 ELSE 0 END) AS eligible,
                MAX(archived_at) AS latest',[time()-86400])->get()->keyBy('scope_id');
        foreach(DB::table('xse_native_scopes')->whereIn('id',$scopes)->get(['id','name','native_machine_id','last_seen']) as $s){
            $r=$stats->get($s->id);$hot=(int)($r->hot??0);
            $out[]=['scope_id'=>(int)$s->id,'name'=>$s->name,'hot'=>$hot,'limit'=>NativeReceipt::MAX_RECEIPTS,
                'level'=>self::level($hot),'eligible'=>(int)($r->eligible??0),'archived'=>(int)($r->total??0)-$hot,
                'latest'=>(int)($r->latest??0),'automatic'=>self::automatic()&&$s->native_machine_id>0,
                'last_seen'=>(int)$s->last_seen];
        }
        if(class_exists(NativeCapacity::class)&&NativeCapacity::enabled()){
            foreach($out as $key=>$item)$out[$key]=NativeCapacity::view($item['scope_id'],$item['hot'])+$item;
        }
        return $out;
    }

    // Same lock as receipt writers. Keep the original unique identity
    // and digest forever; only move the payload to the archive.
    public static function archive(int $scope,int $cutoff,int $limit=200,?array $expected=null): int {
        if($scope<1||$cutoff<1||$cutoff>time()-86400||$limit<1||$limit>500)
            throw new \InvalidArgumentException('Invalid archive scope, age or batch');
        return DB::transaction(function()use($scope,$cutoff,$limit,$expected){
            self::requireTransactional(['xse_native_scopes','xse_native_receipts','xse_native_receipt_archive']);
            if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first())
                throw new \DomainException('Unknown scope');
            $v2=class_exists(NativeCapacity::class)&&NativeCapacity::enabled();
            if($v2){
                $policy=NativeCapacity::policy($scope);
                if($expected!==null&&$expected!==$policy)return 0;
                $cutoff=min($cutoff,time()-3600*$policy['retention_hours']);
            }
            $rows=DB::table('xse_native_receipts')->when($v2,fn($q)=>$q->whereNull('isolated_user_ids'))->where('scope_id',$scope)->where('archived_at',0)
                ->where('received_at','<=',$cutoff)->orderBy('received_at')->orderBy('id')->limit($limit)->lockForUpdate()->get();
            $now=time();
            foreach($rows as $r){
                if(!is_string($r->payload)||!hash_equals((string)$r->digest,hash('sha256',$r->payload)))
                    throw new \DomainException('Receipt payload digest mismatch');
                $archive[]=['receipt_id'=>$r->id,'payload'=>$r->payload,'archived_at'=>$now];
            }
            if($rows->count()){
                DB::table('xse_native_receipt_archive')->insert($archive);
                $n=DB::table('xse_native_receipts')->whereIn('id',$rows->pluck('id'))->where('archived_at',0)
                    ->update(['payload'=>'','archived_at'=>$now]);
                if($n!==$rows->count())throw new \DomainException('Archive write mismatch');
            }
            return $rows->count();
        },3);
    }

    // Bounded scheduled sweep; the oldest eligible scopes are selected first.
    // Each scope has its own atomic archive transaction. Never delete identity.
    public static function archiveSweep(int $cutoff,int $limit=200): int {
        if($cutoff<1||$cutoff>time()-86400||$limit<1||$limit>500)
            throw new \InvalidArgumentException('Invalid archive age or batch');
        $scopes=DB::table('xse_native_receipts')->where('archived_at',0)
            ->where('received_at','<=',$cutoff)->groupBy('scope_id')
            ->orderByRaw('MIN(received_at) ASC')->orderBy('scope_id')->limit($limit)
            ->pluck('scope_id');
        $total=0;
        foreach($scopes as $scope){
            if($total>=$limit)break;
            $total+=self::archive((int)$scope,$cutoff,$limit-$total);
        }
        return $total;
    }

    /** Caller holds the scope lock. An ACK must also match the stored raw evidence. */
    public static function verifiedPayload(object $r): string {
        $payload=$r->payload;
        if((int)$r->archived_at>0){
            $a=DB::table('xse_native_receipt_archive')->where('receipt_id',$r->id)->first();
            if(!$a)throw new \DomainException('Archived payload missing');
            $payload=$a->payload;
        }
        if(!is_string($payload)||!hash_equals((string)$r->digest,hash('sha256',$payload)))throw new \DomainException('Receipt payload digest mismatch');
        return $payload;
    }

    public static function detail(int $scope,string $report): array {
        if($scope<1||!preg_match('/^[a-f0-9]{32}$/D',$report))throw new \InvalidArgumentException('Invalid receipt identity');
        return DB::transaction(function()use($scope,$report){
            if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first())throw new \DomainException('Unknown scope');
            $r=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('report_id',$report)->first();
            if(!$r)throw new \DomainException('Unknown receipt');
            $payload=self::verifiedPayload($r);
            return ['scope_id'=>$scope,'node_id'=>(int)$r->node_id,'report_id'=>$report,'digest'=>$r->digest,
                'charged'=>(bool)$r->charged,'isolated_users'=>isset($r->isolated_user_ids)?NativeReconciliation::isolatedUsersLocked($scope,(int)$r->node_id,$report,$r->digest,$payload):null,'received_at'=>(int)$r->received_at,'archived_at'=>(int)$r->archived_at,
                'rows'=>json_decode($payload,true,512,JSON_THROW_ON_ERROR),'settlement_effects'=>self::effects($r)];
        });
    }
}
