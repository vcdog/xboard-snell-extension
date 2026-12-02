<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_nodes',function(Blueprint $t){
            $t->boolean('product_ingress')->default(false);
            $t->boolean('product_publish')->default(false);
            $t->string('product_ingress_nonce',64)->nullable();
            $t->unsignedBigInteger('product_ingress_at')->default(0);
            $t->longText('product_ingress_offer')->nullable();
            $t->unsignedBigInteger('product_ready_at')->default(0);
            $t->longText('product_ready_grants')->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_nodes')->where('product_ingress',true)->exists())
            throw new RuntimeException('Refusing to discard private ingress publication evidence');
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->dropColumn([
            'product_ingress','product_publish','product_ingress_nonce','product_ingress_at','product_ingress_offer',
            'product_ready_at','product_ready_grants']));
    }
};
