<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class NativeCapacity
{
    public const MAX_HOT = 50000;
    private const TABLE = 'xse_native_capacity';
    private const DEFAULTS = [
        'mode'=>'recommend', 'limit'=>self::MAX_HOT, 'max_limit'=>self::MAX_HOT,
        'retention_hours'=>24, 'dynamic_retention'=>true, 'target'=>60, 'warning'=>70, 'trigger'=>85,
        'critical'=>90, 'protect'=>95, 'batch'=>50, 'automatic'=>true,
    ];

    public static function enabled(): bool {
        return function_exists('config') && filter_var(config('snell-extension.capacity_v2',false),FILTER_VALIDATE_BOOLEAN);
    }

    private static function row(int $id) {
        return DB::table(self::TABLE)->where('scope_id',$id);
    }

    public static function policy(int $id): array {
        $json=self::row($id)->value('policy');
        if($json===null)return self::DEFAULTS;
        $p=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        // Earlier lab policies may exceed the new ceiling. Keep the raw
        // policy and receipts intact. Never reopen admission above the cap.
        foreach(['limit','max_limit'] as $key)
            if(is_int($p[$key]??null))$p[$key]=min($p[$key],self::MAX_HOT);
        // Preserve deliberately extended retention on pre-H policies.
        if(!isset($p['dynamic_retention'])&&($p['retention_hours']??24)>24)$p['dynamic_retention']=false;
        return self::validate($p);
    }

    public static function validate(array $p): array {
        if(array_diff_key($p,self::DEFAULTS))throw new \InvalidArgumentException('Unknown option');
        $p+=self::DEFAULTS;
        foreach(self::DEFAULTS as $k=>$v)
            if(gettype($p[$k])!==gettype($v))throw new \InvalidArgumentException("Invalid $k");
        if(!in_array($p['mode'],['fixed','recommend','auto'],true)
            ||$p['limit']<10000||$p['limit']>$p['max_limit']||$p['max_limit']>self::MAX_HOT
            ||$p['batch']<1||$p['batch']>500||$p['retention_hours']<24||$p['retention_hours']>8760)
            throw new \InvalidArgumentException('Invalid capacity bounds');
        $prev=0;
        foreach(['target','warning','trigger','critical','protect'] as $k){
            if($p[$k]<=$prev||$p[$k]>=100)throw new \InvalidArgumentException('Invalid watermarks');
            $prev=$p[$k];
        }
        return $p;
    }

    public static function configure(int $id,array $patch): array {
        return DB::transaction(function()use($id,$patch){
            self::row($id)->lockForUpdate()->first();
            if(!DB::table('xse_native_scopes')->where('id',$id)->lockForUpdate()->first())
                throw new \InvalidArgumentException('Unknown scope');
            $p=self::validate($patch+self::policy($id));
            if(isset($patch['limit'])&&$p['limit']<self::hot($id))throw new \InvalidArgumentException('Limit below occupancy');
            DB::table(self::TABLE)->updateOrInsert(['scope_id'=>$id],['policy'=>json_encode($p),'next_at'=>0]);
            return $p;
        },3);
    }

    private static function hot(int $id): int {
        return DB::table('xse_native_receipts')->where('scope_id',$id)->where('archived_at',0)->count();
    }

    // Only called under the billing scope lock after duplicate detection.
    public static function full(int $id): bool {
        $p=self::policy($id);
        $hot=self::hot($id);
        // Wake on a transition, not on every admission under pressure.
        foreach(['warning','trigger','critical','protect'] as $key){
            if($hot*100<$p[$key]*$p['limit']&&($hot+1)*100>=$p[$key]*$p['limit']){
                self::signal($id);
                break;
            }
        }
        if($hot+1>=$p['limit'])self::signal($id);
        return $hot >= $p['limit'];
    }

    public static function signal(int $id): void {
        try { Cache::add("xse:capacity:wake:$id",1,120); } catch(\Throwable) {}
    }

    public static function tier(int $hot,array $p,bool $draining): array {
        $n=$hot*100/$p['limit'];
        $draining=$n>=$p['trigger']||($draining&&$n>$p['target']);
        [$level,$seconds,$budget]=match(true){
            $n>=100=>['full',15,2000],
            $n>=$p['protect']=>['protection',15,2000],
            $n>=$p['critical']=>['critical',30,2000],
            $n>=$p['trigger']=>['warning',60,2000],
            $n>=$p['warning']=>['notice',60,1000],
            $n>=$p['target']=>['normal',300,1000],
            default=>['normal',600,500],
        };
        return [$level,$draining?min(60,$seconds):$seconds,$draining?2000:$budget,$draining];
    }

    public static function retention(int $hot,array $p): int {
        $base=$p['retention_hours']*3600;
        if(!$p['dynamic_retention'])return $base;
        $n=$hot*100;
        $limit=$p['limit'];
        return match(true){
            $n>=100*$limit=>0,
            $n>=$p['protect']*$limit=>300,
            $n>=$p['critical']*$limit=>900,
            $n>=$p['trigger']*$limit=>3600,
            $n>=$p['warning']*$limit=>21600,
            $n>=$p['target']*$limit=>43200,
            default=>$base,
        };
    }

    private static function forecast(int $id,array $p,int $now): array {
        $hours=DB::table('xse_native_receipts')->where('scope_id',$id)
            ->whereBetween('received_at',[$now-86400,$now])
            ->selectRaw('FLOOR((? - received_at)/3600) as bucket, COUNT(*) as n',[$now])
            ->groupBy('bucket')->pluck('n','bucket')->all();
        $rate=(int)($hours[0]??0);
        $samples=array_values(array_replace(array_fill(0,24,0),$hours));
        sort($samples);
        $peak=max($rate,$samples[22]);
        $need=(int)ceil($peak*$p['retention_hours']*150/$p['target']);
        return ['rate_hour'=>$rate,'p95_hour'=>$samples[22],'sampled_at'=>$now,
            'recommended'=>$peak?min($p['max_limit'],max(10000,$need)):null,
            'over_budget'=>$need>$p['max_limit']];
    }

    private static function eta(int $hot,array $p,array $forecast): ?int {
        return $hot>=$p['limit']?0:(!empty($forecast['rate_hour'])?
            (int)ceil(($p['limit']-$hot)*3600/$forecast['rate_hour']):null);
    }

    public static function view(int $id,int $hot): array {
        $s=self::row($id)->first();
        $p=self::policy($id);
        $f=json_decode($s->forecast??'{}',true);
        $eligible=self::eligible($id,$p,$hot)->count();
        $reserve=NativeReceiptReserve::installed()?NativeReceiptReserve::usage($id):null;
        return ['reserve'=>$reserve,'limit'=>$p['limit'],'retention_seconds'=>self::retention($hot,$p),'policy'=>$p,'automatic'=>$p['automatic'],
            'level'=>self::tier($hot,$p,false)[0],'eligible'=>$eligible,
            'eta_seconds'=>self::eta($hot,$p,$f),'draining'=>(bool)($s->draining??false),
            'next_at'=>$s->next_at??0,'status'=>$s->status??'idle','failures'=>$s->failures??0,
            'alert'=>$s->alert??null,'jobs'=>json_decode($s->jobs??'[]',true)]+$f;
    }

    private static function eligible(int $id,array $p,int $hot) {
        $now=time();
        return NativeLedger::candidates($id,$now-self::retention($hot,$p),$now-3600*$p['retention_hours']);
    }

    // Shared cache leases limit parallel work. The DB scope lock remains
    // authoritative even if a worker dies or its cache lease expires.
    public static function tick(int $id): string {
        $lock=Cache::lock("xse:capacity:scope:$id",120);
        if(!$lock->get())return 'busy';
        try {
            $now=time();
            $s=self::row($id)->first();
            $wake=Cache::pull("xse:capacity:wake:$id");
            if(($s->next_at??0)>$now&&(!$wake||$s->failures||$s->status==='running'))return 'waiting';
            for($i=0;$i<2;$i++){
                $slot=Cache::lock("xse:capacity:slot:$i",120);
                if($slot->get()){
                    try { return self::run($id,$now,$s); }
                    finally { $slot->release(); }
                }
            }
            return 'busy';
        } finally { $lock->release(); }
    }

    private static function run(int $id,int $now,?object $s): string {
        $jobs=json_decode($s->jobs??'[]',true);
        if(($s->status??'')==='running'){
            array_unshift($jobs,['started_at'=>$s->next_at-120,'finished_at'=>$now,
                'status'=>'failed','error_code'=>'interrupted','moved'=>null,'before_hot'=>null,'after_hot'=>null]);
        }
        DB::table(self::TABLE)->updateOrInsert(['scope_id'=>$id],['status'=>'running','next_at'=>$now+120]);
        $before=$after=$moved=$failures=$drained=0;
        $error=$alert=null;
        $drain=(bool)($s->draining??false);
        $f=json_decode($s->forecast??'{}',true);
        try {
            $p=self::policy($id);
            $before=$after=self::hot($id);
            [$level,$delay,$budget,$drain]=self::tier($before,$p,$drain);
            if(($f['sampled_at']??0)<=$now-300||$level!=='normal'||$before===0)
                $f=self::forecast($id,$p,$now);
            $target=(int)floor($p['limit']*$p['target']/100);
            if($drain)$budget=min($budget,$before-$target);
            if(!$before)$budget=0;
            $status=$p['automatic']?'idle':'disabled';
            if($p['automatic']&&NativeReceiptReserve::installed()){
                // Separate transactions: a failed migration of sidecars
                // never cancels or resubmits an acknowledged debit.
                for($batch=0;$batch<10&&time()-$now<5;$batch++){
                    $n=NativeReceiptReserve::drain($id);
                    $drained+=$n;
                    if($n<50)break;
                }
            }
            while($p['automatic']&&$moved<$budget&&time()-$now<10){
                $size=min($budget-$moved,$p['batch']);
                $count=NativeLedger::archiveDue($id,$size,$p);
                $moved+=$count;
                if($count<$size)break;
                // Leave a writer window after every commit. Never sleep with a scope lock.
                usleep(50000);
            }
            $after=self::hot($id);
            [$level,$delay,,$drain]=self::tier($after,$p,$drain);
            if($level!=='normal')$alert=$level;
            if($p['automatic']){
                $status=($moved||$drained)?'archived':'idle';
                if($drain&&!self::eligible($id,$p,$after)->exists()){
                    $status='no_eligible';
                    $alert=$level.'_no_eligible';
                    if($p['mode']==='auto'&&$after*100>=$p['protect']*$p['limit']&&$p['limit']<$p['max_limit']){
                        $next=min($p['max_limit'],(int)ceil($p['limit']*1.25));
                        DB::transaction(function()use($id,$p,$next){
                            self::row($id)->lockForUpdate()->first();
                            if(self::policy($id)===$p)self::configure($id,['limit'=>$next]);
                        });
                    }
                }
            }
            if(NativeReceiptReserve::installed()&&NativeReceiptReserve::usage($id)['rows']>0){
                $alert='reserve_active';
                $delay=min($delay,15);
            }
            $eta=self::eta($after,$p,$f);
            if(!$alert&&($f['over_budget']??false))$alert='forecast_over_limit';
            if(!$alert&&$eta!==null&&$eta<=3600)$alert='eta_under_hour';
        } catch(\Throwable $e){
            $status='failed';
            $alert='archive_failed';
            $error=$e instanceof \DomainException?'integrity':'storage_or_policy';
            $failures=min(20,1+($s->failures??0));
            $delay=min(300,15*(2**min(5,$failures-1)));
            $after=null;
        }
        $end=time();
        array_unshift($jobs,['started_at'=>$now,'finished_at'=>$end,'status'=>$status,'moved'=>$moved,'reserve_drained'=>$drained,
            'retention_seconds'=>isset($p)?self::retention($before,$p):null,
            'before_hot'=>$before,'after_hot'=>$after,'error_code'=>$error]);
        $notify=$alert&&($alert!==($s->alert??null)||$now-($s->alert_at??0)>=900);
        self::row($id)->update(['status'=>$status,'failures'=>$failures,'draining'=>$drain,
            'forecast'=>json_encode($f),'next_at'=>$now+$delay,'jobs'=>json_encode(array_slice($jobs,0,32)),
            'alert'=>$alert,'alert_at'=>$notify?$now:($s->alert_at??0)]);
        if($notify)error_log("Snell capacity scope=$id alert=$alert");
        return $status;
    }
}
