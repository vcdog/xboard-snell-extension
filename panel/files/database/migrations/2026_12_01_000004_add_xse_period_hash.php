<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_billing_grants',function(Blueprint $t){$t->string('period_hash',64)->nullable();});
    }
    public function down(): void {
        if(DB::table('xse_native_billing_grants')->whereNotNull('period_hash')->exists())
            throw new \RuntimeException('Reconcile period grants before rollback');
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->dropColumn('period_hash'));
    }
};
