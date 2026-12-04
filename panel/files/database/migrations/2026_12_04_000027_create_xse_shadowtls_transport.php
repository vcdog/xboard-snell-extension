<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_shadowtls_transport',function(Blueprint $t){
            $t->unsignedBigInteger('node_id')->primary();
            $t->unsignedBigInteger('scope_id')->index();
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('generation');
            $t->unsignedSmallInteger('handshake_port')->nullable();
            $t->unsignedSmallInteger('target_port')->nullable();
            $t->string('sni',253)->nullable();
            $t->text('outer_key_enc')->nullable();
            $t->unsignedBigInteger('operator_id');
            $t->unsignedBigInteger('updated_at');
        });
    }
    public function down(): void {
        if(DB::table('xse_shadowtls_transport')->exists()||
           DB::table('xse_native_maintenance')->where('action','transport')->exists())
            throw new RuntimeException('Refusing to discard ShadowTLS transport state or audit');
        Schema::dropIfExists('xse_shadowtls_transport');
    }
};
