<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * Bounded, read-only admin traffic view. Receipt evidence remains authoritative;
 * native daily rows are used only as an independent node-level comparison.
 */
final class NativeTrafficReport
{
    private const MAX_NODES=64;
    private const MAX_RECEIPTS=20000;
    private const MAX_DECISIONS=5000;
    private const MAX_EVIDENCE_RECORDS=50000;
    private const MAX_EVIDENCE_BYTES=134217728;

    private static function add(int $a,int $b): int {
        if($a<0||$b<0||$a>PHP_INT_MAX-$b)throw new \DomainException('Traffic aggregate overflow');
        return $a+$b;
    }

    private static function date(string $value,\DateTimeZone $tz): \DateTimeImmutable {
        if(!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])-([0-2][0-9]|3[01])$/D',$value))
            throw new \InvalidArgumentException('Invalid traffic date');
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,$tz);
        $errors=\DateTimeImmutable::getLastErrors();
        if(!$d||($errors!==false&&($errors['warning_count']||$errors['error_count']))||$d->format('Y-m-d')!==$value)
            throw new \InvalidArgumentException('Invalid traffic date');
        return $d;
    }

    private static function user(?int $uid,?string $email): ?int {
        if($uid!==null&&$uid<1)throw new \InvalidArgumentException('Invalid user selector');
        $emailId=null;
        if($email!==null){
            if($email===''||strlen($email)>255||filter_var($email,FILTER_VALIDATE_EMAIL)===false)
                throw new \InvalidArgumentException('Invalid user email');
            foreach(DB::table('v2_user')->where('email',$email)->limit(2)->get(['id','email']) as $row){
                // Database collations may be case-insensitive; the selector contract is exact.
                if(is_string($row->email)&&hash_equals($email,$row->email)){$emailId=(int)$row->id;break;}
            }
            if($emailId===null)abort(404,'User not found');
        }
        if($uid!==null){
            abort_unless(DB::table('v2_user')->where('id',$uid)->exists(),404,'User not found');
            abort_if($emailId!==null&&$emailId!==$uid,422,'Conflicting user selectors');
        }
        return $uid??$emailId;
    }

    private static function day(): array {
        return ['raw_upload'=>0,'raw_download'=>0,'weighted_upload'=>0,'weighted_download'=>0,
            'expected_upload'=>0,'expected_download'=>0,'native_upload'=>0,'native_download'=>0,
            'receipt_count'=>0,'review_decisions'=>0,'_weighted_known'=>true,'_complete'=>true,'_error'=>''];
    }

    private static function mark(array &$day,string $error): void {
        $day['_complete']=false;if($day['_error']==='')$day['_error']=$error;
    }

    private static function payload(object $receipt,array $archives): ?string {
        $body=(int)$receipt->archived_at>0?($archives[(int)$receipt->id]??null):$receipt->payload;
        return is_string($body)?$body:null;
    }

    private static function grantIds(array $receipts,array $archives): array {
        $ids=[];
        foreach($receipts as $r){
            $body=self::payload($r,$archives);
            if($body===null||!is_string($r->digest)||!hash_equals($r->digest,hash('sha256',$body)))continue;
            try{$rows=json_decode($body,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $e){continue;}
            if(!is_array($rows))continue;
            foreach($rows as $row)if(is_array($row)&&is_string($row['grant_id']??null)&&
                preg_match('/^[a-f0-9]{64}$/D',$row['grant_id']))$ids[$row['grant_id']]=true;
        }
        return array_keys($ids);
    }

    /** Load payload sidecars and grants for one bounded receipt batch. */
    private static function evidenceData(array $receipts,array $extraGrantIds=[]): array {
        $byId=[];$archivedIds=[];
        foreach($receipts as $r){$byId[(int)$r->id]=$r;if((int)$r->archived_at>0)$archivedIds[]=(int)$r->id;}
        $archives=[];
        foreach(array_chunk($archivedIds,500) as $chunk){
            foreach(DB::table('xse_native_receipt_archive')->whereIn('receipt_id',$chunk)->get(['receipt_id','payload','archived_at']) as $a){
                $r=$byId[(int)$a->receipt_id]??null;
                if($r&&(int)$a->archived_at===(int)$r->archived_at)$archives[(int)$a->receipt_id]=$a->payload;
            }
        }
        $ids=array_values(array_unique(array_merge(self::grantIds($receipts,$archives),$extraGrantIds)));$grants=[];
        foreach(array_chunk($ids,500) as $chunk){
            foreach(DB::table('xse_native_billing_grants')->whereIn('grant_id',$chunk)
                ->get(['grant_id','scope_id','node_id','user_id','rate_units','settlement_policy_hash']) as $g)$grants[$g->grant_id]=$g;
        }
        return [$archives,$grants];
    }

    public static function inspect(array $input): array {
        $tz=new \DateTimeZone(date_default_timezone_get());
        $from=self::date((string)$input['from'],$tz);$to=self::date((string)$input['to'],$tz);
        $days=(int)$from->diff($to)->format('%r%a')+1;
        if($days<1||$days>31)throw new \InvalidArgumentException('Traffic range must be 1 to 31 days');
        $start=$from->getTimestamp();$end=$to->modify('+1 day')->getTimestamp();
        $uid=self::user(isset($input['uid'])?(int)$input['uid']:null,$input['email']??null);

        $bindings=DB::table('xse_native_nodes as b')->join('xse_native_scopes as s','s.id','=','b.scope_id')
            ->join('v2_server as n','n.id','=','b.node_id')->where('n.type','snell');
        if(isset($input['scope_id']))$bindings->where('b.scope_id',(int)$input['scope_id']);
        if(isset($input['node_id']))$bindings->where('b.node_id',(int)$input['node_id']);
        $bindings=$bindings->orderBy('b.scope_id')->orderBy('b.node_id')->limit(self::MAX_NODES+1)
            ->get(['b.scope_id','b.node_id','s.name as scope_name','n.name as node_name','n.rate as configured_rate']);
        abort_if($bindings->count()>self::MAX_NODES,422,'Narrow the scope or node selector');
        if((isset($input['scope_id'])||isset($input['node_id']))&&$bindings->isEmpty())abort(404,'Snell node not found');

        $state=[];$nodeIds=[];$scopeNodes=[];
        foreach($bindings as $b){
            $node=(int)$b->node_id;$scope=(int)$b->scope_id;$nodeIds[]=$node;$scopeNodes[$scope][]=$node;
            $calendar=[];
            for($d=$from;$d<=$to;$d=$d->modify('+1 day'))$calendar[$d->format('Y-m-d')]=self::day();
            $state[$node]=['scope_id'=>$scope,'scope_name'=>(string)$b->scope_name,'node_id'=>$node,
                'node_name'=>(string)$b->node_name,'configured_rate'=>(string)$b->configured_rate,
                'days'=>$calendar,'rates'=>[],'pending'=>0,'counts'=>['total'=>0,'charged_full'=>0,
                    'charged_partial'=>0,'isolated_only'=>0,'observational'=>0,'archived'=>0],
                'review_decisions'=>0,'review_waived'=>0,'incomplete'=>false,'error'=>''];
        }
        if(!$nodeIds)return self::empty($input,$uid,$from,$to,$start,$end,$days);

        // node_id + received_at is indexed; the +1 row makes truncation explicit.
        $receiptIds=DB::table('xse_native_receipts')->whereIn('node_id',$nodeIds)
            ->where('received_at','>=',$start)->where('received_at','<',$end)
            ->orderBy('id')->limit(self::MAX_RECEIPTS+1)->pluck('id')->map(fn($id)=>(int)$id)->all();
        $receiptTruncated=count($receiptIds)>self::MAX_RECEIPTS;
        if($receiptTruncated)array_pop($receiptIds);

        $decisionQuery=DB::table('xse_native_reconciliation_decisions')->whereIn('node_id',$nodeIds)
            ->where(function($q)use($start,$end){
                $q->where(fn($x)=>$x->where('record_day','>=',$start)->where('record_day','<',$end))
                    ->orWhere(fn($x)=>$x->where('action','waive')->where('decided_at','>=',$start)->where('decided_at','<',$end));
            });
        $decisions=$decisionQuery->orderBy('id')->limit(self::MAX_DECISIONS+1)->get()->all();
        $decisionTruncated=count($decisions)>self::MAX_DECISIONS;
        if($decisionTruncated)array_pop($decisions);

        $audit=new NativeBillingAudit(self::MAX_EVIDENCE_RECORDS,self::MAX_EVIDENCE_BYTES);
        foreach(array_chunk($receiptIds,500) as $ids){
            $receiptRows=DB::table('xse_native_receipts')->whereIn('id',$ids)->orderBy('id')->get()->all();
            [$archives,$grants]=self::evidenceData($receiptRows);
            foreach($receiptRows as $r){
                $node=(int)$r->node_id;$scope=(int)$r->scope_id;$date=date('Y-m-d',(int)$r->received_at);
                if(!isset($state[$node]))throw new \DomainException('Unknown receipt node');
                if($state[$node]['scope_id']!==$scope||!isset($state[$node]['days'][$date])){
                    self::incomplete($state[$node],'receipt_identity_invalid');continue;
                }
                $day=&$state[$node]['days'][$date];
                try{
                    $e=$audit->reportingReceipt($r,$grants,$archives);$day['receipt_count']++;
                    $day['expected_upload']=self::add($day['expected_upload'],$e['upload']);
                    $day['expected_download']=self::add($day['expected_download'],$e['download']);
                    $state[$node]['counts']['total']++;$state[$node]['counts'][$e['kind']]++;
                    if($e['archived'])$state[$node]['counts']['archived']++;
                    foreach($e['traffic_rows'] as $traffic){
                        if($uid!==null&&$traffic['user_id']!==$uid)continue;
                        self::traffic($day,$state[$node],$traffic);
                    }
                }catch(\DomainException|\InvalidArgumentException|\JsonException|\TypeError|\OverflowException $e){
                    self::mark($day,$e instanceof \OverflowException?'evidence_budget_exhausted':'receipt_evidence_invalid');
                    self::incomplete($state[$node],$day['_error']);
                }
                unset($day);
            }
        }
        foreach(array_chunk($decisions,200) as $decisionBatch){
            $receiptCache=[];$wanted=[];$decisionGrantIds=[];
            foreach($decisionBatch as $v){
                $wanted[(int)$v->scope_id][$v->report_id]=true;
                if(is_string($v->grant_id??null))$decisionGrantIds[]=$v->grant_id;
            }
            foreach($wanted as $scope=>$reports){
                foreach(DB::table('xse_native_receipts')->where('scope_id',$scope)->whereIn('report_id',array_keys($reports))->get() as $r)
                    $receiptCache[(int)$r->scope_id.':'.$r->report_id]=$r;
            }
            [$decisionArchives,$decisionGrants]=self::evidenceData(array_values($receiptCache),$decisionGrantIds);
            foreach($decisionBatch as $v){
                $node=(int)$v->node_id;$date=$v->action==='waive'?date('Y-m-d',(int)$v->decided_at):date('Y-m-d',(int)$v->record_day);
                if(!isset($state[$node]))throw new \DomainException('Unknown review node');
                if($state[$node]['scope_id']!==(int)$v->scope_id||!isset($state[$node]['days'][$date])){
                    self::incomplete($state[$node],'review_identity_invalid');continue;
                }
                $day=&$state[$node]['days'][$date];
                try{
                    $traffic=$audit->reportingReview($v,$receiptCache,$decisionGrants,$decisionArchives);
                    $day['review_decisions']++;$state[$node]['review_decisions']++;
                    if($traffic['waived'])$state[$node]['review_waived']++;
                    else{
                        $day['expected_upload']=self::add($day['expected_upload'],$traffic['raw_upload']);
                        $day['expected_download']=self::add($day['expected_download'],$traffic['raw_download']);
                        if($uid===null||$traffic['user_id']===$uid)self::traffic($day,$state[$node],$traffic);
                    }
                }catch(\DomainException|\InvalidArgumentException|\JsonException|\TypeError|\OverflowException $e){
                    self::mark($day,$e instanceof \OverflowException?'evidence_budget_exhausted':'historical_evidence_invalid');
                    self::incomplete($state[$node],$day['_error']);
                }
                unset($day);
            }
        }

        $nativeLimit=self::MAX_NODES*31;
        $native=DB::table('v2_stat_server')->whereIn('server_id',$nodeIds)->where('server_type','snell')
            ->where('record_type','d')->where('record_at','>=',$start)->where('record_at','<',$end)
            ->limit($nativeLimit+1)->get(['server_id','record_at','u','d']);
        $nativeTruncated=$native->count()>$nativeLimit;
        foreach($native->take($nativeLimit) as $row){
            $node=(int)$row->server_id;$date=date('Y-m-d',(int)$row->record_at);
            if(!isset($state[$node]['days'][$date])||(int)$row->record_at!==strtotime($date)||(int)$row->u<0||(int)$row->d<0){
                if(isset($state[$node]))self::incomplete($state[$node],'native_daily_evidence_invalid');continue;
            }
            $day=&$state[$node]['days'][$date];
            if($day['native_upload']!==0||$day['native_download']!==0)self::mark($day,'native_daily_evidence_invalid');
            else{$day['native_upload']=(int)$row->u;$day['native_download']=(int)$row->d;}
            unset($day);
        }

        foreach($scopeNodes as $scope=>$ids){
            foreach(DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('state','pending')
                ->whereIn('node_id',$ids)->selectRaw('node_id, COUNT(*) AS aggregate')->groupBy('node_id')->get() as $p)
                if(isset($state[(int)$p->node_id]))$state[(int)$p->node_id]['pending']=(int)$p->aggregate;
        }
        if($receiptTruncated||$decisionTruncated||$nativeTruncated){
            $why=$receiptTruncated?'receipt_limit_exceeded':($decisionTruncated?'historical_limit_exceeded':'native_daily_limit_exceeded');
            foreach($state as &$node){self::incomplete($node,$why);foreach($node['days'] as &$day)self::mark($day,$why);unset($day);}unset($node);
        }
        $result=self::finish($input,$uid,$from,$to,$start,$end,$days,$state,count($receiptIds),count($decisions),
            $receiptTruncated,$decisionTruncated,$nativeTruncated);
        $result['capacity']=NativeLedger::capacity(array_keys($scopeNodes));
        if($uid!==null){
            $all=DB::table('v2_stat_user')->where('user_id',$uid)->where('record_type','d')
                ->where('record_at','>=',$start)->where('record_at','<',$end)
                ->selectRaw('COALESCE(SUM(u),0) AS upload, COALESCE(SUM(d),0) AS download')->first();
            $result['summary']['all_protocol_upload']=(int)($all->upload??0);
            $result['summary']['all_protocol_download']=(int)($all->download??0);
        }
        return $result;
    }

    private static function traffic(array &$day,array &$node,array $traffic): void {
        $day['raw_upload']=self::add($day['raw_upload'],$traffic['raw_upload']);
        $day['raw_download']=self::add($day['raw_download'],$traffic['raw_download']);
        if($traffic['weighted_known']){
            $day['weighted_upload']=self::add($day['weighted_upload'],$traffic['weighted_upload']);
            $day['weighted_download']=self::add($day['weighted_download'],$traffic['weighted_download']);
        }else $day['_weighted_known']=false;
        $node['rates'][(int)$traffic['rate_units']]=true;
    }

    private static function incomplete(array &$node,string $error): void {
        $node['incomplete']=true;if($node['error']==='')$node['error']=$error;
    }

    private static function empty(array $input,?int $uid,\DateTimeImmutable $from,\DateTimeImmutable $to,int $start,int $end,int $days): array {
        return self::finish($input,$uid,$from,$to,$start,$end,$days,[],0,0,false,false,false);
    }

    private static function finish(array $input,?int $uid,\DateTimeImmutable $from,\DateTimeImmutable $to,int $start,int $end,
        int $days,array $state,int $receiptCount,int $decisionCount,bool $receiptTruncated,bool $decisionTruncated,bool $nativeTruncated): array {
        $nodes=[];$summary=['raw_upload'=>0,'raw_download'=>0,'weighted_upload'=>0,'weighted_download'=>0,
            'today_raw_upload'=>0,'today_raw_download'=>0,'pending_reconciliation'=>0,'receipts'=>0,
            'review_decisions'=>0,'status'=>'balanced'];
        $summaryWeighted=true;$today=date('Y-m-d');
        foreach($state as $node){
            $out=$node;unset($out['incomplete'],$out['error']);$out['days']=[];
            $rawU=0;$rawD=0;$weightedU=0;$weightedD=0;$weightedKnown=true;$status=$node['incomplete']?'incomplete':'balanced';
            foreach($node['days'] as $date=>$day){
                $rawU=self::add($rawU,$day['raw_upload']);$rawD=self::add($rawD,$day['raw_download']);
                $weightedU=self::add($weightedU,$day['weighted_upload']);$weightedD=self::add($weightedD,$day['weighted_download']);
                if(!$day['_weighted_known'])$weightedKnown=false;
                $complete=$day['_complete']&&!$node['incomplete'];
                $du=$complete?$day['native_upload']-$day['expected_upload']:null;
                $dd=$complete?$day['native_download']-$day['expected_download']:null;
                $auditStatus=!$complete?'unknown':(($du||$dd)?'mismatch':'balanced');
                if($auditStatus==='mismatch'&&$status==='balanced')$status='mismatch';
                if($auditStatus==='unknown')$status='incomplete';
                $out['days'][]=['date'=>$date,'raw_upload'=>$day['raw_upload'],'raw_download'=>$day['raw_download'],
                    'weighted_upload'=>$day['_weighted_known']?$day['weighted_upload']:null,
                    'weighted_download'=>$day['_weighted_known']?$day['weighted_download']:null,
                    'native_upload'=>$day['native_upload'],'native_download'=>$day['native_download'],
                    'expected_upload'=>$day['expected_upload'],'expected_download'=>$day['expected_download'],
                    'difference_upload'=>$du,'difference_download'=>$dd,'audit_status'=>$auditStatus,
                    'evidence_complete'=>$complete,'evidence_error'=>$complete?'':($day['_error']?:$node['error']),
                    'receipt_count'=>$day['receipt_count'],'review_decisions'=>$day['review_decisions']];
                if($date===$today){$summary['today_raw_upload']=self::add($summary['today_raw_upload'],$day['raw_upload']);
                    $summary['today_raw_download']=self::add($summary['today_raw_download'],$day['raw_download']);}
            }
            $rates=array_keys($node['rates']);sort($rates,SORT_NUMERIC);
            $out['rates']=array_map(fn($u)=>['rate_units'=>$u,'rate'=>sprintf('%d.%02d',intdiv($u,100),$u%100)],$rates);
            $out['raw_upload']=$rawU;$out['raw_download']=$rawD;
            $out['weighted_upload']=$weightedKnown?$weightedU:null;$out['weighted_download']=$weightedKnown?$weightedD:null;
            $out['legacy_weighted_unknown']=!$weightedKnown;$out['pending_reconciliation']=$node['pending'];
            $out['receipt_counts']=$node['counts'];$out['status']=$status;
            $out['evidence_error']=$status==='incomplete'?$node['error']:'';
            unset($out['pending'],$out['counts']);$nodes[]=$out;
            $summary['raw_upload']=self::add($summary['raw_upload'],$rawU);$summary['raw_download']=self::add($summary['raw_download'],$rawD);
            $summary['weighted_upload']=self::add($summary['weighted_upload'],$weightedU);
            $summary['weighted_download']=self::add($summary['weighted_download'],$weightedD);
            $summary['pending_reconciliation']+= $node['pending'];$summary['receipts']+= $node['counts']['total'];
            $summary['review_decisions']+= $node['review_decisions'];if(!$weightedKnown)$summaryWeighted=false;
            if($status==='incomplete')$summary['status']='incomplete';
            elseif($status==='mismatch'&&$summary['status']!=='incomplete')$summary['status']='mismatch';
        }
        if(!$summaryWeighted){$summary['weighted_upload']=null;$summary['weighted_download']=null;}
        return ['dashboard'=>1,'timezone'=>date_default_timezone_get(),
            'period'=>['from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d'),'start'=>$start,'end'=>$end,'days'=>$days],
            'filters'=>['scope_id'=>isset($input['scope_id'])?(int)$input['scope_id']:null,
                'node_id'=>isset($input['node_id'])?(int)$input['node_id']:null,'user_id'=>$uid],
            'audit_scope'=>'selected_nodes_all_users','today'=>date('Y-m-d'),'summary'=>$summary,'nodes'=>$nodes,
            'limits'=>['max_days'=>31,'max_nodes'=>self::MAX_NODES,'max_receipts'=>self::MAX_RECEIPTS,
                'max_historical_decisions'=>self::MAX_DECISIONS,'max_evidence_bytes'=>self::MAX_EVIDENCE_BYTES,
                'receipts_read'=>$receiptCount,'historical_decisions_read'=>$decisionCount,
                'receipt_limit_exceeded'=>$receiptTruncated,'historical_limit_exceeded'=>$decisionTruncated,
                'native_daily_limit_exceeded'=>$nativeTruncated,'pending_counts'=>'selected scope/node, all dates and users',
                'weighted_legacy'=>'unknown when immutable per-report remainder effects do not exist',
                'receipt_day'=>'panel-local received day; historical decisions use record_day'],
        ];
    }
}
