<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('xse_native_lifecycle_events',function(Blueprint $t){
            $t->id();
            $t->string('action',24);
            $t->unsignedBigInteger('machine_id');
            $t->unsignedBigInteger('scope_id')->index();
            $t->unsignedBigInteger('node_id')->default(0);
            $t->unsignedBigInteger('revision')->default(0);
            $t->unsignedBigInteger('operator_id');
            $t->unsignedBigInteger('created_at');
            $t->text('evidence');
            $t->unique(['action','scope_id','node_id','revision'],'xse_lifecycle_once');
        });
    }
    public function down(): void {
        if(DB::table('xse_native_lifecycle_events')->exists())
            throw new RuntimeException('Refusing to discard lifecycle evidence');
        Schema::dropIfExists('xse_native_lifecycle_events');
    }
};
