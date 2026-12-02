<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\SnellExtension\NativePeriodFence;
use Illuminate\Console\Command;

final class SnellNativePeriodFence extends Command
{
    protected $signature='snell:native-period-fence {--install}';
    protected $description='Check (or explicitly install) the isolated preview SQL period fences';
    public function handle(): int {
        if(!filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_billing_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !NativePeriodFence::enabled()){
            $this->error('Explicit native preview and period fence gates required');
            return self::FAILURE;
        }
        try {
            if($this->option('install'))NativePeriodFence::install();
            NativePeriodFence::assertInstalled();
            $this->info('Period fence triggers verified');
            return self::SUCCESS;
        }catch(\Throwable $e){
            report($e);
            $this->error('Period fence unavailable; inspect SQL privileges and trigger state');
            return self::FAILURE;
        }
    }
}
