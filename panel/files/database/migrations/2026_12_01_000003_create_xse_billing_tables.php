<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_nodes',function(Blueprint $t){$t->boolean('billing_enabled')->default(false);});
        Schema::table('xse_native_receipts',function(Blueprint $t){$t->boolean('charged')->default(false);});
        Schema::create('xse_native_billing_grants',function(Blueprint $t){
            $t->string('grant_id',64)->primary();
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('node_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('epoch_hash',64);
            $t->unsignedInteger('rate_units');
            $t->unsignedTinyInteger('up_remainder')->default(0);
            $t->unsignedTinyInteger('down_remainder')->default(0);
            $t->unsignedBigInteger('created_at');
        });
        Schema::create('xse_native_quota_pending',function(Blueprint $t){
            $t->unsignedBigInteger('user_id')->primary();
            $t->unsignedBigInteger('updated_at');
        });
    }
    public function down(): void {
        // Operator must reconcile/export charged receipts and grants before rollback.
        if (\Illuminate\Support\Facades\DB::table('xse_native_receipts')->where('charged',true)->exists()) {
            throw new \RuntimeException('Refusing to discard charged receipt history');
        }
        Schema::dropIfExists('xse_native_quota_pending');
        Schema::dropIfExists('xse_native_billing_grants');
        Schema::table('xse_native_receipts',fn(Blueprint $t)=>$t->dropColumn('charged'));
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->dropColumn('billing_enabled'));
    }
};
