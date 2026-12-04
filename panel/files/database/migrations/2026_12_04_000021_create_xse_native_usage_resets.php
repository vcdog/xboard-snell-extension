<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_usage_resets',function(Blueprint $t){
            $t->bigIncrements('id');
            $t->unsignedBigInteger('scope_id')->index();
            $t->unsignedBigInteger('node_id');
            $t->unsignedBigInteger('sequence');
            $t->unsignedBigInteger('baseline_upload');
            $t->unsignedBigInteger('baseline_download');
            $t->unsignedBigInteger('operator_id');
            $t->unsignedBigInteger('recorded_at');
            $t->unique(['node_id','sequence']);
        });
    }
    public function down(): void {
        if(DB::table('xse_native_usage_resets')->exists())
            throw new RuntimeException('Refusing to discard node usage reset audit evidence');
        Schema::dropIfExists('xse_native_usage_resets');
    }
};
