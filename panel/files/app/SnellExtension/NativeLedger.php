<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

final class NativeLedger
{
    public static function requireTransactional(array $tables): void {
        $driver=DB::connection()->getDriverName();
        if($driver==='sqlite')return;
        if($driver!=='mysql')throw new \DomainException('Unsupported ledger database');
        $params=implode(',',array_fill(0,count($tables),'?'));
        $rows=DB::select("SELECT TABLE_NAME AS table_name, ENGINE AS engine_name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($params)",$tables);
        if(count($rows)!==count($tables))throw new \DomainException('Ledger tables missing');
        foreach($rows as $row)if(strcasecmp((string)$row->engine_name,'InnoDB')!==0)throw new \DomainException('Ledger requires InnoDB tables');
    }

    /** Raw report digest remains wire-compatible. Effects are a second
     * immutable evidence document, retained even when raw payload archives. */
    public static function effects(object $receipt): ?array {
        $body=$receipt->settlement_effects??null;$digest=$receipt->settlement_effects_digest??null;
        if($body===null&&$digest===null)return null;
        if(!is_string($body)||!is_string($digest)||!hash_equals($digest,hash('sha256',$body)))
            throw new \DomainException('Settlement effects digest mismatch');
        return json_decode($body,true,512,JSON_THROW_ON_ERROR);
    }

    // Same lock as receipt writers. Keep the original unique identity
    // and digest forever; only move the payload to the archive.
    public static function archive(int $scope,int $cutoff,int $limit=200): int {
        if($scope<1||$cutoff<1||$cutoff>time()-86400||$limit<1||$limit>500)
            throw new \InvalidArgumentException('Invalid archive scope, age or batch');
        return DB::transaction(function()use($scope,$cutoff,$limit){
            self::requireTransactional(['xse_native_scopes','xse_native_receipts','xse_native_receipt_archive']);
            if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first())
                throw new \DomainException('Unknown scope');
            $rows=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('archived_at',0)
                ->where('received_at','<=',$cutoff)->orderBy('received_at')->orderBy('id')->limit($limit)->lockForUpdate()->get();
            $now=time();
            foreach($rows as $r){
                if(!is_string($r->payload)||!hash_equals((string)$r->digest,hash('sha256',$r->payload)))
                    throw new \DomainException('Receipt payload digest mismatch');
                DB::table('xse_native_receipt_archive')->insert(['receipt_id'=>$r->id,'payload'=>$r->payload,'archived_at'=>$now]);
                DB::table('xse_native_receipts')->where('id',$r->id)->update(['payload'=>'','archived_at'=>$now]);
            }
            return $rows->count();
        },3);
    }

    // Bounded scheduled sweep; the oldest eligible scopes are selected first.
    // Each scope has its own atomic archive transaction. Never delete identity.
    public static function archiveSweep(int $cutoff,int $limit=200): int {
        if($cutoff<1||$cutoff>time()-86400||$limit<1||$limit>500)
            throw new \InvalidArgumentException('Invalid archive age or batch');
        $scopes=DB::table('xse_native_receipts')->where('archived_at',0)
            ->where('received_at','<=',$cutoff)->groupBy('scope_id')
            ->orderByRaw('MIN(received_at) ASC')->orderBy('scope_id')->limit($limit)
            ->pluck('scope_id');
        $total=0;
        foreach($scopes as $scope){
            if($total>=$limit)break;
            $total+=self::archive((int)$scope,$cutoff,$limit-$total);
        }
        return $total;
    }

    /** Caller holds the scope lock. An ACK must also match the stored raw evidence. */
    public static function verifiedPayload(object $r): string {
        $payload=$r->payload;
        if((int)$r->archived_at>0){
            $a=DB::table('xse_native_receipt_archive')->where('receipt_id',$r->id)->first();
            if(!$a)throw new \DomainException('Archived payload missing');
            $payload=$a->payload;
        }
        if(!is_string($payload)||!hash_equals((string)$r->digest,hash('sha256',$payload)))throw new \DomainException('Receipt payload digest mismatch');
        return $payload;
    }

    public static function detail(int $scope,string $report): array {
        if($scope<1||!preg_match('/^[a-f0-9]{32}$/D',$report))throw new \InvalidArgumentException('Invalid receipt identity');
        return DB::transaction(function()use($scope,$report){
            if(!DB::table('xse_native_scopes')->where('id',$scope)->lockForUpdate()->first())throw new \DomainException('Unknown scope');
            $r=DB::table('xse_native_receipts')->where('scope_id',$scope)->where('report_id',$report)->first();
            if(!$r)throw new \DomainException('Unknown receipt');
            $payload=self::verifiedPayload($r);
            return ['scope_id'=>$scope,'node_id'=>(int)$r->node_id,'report_id'=>$report,'digest'=>$r->digest,
                'charged'=>(bool)$r->charged,'isolated_users'=>isset($r->isolated_user_ids)?NativeReconciliation::isolatedUsersLocked($scope,(int)$r->node_id,$report,$r->digest,$payload):null,'received_at'=>(int)$r->received_at,'archived_at'=>(int)$r->archived_at,
                'rows'=>json_decode($payload,true,512,JSON_THROW_ON_ERROR),'settlement_effects'=>self::effects($r)];
        });
    }
}
