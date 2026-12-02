<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_quota_reservations',function(Blueprint $t){
            $t->string('grant_id',64)->primary();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('user_generation');
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('node_id');
            $t->unsignedInteger('rate_units');
            $t->unsignedBigInteger('raw_limit')->default(0);
            $t->unsignedBigInteger('raw_used')->default(0);
            $t->unsignedBigInteger('weighted_limit')->default(0);
            $t->unsignedBigInteger('weighted_used')->default(0);
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('updated_at');
            $t->unsignedBigInteger('closed_at')->nullable();
            $t->unsignedBigInteger('conflicted_at')->nullable();
            $t->index(['user_id','closed_at'],'xse_quota_user_open');
        });
    }
    public function down(): void {
        if(DB::table('xse_native_quota_reservations')->exists())
            throw new \RuntimeException('Refusing to remove quota reservation evidence');
        Schema::dropIfExists('xse_native_quota_reservations');
    }
};
