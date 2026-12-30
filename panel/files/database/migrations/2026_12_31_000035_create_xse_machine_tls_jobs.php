<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_machine_tls_jobs',function(Blueprint $t){
            $t->engine='InnoDB';
            $t->bigIncrements('id');
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('machine_id');
            $t->unsignedBigInteger('operator_id');
            $t->string('action',12);
            $t->string('sni',253);
            $t->string('confirmed',253)->default('');
            $t->string('state',20);
            $t->string('reason',32)->default('');
            $t->unsignedInteger('probe_ms')->nullable();
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('deadline');
            $t->index(['scope_id','machine_id','id'],'xse_tls_scope_revision');
        });
    }
    public function down(): void {
        if(DB::table('xse_machine_tls_jobs')->exists())throw new RuntimeException('Retain Machine TLS policy and audit history');
        Schema::drop('xse_machine_tls_jobs');
    }
};
