<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;

// Loaded only by the synthetic billing DB fixture inside a rolled-back
// transaction. Exercise the controller and validation without a web server.
function haSettlementContract(): void
{
    $config=app('config');
    $config->set('snell-extension.native_preview',true);
    $config->set('app.debug',false);
    $config->set('snell-extension.native_billing_isolation',true);

    RateLimiter::swap(new class {
        public function tooManyAttempts(...$args){return false;}
        public function hit(...$args){}
    });
    Request::macro('validate',function($rules){
        return (new Factory(new Translator(new ArrayLoader(),'en')))->make($this->all(),$rules)->validate();
    });
    $token=bin2hex(random_bytes(32));
    DB::table('xse_native_scopes')->where('id',1)->update(['token_hash'=>hash('sha256',$token)]);
    $grants=\grants(11,1);
    $payload=['node_id'=>11,'report_id'=>bin2hex(random_bytes(16)),
        'rows'=>[['user_id'=>1,'upload'=>3,'download'=>5]],'grants'=>[1=>$grants[1]],'isolate'=>true];
    $send=function($data)use($token){
        $r=Request::create('/settle','POST',[],[],[],['CONTENT_TYPE'=>'application/json'],json_encode($data,JSON_THROW_ON_ERROR));
        $r->headers->set('Authorization','Bearer '.$token);
        return (new NativeControlController())->settle($r)->getData(true);
    };
    try {
        $first=$send($payload);
        $again=$send($payload);
        \check($first['charged']&&$again['status']==='duplicate'&&$first['digest']===$again['digest']&&
            $first['report_id']===$again['report_id']&&\totals(1)===[6,10],'HA lost ACK replay exact weighted debit once');
        $query=DB::table('xse_native_receipts')->where('scope_id',1)->where('report_id',$payload['report_id']);
        \check($query->count()===1&&$query->value('digest')===$first['digest'],'HA unique immutable receipt');
        foreach(['node','digest'] as $case){
            $bad=$payload;
            if($case==='node')$bad['node_id']=12;
            else $bad['rows'][0]['upload']++;
            try{$send($bad);throw new \RuntimeException('conflict accepted');}
            catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if($e->getStatusCode()!==409)throw $e;}
            \check(\totals(1)===[6,10]&&$query->count()===1&&$query->value('digest')===$first['digest'],'HA reject changed '.$case.' without debit');
        }
    } finally {
        RateLimiter::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);
        Request::flushMacros();
    }
}

function response(){return new class{function json($data){return new JsonResponse($data);}};}
function abort($status,$message=''){throw new \Symfony\Component\HttpKernel\Exception\HttpException($status,$message);}
function abort_if($condition,$status,$message=''){if($condition)abort($status,$message);}
function abort_unless($condition,$status,$message=''){if(!$condition)abort($status,$message);}
