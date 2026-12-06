<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->boolean('product_network')->default(false));
    }
    public function down(): void {
        if(DB::table('xse_native_nodes')->where('product_network',true)->exists())
            throw new RuntimeException('Refusing to discard managed network-mode evidence');
        Schema::table('xse_native_nodes',fn(Blueprint $t)=>$t->dropColumn('product_network'));
    }
};
