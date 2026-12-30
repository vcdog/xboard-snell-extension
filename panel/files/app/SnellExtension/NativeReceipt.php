<?php
declare(strict_types=1);
namespace App\SnellExtension;

use Illuminate\Support\Facades\DB;

final class NativeReceipt
{
    public const MAX_ROWS = 2000;
    public const MAX_DELTA = 1099511627776;
    public const MAX_RECEIPTS = 10000;

    /** Strict canonical rows; no float/string coercion or duplicate user IDs. */
    public static function canonical(array $rows): string
    {
        if (!array_is_list($rows) || count($rows) < 1 || count($rows) > self::MAX_ROWS) {
            throw new \InvalidArgumentException('Invalid report row count');
        }
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 3 ||
                !is_int($row['user_id'] ?? null) || $row['user_id'] < 1 ||
                !is_int($row['upload'] ?? null) || $row['upload'] < 0 || $row['upload'] > self::MAX_DELTA ||
                !is_int($row['download'] ?? null) || $row['download'] < 0 || $row['download'] > self::MAX_DELTA ||
                ($row['upload'] === 0 && $row['download'] === 0) || isset($seen[$row['user_id']])) {
                throw new \InvalidArgumentException('Invalid traffic row');
            }
            $seen[$row['user_id']] = true;
            $out[] = ['user_id'=>$row['user_id'],'upload'=>$row['upload'],'download'=>$row['download']];
        }
        usort($out, fn($a,$b) => $a['user_id'] <=> $b['user_id']);
        return json_encode($out, JSON_THROW_ON_ERROR);
    }

    /**
     * Caller authenticates and holds the scope row lock in the SAME transaction.
     * Receipts are observational ONLY; never dispatch native billing jobs here.
     */
    public static function recordLocked(int $scopeId, int $nodeId, string $reportId, array $rows): array
    {
        if ($scopeId < 1 || $nodeId < 1 || !preg_match('/^[a-f0-9]{32}$/D',$reportId)) {
            throw new \InvalidArgumentException('Invalid report identity');
        }
        if (!DB::table('xse_native_nodes')->where('scope_id',$scopeId)->where('node_id',$nodeId)->exists()) {
            throw new \DomainException('Node outside scope');
        }
        $payload = self::canonical($rows);
        $digest = hash('sha256',$payload);
        $old = DB::table('xse_native_receipts')->where('scope_id',$scopeId)->where('report_id',$reportId)->first();
        if ($old) {
            if (($old->charged ?? false)||($old->isolated_user_ids??null)!==null) { throw new \DomainException('Report already charged'); }
            if ((int)$old->node_id !== $nodeId || !hash_equals($old->digest,$digest)) {
                throw new \DomainException('Report identity conflict');
            }
            return ['node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,'status'=>'duplicate','charged'=>false];
        }
        if (DB::table('xse_native_reconciliation')->where('scope_id',$scopeId)->where('report_id',$reportId)->exists()) {
            throw new \DomainException('Report identity reserved by billing reconciliation');
        }
        if (class_exists(NativeCapacity::class)&&NativeCapacity::enabled() ? NativeCapacity::full($scopeId) : DB::table('xse_native_receipts')->where('scope_id',$scopeId)->where('archived_at',0)->count() >= self::MAX_RECEIPTS) {
            throw new \OverflowException('Receipt capacity exhausted; export and reconcile');
        }
        DB::table('xse_native_receipts')->insert([
            'scope_id'=>$scopeId,'node_id'=>$nodeId,'report_id'=>$reportId,
            'digest'=>$digest,'payload'=>$payload,'received_at'=>time(),
        ]);
        return ['node_id'=>$nodeId,'report_id'=>$reportId,'digest'=>$digest,'status'=>'recorded','charged'=>false];
    }
}
