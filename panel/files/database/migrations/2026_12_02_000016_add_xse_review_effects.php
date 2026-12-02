<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('xse_native_reconciliation_decisions',function(Blueprint $t){
            $t->longText('review_effects')->nullable();
            $t->string('review_effects_digest',64)->nullable();
        });
    }
    public function down(): void {
        if(DB::table('xse_native_reconciliation_decisions')->where('action','adjusted')->orWhereNotNull('review_effects')->orWhereNotNull('review_effects_digest')->exists())
            throw new RuntimeException('Refusing to discard reviewed adjustment evidence');
        Schema::table('xse_native_reconciliation_decisions',fn(Blueprint $t)=>$t->dropColumn(['review_effects','review_effects_digest']));
    }
};
