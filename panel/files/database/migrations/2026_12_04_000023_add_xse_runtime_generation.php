<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_scopes',function(Blueprint $t){
            // Only fences diagnostic snapshots across admission transitions.
            // No relationship to billing generation or credential identity.
            $t->unsignedBigInteger('runtime_generation')->default(0);
        });
    }
    public function down(): void {
        Schema::table('xse_native_scopes',function(Blueprint $t){$t->dropColumn('runtime_generation');});
    }
};
