<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_receipt_reserve',function(Blueprint $t){
            $t->engine='InnoDB';
            $t->unsignedBigInteger('receipt_id')->primary();
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('archived_at');
            $t->unsignedInteger('payload_bytes');
            $t->longText('payload');
            $t->index(['scope_id','receipt_id'],'xse_reserve_fifo');
        });
    }

    public function down(): void {
        if(DB::table('xse_native_receipt_reserve')->exists())
            throw new RuntimeException('Drain receipt reserve before rollback');
        Schema::dropIfExists('xse_native_receipt_reserve');
    }
};
