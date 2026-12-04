<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_machine_load_history',function(Blueprint $t){
            $t->unsignedSmallInteger('native_cpu_basis_points')->nullable();
            $t->unsignedBigInteger('native_rss_bytes')->nullable();
            $t->unsignedSmallInteger('native_processes')->nullable();
        });
    }
    public function down(): void {
        Schema::table('xse_machine_load_history',fn(Blueprint $t)=>$t->dropColumn(['native_cpu_basis_points','native_rss_bytes','native_processes']));
    }
};
