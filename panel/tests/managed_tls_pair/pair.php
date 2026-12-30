<?php
use Illuminate\Support\Facades\DB;
// Optional local cross-repository test, inside the disposable ledger transaction.
    $child=proc_open(['/pair.test','-test.run','^TestP102Pair$','-test.timeout=45s'],[0=>['pipe','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    $exchange=function($send=false)use($pipes,$scope,$manager){
        if($send!==false)fwrite($pipes[0],json_encode($send)."\n");
        $msg=json_decode(fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
        return $manager::exchange($scope,$msg['network_shadowtls'],$msg['managed_tls']);
    };
    DB::beginTransaction();
    check($exchange()===null,'pair: empty machine');
    $rev=$manager::queue($scope,1,0,'apply',$host);
    $probe=$exchange(true);
    check($probe['action']==='probe','pair: candidate requested');
    $commit=$exchange($probe);
    check($commit['action']==='commit','pair: real TLS 1.3 approved');
    $sync=$exchange($commit);
    check($sync['action']==='sync'&&$sync['sni']===$host&&$manager::view(1,991)['state']==='confirmed','pair: applied and confirmed');
    $restart=$exchange(true);
    check($restart['sni']===$host&&$restart['action']==='sync','pair: confirmed target replayed on restart');
    $rev=$manager::queue($scope,1,$rev,'apply',$alt);
    $probe=$exchange($restart);
    $fallback=$exchange($probe);
    check($fallback['sni']===$host&&$manager::view(1,991)['reason']==='certificate','pair: certificate failure retains previous backend');
    $rev=$manager::queue($scope,1,$rev,'restore','');
    $restore=$exchange($fallback);
    $final=$exchange($restore);
    check($final['sni']===''&&$manager::view(1,991)['state']==='confirmed','pair: restore confirmed with empty baseline');
    fwrite($pipes[0],"null\n");fclose($pipes[0]);$tail=stream_get_contents($pipes[1]);fclose($pipes[1]);
    check(proc_close($child)===0&&str_contains($tail,'PASS'),'pair: Go process clean exit');
    DB::rollBack();
