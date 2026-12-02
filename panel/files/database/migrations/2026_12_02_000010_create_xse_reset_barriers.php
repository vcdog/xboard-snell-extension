<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_reset_barriers',function(Blueprint $t){
            $t->string('request_id',32)->primary();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('user_generation');
            $t->string('state',16);
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('completed_at')->nullable();
            $t->index(['user_id','state'],'xse_reset_user_state');
        });
        Schema::create('xse_native_reset_targets',function(Blueprint $t){
            $t->id();
            $t->string('request_id',32);
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('node_id');
            $t->string('grant_id',64);
            $t->unsignedBigInteger('revision')->default(0);
            $t->unsignedBigInteger('acked_at')->nullable();
            $t->boolean('conflicted')->default(false);
            $t->unique(['request_id','grant_id'],'xse_reset_target_identity');
            $t->index(['scope_id','node_id','request_id'],'xse_reset_scope_targets');
        });
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->index(['user_id','user_generation'],'xse_grant_user_generation'));
    }
    public function down(): void {
        if(DB::table('xse_native_reset_barriers')->exists()||DB::table('xse_native_reset_targets')->exists())
            throw new \RuntimeException('Refusing to discard reset barrier history');
        Schema::table('xse_native_billing_grants',fn(Blueprint $t)=>$t->dropIndex('xse_grant_user_generation'));
        Schema::dropIfExists('xse_native_reset_targets');
        Schema::dropIfExists('xse_native_reset_barriers');
    }
};
