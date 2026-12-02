<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\SnellExtension\NativePeriodFence;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_period_fences',function(Blueprint $t){
            $t->string('kind',8);
            $t->unsignedBigInteger('entity_id');
            $t->unsignedBigInteger('generation');
            $t->primary(['kind','entity_id']);
        });
        Schema::table('xse_native_billing_grants',function(Blueprint $t){
            $t->unsignedBigInteger('user_generation')->nullable();
            $t->unsignedBigInteger('node_generation')->nullable();
        });
        // No upstream triggers are installed by a normal migration.
        // Separate explicitly gated operator command is required.
    }
    public function down(): void {
        if(DB::table('xse_native_period_fences')->exists()||
            DB::table('xse_native_billing_grants')->whereNotNull('user_generation')->orWhereNotNull('node_generation')->exists()||
            NativePeriodFence::installedCount()!==0)
            throw new \RuntimeException('Refusing to remove active period fencing; review and export first');
        Schema::table('xse_native_billing_grants',function(Blueprint $t){$t->dropColumn(['user_generation','node_generation']);});
        Schema::dropIfExists('xse_native_period_fences');
    }
};
