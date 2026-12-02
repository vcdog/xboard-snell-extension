<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_quota_reservations',function(Blueprint $t){
            // Nullable for historical candidate rows only. An unbound
            // allocation must never be claimed by a new process.
            $t->string('instance_id',32)->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_quota_reservations')->exists())
            throw new \RuntimeException('Refusing to discard quota ownership evidence');
        Schema::table('xse_native_quota_reservations',fn(Blueprint $t)=>$t->dropColumn('instance_id'));
    }
};
