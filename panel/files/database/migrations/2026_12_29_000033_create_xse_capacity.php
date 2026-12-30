<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('xse_native_capacity')) {
            Schema::create('xse_native_capacity', function(Blueprint $t) {
                $t->unsignedBigInteger('scope_id')->primary();
                $t->text('policy')->nullable();
                $t->boolean('draining')->default(false);
                $t->unsignedBigInteger('next_at')->default(0);
                $t->unsignedInteger('failures')->default(0);
                $t->string('status',32)->default('idle');
                $t->longText('jobs')->nullable();
                $t->text('forecast')->nullable();
                $t->string('alert',64)->nullable();
                $t->unsignedBigInteger('alert_at')->default(0);
            });
        }
        if (!Schema::hasIndex('xse_native_receipts','xse_capacity_rate')) {
            Schema::table('xse_native_receipts', function(Blueprint $t) {
                $t->index(['scope_id','received_at'],'xse_capacity_rate');
            });
        }
    }

    public function down(): void {
        if (\Illuminate\Support\Facades\DB::table('xse_native_capacity')->exists())
            throw new RuntimeException('Retain capacity policy and history on rollback');
        Schema::table('xse_native_receipts',fn(Blueprint $t)=>$t->dropIndex('xse_capacity_rate'));
        Schema::dropIfExists('xse_native_capacity');
    }
};
