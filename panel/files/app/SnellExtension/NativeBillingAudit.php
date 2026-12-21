<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/** Read-only evidence comparison. Caller holds the authenticated scope lock.
 * Node counters are transformed, unweighted bytes; user quota is not audited here.
 * No plugin execution, receipt replay, balance mutation or recovery release.
 */
final class NativeBillingAudit
{
    private const MAX_RECORDS=10000;
    private const MAX_BYTES=33554432;
    private int $records=0;
    private int $bytes=0;
    private int $maxRecords;
    private int $maxBytes;

    public function __construct(int $maxRecords=self::MAX_RECORDS,int $maxBytes=self::MAX_BYTES) {
        if($maxRecords<1||$maxBytes<1)throw new \InvalidArgumentException('Invalid billing audit budget');
        $this->maxRecords=$maxRecords;$this->maxBytes=$maxBytes;
    }

    private static function require(bool $ok): void {
        if(!$ok)throw new \DomainException('Invalid or missing billing evidence');
    }
    private static function number(mixed $v): int {
        if(is_int($v)&&$v>=0)return $v;
        if(is_string($v)&&preg_match('/^(0|[1-9][0-9]*)$/D',$v)&&
            strlen($v)<=strlen((string)PHP_INT_MAX)&&(string)(int)$v===$v)return (int)$v;
        throw new \DomainException('Invalid or overflowing billing integer');
    }
    private static function delta(mixed $v): int {
        self::require(is_int($v)&&$v>=0&&$v<=NativeReceipt::MAX_DELTA);
        return $v;
    }
    private static function add(int $a,int $b): int {
        self::require($a>=0&&$b>=0&&$a<=PHP_INT_MAX-$b);
        return $a+$b;
    }
    private function chargeBudget(string $body=''): void {
        $this->records++;
        $this->bytes+=strlen($body);
        if($this->records>$this->maxRecords||$this->bytes>$this->maxBytes)
            throw new \OverflowException('Billing audit scan budget exhausted');
    }
    private function scan($q): \Generator {
        $after=0;
        while(true){
            $rows=(clone $q)->where('id','>',$after)->orderBy('id')->limit(20)->get();
            foreach($rows as $r){$this->chargeBudget();$after=(int)$r->id;yield $r;}
            if($rows->count()<20)return;
        }
    }
    private static function receipt(int $scope,string $id): ?object {
        return DB::table('xse_native_receipts')->where('scope_id',$scope)->where('report_id',$id)->first();
    }
    private function evidence(object $r,?array $grantCache=null,?array $archivePayloads=null): array {
        $scope=self::number($r->scope_id);$node=self::number($r->node_id);
        self::require($scope>0&&$node>0&&self::number($r->received_at)>0&&
            preg_match('/^[a-f0-9]{32}$/D',$r->report_id)===1&&preg_match('/^[a-f0-9]{64}$/D',$r->digest)===1);
        $archived=self::number($r->archived_at);$payload=$r->payload;
        if($archived>0){
            if($archivePayloads===null){
                $a=DB::table('xse_native_receipt_archive')->where('receipt_id',$r->id)->first();
                self::require($a!==null&&self::number($a->archived_at)===$archived);$payload=$a->payload;
            }else{
                self::require(isset($archivePayloads[(int)$r->id]));$payload=$archivePayloads[(int)$r->id];
            }
            self::require($r->payload==='');
        }
        self::require(is_string($payload)&&hash_equals($r->digest,hash('sha256',$payload)));
        $this->chargeBudget($payload);
        $rows=json_decode($payload,true,512,JSON_THROW_ON_ERROR);
        self::require(is_array($rows)&&array_is_list($rows)&&count($rows)>0);
        $raw=[];$grants=[];$byUser=[];
        foreach($rows as $row){
            self::require(is_array($row)&&is_int($row['user_id']??null)&&!isset($byUser[$row['user_id']]));
            $uid=$row['user_id'];$byUser[$uid]=$row;
            $raw[]=['user_id'=>$uid,'upload'=>$row['upload']??null,'download'=>$row['download']??null];
            if(isset($row['grant_id']))$grants[$uid]=$row['grant_id'];
        }
        self::require($payload===($grants?NativeBilling::canonical($raw,$grants):NativeReceipt::canonical($raw)));
        $charged=self::number($r->charged);self::require($charged<=1);
        $isolated=[];
        if($r->isolated_user_ids!==null){
            self::require(!$charged&&count($grants)===count($rows));
            $isolated=NativeReconciliation::isolatedUsersLocked($scope,$node,$r->report_id,$r->digest,$payload);
            self::require($r->isolated_user_ids===json_encode($isolated,JSON_THROW_ON_ERROR));
            // Verify that the immutable disposition index still agrees with
            // the isolated rows. A deleted waiver must not look like a
            // balanced receipt merely because waiving posted zero bytes.
            $conflict=NativeReconciliation::assertIdentityLocked($scope,$node,$r->report_id,$r->digest);
            self::require($conflict!==null&&in_array($conflict->state,['pending','resolved'],true));
            $decisions=DB::table('xse_native_reconciliation_decisions')->where('scope_id',$scope)
                ->where('report_id',$r->report_id)->limit(count($isolated)+1)->get();
            $seen=[];
            foreach($decisions as $v){
                $uid=self::number($v->user_id);
                self::require(in_array($uid,$isolated,true)&&!isset($seen[$uid])&&
                    self::number($v->node_id)===$node&&hash_equals($r->digest,$v->digest)&&
                    $v->grant_id===$byUser[$uid]['grant_id']&&in_array($v->action,['historical','adjusted','waive'],true)&&
                    ($v->action==='waive')===($v->record_day===null));
                $seen[$uid]=true;
            }
            self::require(($conflict->state==='resolved')===(count($seen)===count($isolated)));
        }
        self::require(!$charged||count($grants)===count($rows));
        $kind=$charged?'charged_full':($isolated?(count($isolated)===count($rows)?'isolated_only':'charged_partial'):'observational');
        self::require($kind!=='observational'||!$grants);
        $paid=($charged||$isolated)?array_diff_key($byUser,array_fill_keys($isolated,true)):[];
        $policyByGrant=[];
        if($paid){
            if($grantCache!==null){
                foreach($paid as $row)if(isset($grantCache[$row['grant_id']]))$policyByGrant[$row['grant_id']]=$grantCache[$row['grant_id']];
            }else{
                foreach(array_chunk(array_column($paid,'grant_id'),200) as $ids){
                    foreach(DB::table('xse_native_billing_grants')->where('scope_id',$scope)->where('node_id',$node)
                        ->whereIn('grant_id',$ids)->get(['grant_id','scope_id','node_id','user_id','rate_units','settlement_policy_hash']) as $g)
                        $policyByGrant[$g->grant_id]=$g;
                }
            }
        }
        $effects=NativeLedger::effects($r);
        $traffic=[];
        if($effects!==null){
            $this->chargeBudget((string)$r->settlement_effects);
            self::require($kind!=='observational'&&is_array($effects['rows']??null)&&array_is_list($effects['rows'])&&
                ($effects['isolated_users']??null)===$isolated&&
                ($effects['record_day']??null)===strtotime(date('Y-m-d',(int)$r->received_at))&&
                is_string($effects['policy_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$effects['policy_hash'])===1&&
                count($effects['rows'])===count($paid));
            $effective=$effects['applied_rate_units']??null;
            self::require(is_int($effective)&&$effective>=1&&$effective<=10000);
            $remaining=$paid;$u=0;$d=0;
            foreach($effects['rows'] as $e){
                $uid=$e['user_id']??null;
                self::require(is_int($uid)&&isset($remaining[$uid])&&($e['grant_id']??null)===$remaining[$uid]['grant_id']);
                $g=$policyByGrant[$e['grant_id']]??null;
                self::require($g!==null&&(int)$g->scope_id===$scope&&(int)$g->node_id===$node&&
                    (int)$g->user_id===$uid&&$g->settlement_policy_hash===$effects['policy_hash']);
                $up=self::delta($e['upload']??null);$down=self::delta($e['download']??null);
                $weighted=[];
                foreach([['up',$up,'weighted_upload'],['down',$down,'weighted_download']] as [$side,$v,$name]){
                    $before=$e[$side.'_remainder_before']??null;$after=$e[$side.'_remainder_after']??null;
                    self::require(is_int($before)&&is_int($after)&&is_int($e[$name]??null)&&
                        NativeBilling::weighted($v,$effective,$before)===[$e[$name],$after]);
                    $weighted[$name]=$e[$name];
                }
                $traffic[$uid]=['user_id'=>$uid,'raw_upload'=>$up,'raw_download'=>$down,
                    'weighted_upload'=>$weighted['weighted_upload'],'weighted_download'=>$weighted['weighted_download'],
                    'rate_units'=>$effective,'weighted_known'=>true,'source'=>'effects'];
                $u=self::add($u,$up);$d=self::add($d,$down);unset($remaining[$uid]);
            }
        }else{
            $u=0;$d=0;
            foreach($paid as $uid=>$row){
                $g=$policyByGrant[$row['grant_id']]??null;
                self::require($g!==null&&(int)$g->scope_id===$scope&&(int)$g->node_id===$node&&
                    (int)$g->user_id===$uid&&$g->settlement_policy_hash===null);
                $units=self::number($g->rate_units);self::require($units>=1&&$units<=10000);
                $exact=$units%100===0;
                $traffic[$uid]=['user_id'=>$uid,'raw_upload'=>$row['upload'],'raw_download'=>$row['download'],
                    'weighted_upload'=>$exact?NativeBilling::weighted($row['upload'],$units,0)[0]:null,
                    'weighted_download'=>$exact?NativeBilling::weighted($row['download'],$units,0)[0]:null,
                    'rate_units'=>$units,'weighted_known'=>$exact,'source'=>'legacy'];
                $u=self::add($u,$row['upload']);$d=self::add($d,$row['download']);
            }
        }
        return ['kind'=>$kind,'upload'=>$u,'download'=>$d,'isolated'=>$isolated,'rows'=>$byUser,
            'traffic_rows'=>$traffic,'archived'=>$archived>0];
    }

    /** Reporting callers prefetch immutable archive/grant rows to avoid receipt N+1 reads. */
    public function reportingReceipt(object $receipt,array $grantCache,array $archivePayloads): array {
        return $this->evidence($receipt,$grantCache,$archivePayloads);
    }

    /** Reuse the full historical evidence verifier, then expose only posted traffic fields. */
    public function reportingReview(object $decision,array $receiptCache,array $grantCache,array $archivePayloads): array {
        [$rawUp,$rawDown,$waived]=$this->review($decision,$receiptCache,$grantCache,$archivePayloads);
        return ['user_id'=>self::number($decision->user_id),'raw_upload'=>$rawUp,'raw_download'=>$rawDown,
            'weighted_upload'=>$waived?0:self::number($decision->weighted_upload),
            'weighted_download'=>$waived?0:self::number($decision->weighted_download),
            'rate_units'=>self::number($decision->rate_units),'weighted_known'=>true,'waived'=>$waived,
            'source'=>'historical'];
    }

    private function review(object $v,?array $receiptCache=null,?array $grantCache=null,?array $archivePayloads=null): array {
        $key=(int)$v->scope_id.':'.$v->report_id;
        $r=$receiptCache===null?self::receipt((int)$v->scope_id,$v->report_id):($receiptCache[$key]??null);
        self::require($r!==null&&(int)$r->node_id===(int)$v->node_id&&hash_equals($r->digest,$v->digest));
        $e=$this->evidence($r,$grantCache,$archivePayloads);$uid=self::number($v->user_id);
        self::require(in_array($uid,$e['isolated'],true));
        $row=$e['rows'][$uid];
        self::require($row['grant_id']===$v->grant_id&&$row['upload']===self::number($v->raw_upload)&&
            $row['download']===self::number($v->raw_download)&&self::number($v->operator_id)>0&&self::number($v->decided_at)>0);
        $g=$grantCache===null?DB::table('xse_native_billing_grants')->where('scope_id',$v->scope_id)->where('node_id',$v->node_id)
            ->where('grant_id',$v->grant_id)->where('user_id',$uid)->first():($grantCache[$v->grant_id]??null);
        self::require($g!==null&&(int)$g->scope_id===(int)$v->scope_id&&(int)$g->node_id===(int)$v->node_id&&
            (int)$g->user_id===$uid);
        if($v->action==='waive'){
            self::require($v->record_day===null&&self::number($v->weighted_upload)===0&&self::number($v->weighted_download)===0&&
                $v->review_effects===null&&$v->review_effects_digest===null);
            return [0,0,true];
        }
        $day=self::number($v->record_day);
        self::require($day===strtotime(date('Y-m-d',$day))&&$day>=strtotime(date('Y-m-d',(int)$g->created_at))&&
            $day<=strtotime(date('Y-m-d',(int)$v->decided_at)));
        $up=$row['upload'];$down=$row['download'];$units=self::number($v->rate_units);
        if($v->action==='adjusted'){
            self::require(is_string($v->review_effects)&&is_string($v->review_effects_digest)&&
                hash_equals($v->review_effects_digest,hash('sha256',$v->review_effects)));
            $this->chargeBudget($v->review_effects);
            $effects=json_decode($v->review_effects,true,512,JSON_THROW_ON_ERROR);$a=$effects['approved']??null;
            self::require(is_array($a)&&is_string($g->settlement_policy_hash)&&($a['policy_hash']??null)===$g->settlement_policy_hash&&
                ($a['rate_units']??null)===$units);
            $up=self::delta($a['upload']??null);$down=self::delta($a['download']??null);
            foreach([['up',$up,'weighted_upload'],['down',$down,'weighted_download']] as [$side,$n,$weighted]){
                $before=$effects[$side.'_remainder_before']??null;$after=$effects[$side.'_remainder_after']??null;
                self::require(is_int($before)&&is_int($after)&&
                    NativeBilling::weighted($n,$units,$before)===[self::number($v->$weighted),$after]);
            }
        }else{
            self::require($v->action==='historical'&&$g->settlement_policy_hash===null&&$units===self::number($g->rate_units)&&
                $v->review_effects===null&&$v->review_effects_digest===null);
        }
        return [$up,$down,false];
    }

    private function node(int $scope,int $node,int $start,int $end): array {
        $counts=['total'=>0,'charged_full'=>0,'charged_partial'=>0,'isolated_only'=>0,'observational'=>0,'archived'=>0];
        $ru=0;$rd=0;$hu=0;$hd=0;$nu=0;$nd=0;$decisions=0;$waived=0;$error='';
        $mark=function(string $why)use(&$error){if($error==='')$error=$why;};
        $receipts=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('node_id',$node)
            ->where('received_at','>=',$start)->where('received_at','<',$end);
        try{
            foreach($this->scan($receipts) as $r){
                try{
                    $e=$this->evidence($r);$u=self::add($ru,$e['upload']);$d=self::add($rd,$e['download']);
                    $ru=$u;$rd=$d;$counts['total']++;$counts[$e['kind']]++;
                    if($e['archived'])$counts['archived']++;
                }catch(\DomainException|\InvalidArgumentException|\JsonException|\TypeError $e){$mark('receipt_evidence_invalid');}
            }
        }catch(\OverflowException $e){$mark('scan_budget_exhausted');}
        $reviews=DB::table('xse_native_reconciliation_decisions')->where('scope_id',$scope)->where('node_id',$node)
            ->where(function($q)use($start,$end){
                $q->where(fn($x)=>$x->where('record_day','>=',$start)->where('record_day','<',$end))
                    ->orWhere(fn($x)=>$x->where('action','waive')->where('decided_at','>=',$start)->where('decided_at','<',$end));
            });
        try{
            foreach($this->scan($reviews) as $v){
                try{
                    [$up,$down,$w]=$this->review($v);
                    $u=self::add($hu,$up);$d=self::add($hd,$down);
                    self::add($ru,$u);self::add($rd,$d);
                    $hu=$u;$hd=$d;$decisions++;if($w)$waived++;
                }catch(\DomainException|\InvalidArgumentException|\JsonException|\TypeError $e){$mark('historical_evidence_invalid');}
            }
        }catch(\OverflowException $e){$mark('scan_budget_exhausted');}
        $days=[];
        try{
            foreach(DB::table('v2_stat_server')->where('server_id',$node)->where('server_type','snell')->where('record_type','d')
                ->where('record_at','>=',$start)->where('record_at','<',$end)->limit(33)->get() as $r){
                $day=self::number($r->record_at);
                self::require($day===strtotime(date('Y-m-d',$day))&&!isset($days[$day])&&count($days)<31);
                $u=self::add($nu,self::number($r->u));$d=self::add($nd,self::number($r->d));
                $nu=$u;$nd=$d;$days[$day]=true;
            }
        }catch(\DomainException $e){$mark('native_daily_evidence_invalid');}
        $pending=DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('node_id',$node)->where('state','pending');
        $eu=self::add($ru,$hu);$ed=self::add($rd,$hd);$du=$nu-$eu;$dd=$nd-$ed;
        return ['node_id'=>$node,'status'=>$error!==''?'incomplete':(($du||$dd)?'mismatch':'balanced'),
            'evidence_complete'=>$error==='','evidence_error'=>$error,'receipt_upload'=>$ru,'receipt_download'=>$rd,
            'review_upload'=>$hu,'review_download'=>$hd,'expected_upload'=>$eu,'expected_download'=>$ed,
            'native_upload'=>$nu,'native_download'=>$nd,'difference_upload'=>$du,'difference_download'=>$dd,
            'pending_reconciliation'=>(clone $pending)->count(),
            'pending_reconciliation_month'=>(clone $pending)->where('created_at','>=',$start)->where('created_at','<',$end)->count(),
            'receipt_counts'=>$counts,'review_decisions'=>$decisions,'review_waived'=>$waived];
    }
    private function pending(int $scope,array $p): array {
        $out=$p+['status'=>'awaiting_receipt','panel_digest'=>'','charged'=>false,'isolated_users'=>[],'archived'=>false,'received_at'=>0];
        $r=self::receipt($scope,$p['report_id']);
        if(!$r){
            $staged=DB::table('xse_native_reconciliation')->where('scope_id',$scope)->where('report_id',$p['report_id'])->first();
            if($staged&&((int)$staged->node_id!==$p['node_id']||!hash_equals($staged->digest,$p['digest']))){
                $out['status']='identity_conflict';$out['received_at']=(int)$staged->created_at;
            }
            return $out;
        }
        $out['received_at']=(int)$r->received_at;
        // A different node in this scope must not disclose its receipt digest.
        if((int)$r->node_id!==$p['node_id']){$out['status']='identity_conflict';return $out;}
        $out['panel_digest']=$r->digest;$out['archived']=(int)$r->archived_at>0;
        if(!hash_equals($r->digest,$p['digest'])){$out['status']='identity_conflict';return $out;}
        try{
            $e=$this->evidence($r);
            $out['charged']=$e['kind']==='charged_full';$out['isolated_users']=$e['isolated'];
            $out['status']=$out['charged']?'committed_charged':($e['isolated']?'committed_isolated':'unexpected_unbilled');
        }catch(\DomainException|\InvalidArgumentException|\JsonException|\TypeError|\OverflowException $e){
            $out['status']='evidence_incomplete';
        }
        return $out;
    }

    public static function inspectLocked(int $scope,array $nodes,string $month,array $pending=[]): array {
        self::require($scope>0&&preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month)===1&&
            count($nodes)>0&&count($nodes)<=16&&count($pending)<=128);
        sort($nodes,SORT_NUMERIC);
        self::require(count(array_unique($nodes))===count($nodes)&&
            DB::table('xse_native_nodes')->where('scope_id',$scope)->whereIn('node_id',$nodes)->count()===count($nodes));
        NativeLedger::requireTransactional(['xse_native_scopes','xse_native_nodes','xse_native_receipts','xse_native_receipt_archive',
            'xse_native_reconciliation','xse_native_reconciliation_decisions','xse_native_billing_grants','v2_stat_server']);
        $start=strtotime($month.'-01');$end=strtotime('+1 month',$start);$audit=new self();
        $result=['scope_id'=>$scope,'month'=>$month,'period_start'=>$start,'period_end'=>$end,
            'timezone'=>date_default_timezone_get(),'status'=>'balanced','nodes'=>[],'pending_reports'=>[]];
        foreach($nodes as $node){
            $v=$audit->node($scope,$node,$start,$end);$result['nodes'][]=$v;
            if($v['status']==='incomplete')$result['status']='incomplete';
            elseif($v['status']==='mismatch'&&$result['status']!=='incomplete')$result['status']='mismatch';
        }
        usort($pending,fn($a,$b)=>($a['node_id']<=>$b['node_id'])?:strcmp($a['report_id'],$b['report_id']));
        $seen=[];
        foreach($pending as $p){
            $key=$p['node_id'].':'.$p['report_id'];
            self::require(in_array($p['node_id'],$nodes,true)&&preg_match('/^[a-f0-9]{32}$/D',$p['report_id'])===1&&
                preg_match('/^[a-f0-9]{64}$/D',$p['digest'])===1&&!isset($seen[$key]));
            $seen[$key]=true;
            $v=$audit->pending($scope,$p);$result['pending_reports'][]=$v;
            if(!in_array($v['status'],['committed_charged','committed_isolated'],true))$result['status']='incomplete';
        }
        return $result;
    }
}
