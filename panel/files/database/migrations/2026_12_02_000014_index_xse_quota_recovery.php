<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_quota_reservations',fn(Blueprint $t)=>
            $t->index(['scope_id','node_id','instance_id','closed_at'],'xse_quota_recovery_owner'));
    }
    public function down(): void {
        Schema::table('xse_native_quota_reservations',fn(Blueprint $t)=>$t->dropIndex('xse_quota_recovery_owner'));
    }
};
