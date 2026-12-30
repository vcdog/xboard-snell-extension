<?php
namespace App\Console\Commands;

use App\SnellExtension\NativeCapacity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SnellCapacity extends Command
{
    protected $signature='snell:capacity {--scope=} {--policy= : JSON patch for one explicit scope} {--show}';
    protected $description='Run due receipt capacity jobs or configure a single scope';

    public function handle(): int {
        if(!NativeCapacity::enabled()||!filter_var(config('snell-extension.native_preview'),FILTER_VALIDATE_BOOLEAN))
            return self::FAILURE;
        $id=$this->option('scope');
        $patch=$this->option('policy');
        if($id!==null&&(!ctype_digit($id)||(int)$id<1))return self::FAILURE;
        if($patch!==null){
            if(!$id)return self::FAILURE;
            try {
                $policy=NativeCapacity::configure((int)$id,json_decode($patch,true,16,JSON_THROW_ON_ERROR));
                $this->line(json_encode($policy));
                return self::SUCCESS;
            } catch(\Throwable) { $this->error('Policy rejected'); return self::FAILURE; }
        }
        $failed=false;
        $ids=DB::table('xse_native_scopes')->when($id,fn($q)=>$q->where('id',$id))->orderBy('id')->pluck('id');
        if($id&&$ids->isEmpty())return self::FAILURE;
        foreach($ids as $scope){
            try {
                if($this->option('show')){
                    $this->line(json_encode(['scope'=>$scope,'policy'=>NativeCapacity::policy($scope)]));
                    continue;
                }
                $status=NativeCapacity::tick($scope);
                if($status==='failed')$failed=true;
                if($status!=='waiting')$this->line("scope=$scope status=$status");
            } catch(\Throwable) {
                $this->error("scope=$scope capacity worker unavailable");
                $failed=true;
            }
        }
        return $failed?self::FAILURE:self::SUCCESS;
    }
}
