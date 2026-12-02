<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        foreach(['xse_native_receipts','xse_native_reconciliation'] as $table){
            Schema::table($table,function(Blueprint $t){$t->text('isolated_user_ids')->nullable();});
        }
    }
    public function down(): void {
        foreach(['xse_native_receipts','xse_native_reconciliation'] as $table){
            if(DB::table($table)->whereNotNull('isolated_user_ids')->exists())
                throw new \RuntimeException('Refusing to discard isolated billing outcomes');
        }
        foreach(['xse_native_receipts','xse_native_reconciliation'] as $table){
            Schema::table($table,function(Blueprint $t){$t->dropColumn('isolated_user_ids');});
        }
    }
};
