<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_node_detach', function(Blueprint $t) {
            $t->unsignedBigInteger('node_id')->primary();
            $t->unsignedBigInteger('scope_id')->index();
            $t->unsignedBigInteger('machine_id');
            $t->unsignedBigInteger('requested_revision');
            $t->unsignedBigInteger('revision');
            $t->unsignedInteger('port');
            $t->string('endpoint_hash',64);
            $t->string('nonce',32);
            $t->boolean('expected_unused');
            $t->string('state',16)->index();
            $t->unsignedBigInteger('operator_id');
            $t->unsignedBigInteger('created_at');
            $t->unsignedBigInteger('finished_at')->default(0);
            $t->string('proof_digest',64)->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_node_detach')->exists())
            throw new RuntimeException('Refusing to discard node detach evidence');
        Schema::dropIfExists('xse_native_node_detach');
    }
};
