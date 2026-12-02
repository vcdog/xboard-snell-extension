<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_reconciliation_decisions',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('scope_id');
            $t->string('report_id',32);
            $t->unsignedBigInteger('node_id');
            $t->unsignedBigInteger('user_id');
            $t->string('digest',64);
            $t->string('grant_id',64);
            $t->string('action',16);
            $t->unsignedBigInteger('record_day')->nullable();
            $t->unsignedInteger('rate_units');
            $t->unsignedBigInteger('raw_upload');
            $t->unsignedBigInteger('raw_download');
            $t->unsignedBigInteger('weighted_upload');
            $t->unsignedBigInteger('weighted_download');
            $t->unsignedBigInteger('operator_id');
            $t->string('reason',500);
            $t->unsignedBigInteger('decided_at');
            $t->unique(['scope_id','report_id','user_id'],'xse_review_identity');
            $t->index(['user_id','record_day'],'xse_review_user_day');
        });
    }
    public function down(): void {
        if(DB::table('xse_native_reconciliation_decisions')->exists())
            throw new \RuntimeException('Refusing to discard historical billing decisions');
        Schema::dropIfExists('xse_native_reconciliation_decisions');
    }
};
