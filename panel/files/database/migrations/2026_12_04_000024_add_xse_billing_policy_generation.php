<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->unsignedBigInteger('policy_generation')->default(0));
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->unsignedBigInteger('policy_generation')->default(0));
        Schema::table('xse_native_maintenance',function(Blueprint $t){
            $t->unsignedBigInteger('source_revision')->nullable();
            $t->text('policy_before')->nullable();
            $t->text('policy_after')->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_nodes')->where('policy_generation','>',0)->exists()||
           DB::table('xse_native_billing_grants')->where('policy_generation','>',0)->exists()||
           DB::table('xse_native_maintenance')->where('action','policy')->exists())
            throw new RuntimeException('Refusing to discard billing policy generation or audit');
        Schema::table('xse_native_maintenance',fn(Blueprint $t)=>$t->dropColumn(['source_revision','policy_before','policy_after']));
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->dropColumn('policy_generation'));
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->dropColumn('policy_generation'));
    }
};
