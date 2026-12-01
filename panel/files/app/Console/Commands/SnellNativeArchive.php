<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\SnellExtension\NativeLedger;
use Illuminate\Console\Command;

final class SnellNativeArchive extends Command
{
    protected $signature='snell:native-archive {--days=30} {--limit=200}';
    protected $description='Archive old native receipt payloads; retain original identity, digest and complete history';
    public function handle(): int {
        if(!filter_var(config('snell-extension.native_preview',false),FILTER_VALIDATE_BOOLEAN)||
            !filter_var(config('snell-extension.native_archive',false),FILTER_VALIDATE_BOOLEAN)){
            $this->info('Snell native archive disabled');
            return self::SUCCESS;
        }
        $days=filter_var($this->option('days'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>3650]]);
        $limit=filter_var($this->option('limit'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>500]]);
        if($days===false||$limit===false){$this->error('Invalid archive age or batch');return self::FAILURE;}
        try {
            $n=NativeLedger::archiveSweep(time()-86400*$days,$limit);
            $this->info("Archived $n receipt payloads; identities and history retained");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Archive sweep failed; committed batches retained, failed batch rolled back');
            return self::FAILURE;
        }
    }
}
