<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->string('settlement_policy_hash',64)->nullable());
        Schema::table('xse_native_receipts',function(Blueprint $t){
            $t->longText('settlement_effects')->nullable();
            $t->string('settlement_effects_digest',64)->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_billing_grants')->whereNotNull('settlement_policy_hash')->exists()||
            DB::table('xse_native_receipts')->whereNotNull('settlement_effects')->exists()||
            DB::table('xse_native_receipts')->whereNotNull('settlement_effects_digest')->exists())
            throw new RuntimeException('Refusing to discard enhanced settlement evidence');
        Schema::table('xse_native_receipts',fn(Blueprint $t)=>$t->dropColumn(['settlement_effects','settlement_effects_digest']));
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->dropColumn('settlement_policy_hash'));
    }
};
