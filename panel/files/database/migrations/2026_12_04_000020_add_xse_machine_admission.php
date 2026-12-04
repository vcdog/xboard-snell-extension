<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_scopes',function(Blueprint $t){
            // Existing Machine bindings retain admission; unbound scopes ignore this field.
            $t->boolean('machine_admission_enabled')->default(true);
        });
    }
    public function down(): void {
        if(DB::table('xse_native_scopes')->whereNotNull('native_machine_id')->where('machine_admission_enabled',false)->exists())
            throw new RuntimeException('Refusing to discard disabled Machine admission state');
        Schema::table('xse_native_scopes',function(Blueprint $t){
            $t->dropColumn('machine_admission_enabled');
        });
    }
};
