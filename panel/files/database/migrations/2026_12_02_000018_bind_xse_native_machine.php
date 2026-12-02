<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_scopes',function(Blueprint $t){
            // No cascading FK: deleting the original Machine must revoke
            // admission but must not erase the settlement identity/evidence.
            $t->unsignedBigInteger('native_machine_id')->nullable()->unique();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_scopes')->whereNotNull('native_machine_id')->exists())
            throw new RuntimeException('Refusing to discard native Machine binding evidence');
        Schema::table('xse_native_scopes',function(Blueprint $t){
            $t->dropUnique(['native_machine_id']);
            $t->dropColumn('native_machine_id');
        });
    }
};
