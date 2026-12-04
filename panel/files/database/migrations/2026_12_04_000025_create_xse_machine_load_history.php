<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_machine_load_history',function(Blueprint $t){
            $t->unsignedBigInteger('scope_id');
            $t->unsignedSmallInteger('minute_slot');
            $t->unsignedBigInteger('runtime_generation');
            $t->unsignedBigInteger('recorded_at');
            $t->unsignedSmallInteger('cpu_basis_points')->nullable();
            $t->unsignedBigInteger('mem_used');
            $t->unsignedBigInteger('mem_total');
            $t->unsignedBigInteger('disk_used');
            $t->unsignedBigInteger('disk_total');
            $t->unsignedSmallInteger('component_cpu_basis_points')->nullable();
            $t->unsignedBigInteger('component_rss_bytes')->nullable();
            $t->unsignedSmallInteger('child_processes');
            $t->unsignedSmallInteger('report_interval');
            $t->primary(['scope_id','minute_slot'],'xse_machine_history_pk');
            $t->index(['scope_id','recorded_at'],'xse_machine_history_time');
        });
    }
    public function down(): void {
        // Diagnostic history only; no billing or grant evidence.
        Schema::dropIfExists('xse_machine_load_history');
    }
};
