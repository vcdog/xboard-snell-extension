<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\SnellExtension\NativeQuotaBridge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

final class SnellNativeQuotaBridge extends Command
{
    protected $signature='snell:native-quota-bridge {--limit=200}';
    protected $description='Publish durable Snell quota checks to Xboard native Redis queue';
    public function handle(): int {
        if(!filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_quota_bridge',false),FILTER_VALIDATE_BOOLEAN)){
            $this->info('Snell native quota bridge disabled');
            return self::SUCCESS;
        }
        try {
            $n=NativeQuotaBridge::flush(function(array $ids){
                $result=Redis::sadd('traffic:pending_check',...array_map('strval',$ids));
                if(!is_int($result)||$result<0)throw new \RuntimeException('Redis quota publish failed');
            },(int)$this->option('limit'));
            $this->info("Published $n quota markers");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Quota bridge failed; durable markers retained');
            return self::FAILURE;
        }
    }
}
