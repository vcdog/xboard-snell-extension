<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

/**
 * Bounded second payload destination. The authoritative identity and debit
 * stay in the ordinary transaction. There is no asynchronous billing queue.
 */
final class NativeReceiptReserve
{
    public const TABLE='xse_native_receipt_reserve';
    public const MAX_ROWS=2000;
    public const MAX_BYTES=67108864;

    public static function enabled(): bool {
        return NativeCapacity::enabled()&&filter_var(config('snell-reserve.enabled',false),FILTER_VALIDATE_BOOLEAN);
    }

    public static function installed(): bool {
        return DB::connection()->getSchemaBuilder()->hasTable(self::TABLE);
    }

    private static function queue(int $scope) {
        return DB::table(self::TABLE)->where('scope_id',$scope);
    }

    public static function usage(int $scope): array {
        $r=self::queue($scope)->selectRaw('COUNT(*) AS n, SUM(payload_bytes) AS bytes, MIN(archived_at) AS oldest')->first();
        return ['rows'=>(int)$r->n,'bytes'=>(int)$r->bytes,'oldest'=>(int)$r->oldest,
            'max_rows'=>self::MAX_ROWS,'max_bytes'=>self::MAX_BYTES,'enabled'=>self::enabled()];
    }

    // Called under the scope lock, after exact duplicate detection and
    // before any quota or accounting mutation. No room means normal 507.
    public static function admit(int $scope,string $payload): void {
        if(!self::enabled()||DB::transactionLevel()<1)throw new \OverflowException('Receipt capacity exhausted');
        NativeLedger::requireTransactional([self::TABLE]);
        $u=self::usage($scope);
        if($u['rows']>=self::MAX_ROWS||$u['bytes']+strlen($payload)>self::MAX_BYTES)
            throw new \OverflowException('Receipt reserve exhausted');
    }

    public static function store(array $receipt): void {
        if(DB::transactionLevel()<1||!self::enabled()||!$receipt['charged']||isset($receipt['isolated_user_ids']))
            throw new \OverflowException('Receipt cannot use reserve');
        $body=$receipt['payload'];
        $receipt['payload']='';
        $receipt['archived_at']=$receipt['received_at'];
        $id=DB::table('xse_native_receipts')->insertGetId($receipt);
        DB::table(self::TABLE)->insert(['receipt_id'=>$id,'scope_id'=>$receipt['scope_id'],
            'archived_at'=>$receipt['archived_at'],'payload_bytes'=>strlen($body),'payload'=>$body]);
        $saved=self::queue($receipt['scope_id'])->where('receipt_id',$id)->first();
        if(!$saved||$saved->payload!==$body||(int)$saved->archived_at!==(int)$receipt['archived_at']||
            (int)$saved->payload_bytes!==strlen($body))throw new \OverflowException('Reserve write verification failed');
    }

    // Read both stores in one statement. A concurrent move cannot create
    // an apparent missing sidecar. Turning off writes never hides evidence.
    public static function sidecars(array $ids) {
        $cols=['receipt_id','archived_at','payload'];
        $q=DB::table('xse_native_receipt_archive')->select($cols)->whereIn('receipt_id',$ids);
        if(self::installed())$q->unionAll(DB::table(self::TABLE)->select($cols)->whereIn('receipt_id',$ids));
        $rows=$q->get();
        $map=$rows->keyBy('receipt_id');
        if($map->count()!==$rows->count())throw new \DomainException('Duplicate receipt sidecar');
        return $map;
    }

    // An archive outage must not block new settlements for the duration
    // of a failed archive write. Only move immutable reserve rows, never
    // update a user's balance, grant, original identity or hot occupancy.
    public static function drain(int $scope,int $limit=50): int {
        if($limit<1||$limit>100)throw new \InvalidArgumentException('Invalid reserve batch');
        if(!self::installed()||!self::queue($scope)->exists())return 0;
        return DB::transaction(function()use($scope,$limit){
            NativeLedger::requireTransactional([self::TABLE,'xse_native_receipts','xse_native_receipt_archive']);
            $rows=self::queue($scope)->orderBy('receipt_id')->limit($limit)->lockForUpdate()->get();
            if(!$rows->count())return 0;
            $ids=$rows->pluck('receipt_id');
            $receipts=DB::table('xse_native_receipts')->where('scope_id',$scope)->whereIn('id',$ids)->get()->keyBy('id');
            $insert=[];
            foreach($rows as $row){
                $r=$receipts->get($row->receipt_id);
                if(!$r||!$r->charged||$r->payload!==''||$r->isolated_user_ids!==null||
                    (int)$r->archived_at!==(int)$row->archived_at||strlen($row->payload)!==(int)$row->payload_bytes||
                    !hash_equals($r->digest,hash('sha256',$row->payload)))
                    throw new \DomainException('Reserve evidence mismatch');
                NativeLedger::effects($r);
                $insert[]=['receipt_id'=>$r->id,'archived_at'=>$r->archived_at,'payload'=>$row->payload];
            }
            DB::table('xse_native_receipt_archive')->insert($insert);
            // Never discard the last verified copy on truncation or a
            // storage-side rewrite, even on a non-strict SQL connection.
            $copies=DB::table('xse_native_receipt_archive')->whereIn('receipt_id',$ids)->get()->keyBy('receipt_id');
            foreach($rows as $row){
                $copy=$copies->get($row->receipt_id);
                if(!$copy||(int)$copy->archived_at!==(int)$row->archived_at||$copy->payload!==$row->payload)
                    throw new \DomainException('Reserve copy verification failed');
            }
            if(self::queue($scope)->whereIn('receipt_id',$ids)->delete()!==count($insert))
                throw new \DomainException('Reserve move mismatch');
            return count($insert);
        },3);
    }
}
