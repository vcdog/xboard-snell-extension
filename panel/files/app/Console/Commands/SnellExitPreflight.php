<?php
declare(strict_types=1);
namespace App\Console\Commands;

use App\SnellExtension\NativeExitPreflight;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SnellExitPreflight extends Command
{
    protected $signature='snell:exit-preflight {--schema= : Exact database schema to inspect}';
    protected $description='Read-only Snell exit blocker scan; never authorizes source restore or schema deletion';
    public function handle(): int {
        $schema=$this->option('schema');
        if(!is_string($schema)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$schema)){
            $this->error('Explicit exact database schema required');return self::FAILURE;
        }
        try{
            if(DB::connection()->getDriverName()!=='mysql'||DB::selectOne('SELECT DATABASE() AS db_name')->db_name!==$schema){
                $this->error('Selected database does not match requested MySQL/MariaDB schema');return self::FAILURE;
            }
            $result=NativeExitPreflight::inspect();
            $this->line(json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
            return $result['status']==='database_preflight_passed'?self::SUCCESS:self::FAILURE;
        }catch(\Throwable $e){
            // Do not print database DSNs, credential-bearing rows or SQL bindings.
            $this->error('Exit preflight blocked: incomplete schema or unavailable read-only evidence');
            return self::FAILURE;
        }
    }
}
