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
            foreach($out as $key=>$item){
                $view=NativeCapacity::view($item['scope_id'],$item['hot']);
                $item['archived']=max(0,$item['archived']-($view['reserve']['rows']??0));
                $out[$key]=$view+$item;
            }
        }
        return $out;
    }

    // Only final, charged reports may leave hot storage early. Ordinary
    // observational receipts keep the configured age floor even at 100%.
    public static function candidates(int $scope,int $cutoff,int $ordinary) {
        return DB::table('xse_native_receipts')->where('scope_id',$scope)->where('archived_at',0)
            ->where('received_at','<=',$cutoff)->whereNull('isolated_user_ids')
            ->where(fn($q)=>$q->where('charged',true)->orWhere('received_at','<=',$ordinary))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('xse_native_reconciliation as review')
                ->whereColumn('review.scope_id','xse_native_receipts.scope_id')
                ->whereColumn('review.report_id','xse_native_receipts.report_id')
                ->where('review.state','<>','settled'));
    }

    public static function archiveDue(int $scope,int $limit,array $expected): int {
        if(!NativeCapacity::enabled()||!($expected['automatic']??false))return 0;
        return self::move($scope,null,$limit,$expected);
    }

    // The manual and legacy API cannot request an emergency cutoff.
    public static function archive(int $scope,int $cutoff,int $limit=200,?array $expected=null): int {
        if($cutoff<1||$cutoff>time()-86400)
            throw new \InvalidArgumentException('Invalid archive age');
        return self::move($scope,$cutoff,$limit,$expected);
    }

    private static function move(int $scope,?int $cutoff,int $limit,?array $expected): int {
        if($scope<1||$limit<1||$limit>500)
            throw new \InvalidArgumentException('Invalid archive scope or batch');
        return DB::transaction(function()use($scope,$cutoff,$limit,$expected){
            self::requireTransactional(['xse_native_scopes','xse_native_receipts','xse_native_receipt_archive']);
            $v2=class_exists(NativeCapacity::class)&&NativeCapacity::enabled();
            // Serialize all V2 movers on the policy row before counting. A
            // concurrent writer can only raise occupancy, so the computed
            // age remains conservative. Hold the billing lock only for the
            // final locking read and atomic payload transfer.
            $guard=$v2?DB::table('xse_native_capacity')->where('scope_id',$scope)->lockForUpdate()->first():null;
            $lockScope=static function()use($scope){
                if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first())
                    throw new \DomainException('Unknown scope');
            };
            if(!$guard)$lockScope();
            $now=time();
            if($v2){
                $policy=NativeCapacity::policy($scope);
                if($expected!==null&&$expected!==$policy)return 0;
                $ordinary=$now-3600*$policy['retention_hours'];
                $ageLimit=min($ordinary,$cutoff??$ordinary);
                if($cutoff===null&&$policy['dynamic_retention']){
                    // Use the ordinary index range first. Only count occupancy
                    // when this batch actually needs younger receipts.
                    $old=self::candidates($scope,$ordinary,$ordinary)->orderBy('received_at')
                        ->orderBy('id')->limit($limit)->pluck('id');
                    if($old->count()<$limit){
                        $hot=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('archived_at',0)->count();
                        $ageLimit=$now-NativeCapacity::retention($hot,$policy);
                    }
                }
                $query=self::candidates($scope,$ageLimit,$ordinary);
            }else{
                if($cutoff===null)return 0;
                $query=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('archived_at',0)
                    ->where('received_at','<=',$cutoff);
            }
            if($guard)$lockScope();
            $rows=$query->orderBy('received_at')->orderBy('id')->limit($limit)->lockForUpdate()->get();
            foreach($rows as $r){
                if(!is_string($r->payload)||!hash_equals((string)$r->digest,hash('sha256',$r->payload)))
                    throw new \DomainException('Receipt payload digest mismatch');
                if($v2)self::effects($r);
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
            $a=NativeReceiptReserve::sidecars([(int)$r->id])->get($r->id);
            if(!$a||(int)$a->archived_at!==(int)$r->archived_at||$r->payload!=='')throw new \DomainException('Archived payload missing');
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
