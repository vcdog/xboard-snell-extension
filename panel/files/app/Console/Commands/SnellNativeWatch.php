<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\SnellExtension\NativeWatchState;
use App\SnellExtension\NativeWatchWorker;
use Illuminate\Console\Command;

final class SnellNativeWatch extends Command
{
    protected $signature='snell:native-watch {--port=8077}';
    protected $description='Start the isolated loopback Snell invalidation WebSocket worker';
    public function handle(): int {
        if(!NativeWatchState::enabled()){$this->error('Explicit native watch preview required');return self::FAILURE;}
        $port=filter_var($this->option('port'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]]);
        if($port===false){$this->error('Invalid watch port');return self::FAILURE;}
        global $argv;
        $argv=[$argv[0]??'artisan','start'];
        $_SERVER['argv']=$argv;
        (new NativeWatchWorker())->run($port);
        return self::SUCCESS;
    }
}
