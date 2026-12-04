<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_maintenance',function(Blueprint $t){
            $t->bigIncrements('id');
            $t->unsignedBigInteger('scope_id')->index();
            $t->string('challenge',32)->unique();
            $t->string('action',16);
            $t->string('state',16);
            $t->text('node_ids');
            $t->unsignedBigInteger('source_node_id')->nullable();
            $t->unsignedBigInteger('target_scope_id')->nullable();
            $t->unsignedBigInteger('target_node_id')->nullable();
            $t->unsignedBigInteger('target_revision')->nullable();
            $t->boolean('resume_admission');
            $t->unsignedBigInteger('operator_id');
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('ack_at')->default(0);
            $t->unsignedBigInteger('finished_at')->default(0);
            $t->unsignedBigInteger('new_token_seen_at')->default(0);
            $t->text('proof')->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_maintenance')->exists())
            throw new RuntimeException('Refusing to discard Machine maintenance evidence');
        Schema::dropIfExists('xse_native_maintenance');
    }
};
