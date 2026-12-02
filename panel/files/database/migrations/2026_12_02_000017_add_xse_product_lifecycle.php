<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_nodes',function(Blueprint $t){
            $t->boolean('product_managed')->default(false);
            $t->unsignedInteger('product_revision')->default(0);
            $t->unsignedBigInteger('product_activated_at')->default(0);
            $t->unsignedBigInteger('product_retired_at')->default(0);
        });
    }
    public function down(): void {
        if(DB::table('xse_native_nodes')->where('product_managed',true)->exists())
            throw new RuntimeException('Refusing to discard managed node lifecycle evidence');
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->dropColumn(['product_managed','product_revision','product_activated_at','product_retired_at']));
    }
};
