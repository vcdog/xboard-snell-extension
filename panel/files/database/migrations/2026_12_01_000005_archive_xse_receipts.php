<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_receipts',function(Blueprint $t){
            $t->unsignedBigInteger('archived_at')->default(0);
            $t->index(['scope_id','archived_at','received_at'],'xse_receipt_hot');
        });
        Schema::create('xse_native_receipt_archive',function(Blueprint $t){
            $t->unsignedBigInteger('receipt_id')->primary();
            $t->longText('payload');
            $t->unsignedBigInteger('archived_at');
        });
    }
    public function down(): void {
        if(DB::table('xse_native_receipt_archive')->exists())
            throw new \RuntimeException('Reconcile archived receipts before rollback');
        Schema::dropIfExists('xse_native_receipt_archive');
        Schema::table('xse_native_receipts',function(Blueprint $t){$t->dropIndex('xse_receipt_hot');$t->dropColumn('archived_at');});
    }
};
