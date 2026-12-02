<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_quota_handoffs',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('scope_id');
            $t->unsignedBigInteger('node_id');
            $t->string('from_instance',32);
            $t->string('to_instance',32);
            $t->string('digest',64);
            $t->longText('proofs');
            $t->unsignedBigInteger('created_at');
            $t->unique(['scope_id','node_id','from_instance'],'xse_quota_handoff_from');
            $t->unique(['scope_id','node_id','to_instance'],'xse_quota_handoff_to');
        });
    }
    public function down(): void {
        if(DB::table('xse_native_quota_handoffs')->exists())
            throw new \RuntimeException('Refusing to remove quota handoff history');
        Schema::dropIfExists('xse_native_quota_handoffs');
    }
};
