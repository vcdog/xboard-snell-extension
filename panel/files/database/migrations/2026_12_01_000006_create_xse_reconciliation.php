<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_reconciliation',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('node_id');
            $t->string('report_id',32);
            $t->string('digest',64);
            $t->longText('payload');
            $t->string('reason',32);
            $t->string('state',16)->default('pending');
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('settled_at')->default(0);
            $t->unique(['scope_id','report_id']);
            $t->index(['scope_id','state','id'],'xse_recon_state');
        });
    }
    public function down(): void {
        if(DB::table('xse_native_reconciliation')->exists())
            throw new \RuntimeException('Export and reconcile conflict history before rollback');
        Schema::dropIfExists('xse_native_reconciliation');
    }
};
