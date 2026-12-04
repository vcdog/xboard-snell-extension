<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_shadowtls_publications',function(Blueprint $t){
            $t->unsignedBigInteger('node_id')->primary();
            $t->unsignedBigInteger('scope_id')->index();
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('sequence');
            $t->unsignedBigInteger('transport_generation');
            $t->unsignedBigInteger('product_revision');
            $t->unsignedBigInteger('runtime_generation');
            $t->unsignedBigInteger('operator_id');
            $t->unsignedBigInteger('updated_at');
        });
    }
    public function down(): void {
        if(DB::table('xse_shadowtls_publications')->exists())
            throw new RuntimeException('Refusing to discard ShadowTLS publication decisions');
        Schema::dropIfExists('xse_shadowtls_publications');
    }
};
